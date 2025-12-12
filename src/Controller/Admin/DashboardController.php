<?php

namespace App\Controller\Admin;

use App\Repository\UserRepository;
use App\Repository\ParkingRepository;
use App\Repository\ReservationRepository;
use App\Repository\PaymentRepository;
use App\Repository\AuditLogRepository;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Annotation\Route;
use Psr\Log\LoggerInterface;

#[Route('/admin', name: 'app_admin_')]
class DashboardController extends AbstractController
{
    private UserRepository $userRepository;
    private ParkingRepository $parkingRepository;
    private ReservationRepository $reservationRepository;
    private PaymentRepository $paymentRepository;
    private AuditLogRepository $auditLogRepository;
    private LoggerInterface $logger;

    public function __construct(
        UserRepository $userRepository,
        ParkingRepository $parkingRepository,
        ReservationRepository $reservationRepository,
        PaymentRepository $paymentRepository,
        AuditLogRepository $auditLogRepository,
        LoggerInterface $logger
    ) {
        $this->userRepository = $userRepository;
        $this->parkingRepository = $parkingRepository;
        $this->reservationRepository = $reservationRepository;
        $this->paymentRepository = $paymentRepository;
        $this->auditLogRepository = $auditLogRepository;
        $this->logger = $logger;
    }

    /**
     * Tableau de bord administrateur
     */
    #[Route("/", name: "dashboard", methods: ['GET'])]
    public function dashboard(): Response
    {
        $this->denyAccessUnlessGranted('ROLE_ADMIN');

        try {
            // Compter les utilisateurs actifs
            $allUsers = $this->userRepository->findBy(['isActive' => true]);
            
            // Récupérer les parkings actifs
            $activeParkings = $this->parkingRepository->findBy(['isActive' => true]);
            
            // Récupérer les réservations récentes
            $allReservations = $this->reservationRepository->findBy([], ['createdAt' => 'DESC'], 1000);
            
            // Statistiques générales
            $stats = [
                'totalUsers' => count($allUsers),
                'totalParkings' => count($activeParkings),
                'totalReservations' => count($allReservations),
                'totalRevenue' => $this->calculateTotalRevenue(),
            ];

            // Données récentes
            $recentReservations = array_slice($allReservations, 0, 10);
            
            // Utilisateurs récents avec rôle PARKING_OWNER
            $allUsersArray = $this->userRepository->findAll();
            $recentUsers = array_filter($allUsersArray, function($user) {
                return in_array('ROLE_PARKING_OWNER', $user->getRoles());
            });
            $recentUsers = array_slice(array_values($recentUsers), 0, 5);

            // Paiements par statut
            $allPayments = $this->paymentRepository->findAll();
            $completedPayments = array_filter($allPayments, fn($p) => $p->getStatus() === 'completed');
            $failedPayments = array_filter($allPayments, fn($p) => $p->getStatus() === 'failed');

            $paymentStats = [
                'completed' => count($completedPayments),
                'failed' => count($failedPayments),
                'successRate' => count($completedPayments) > 0 
                    ? round((count($completedPayments) / (count($completedPayments) + count($failedPayments))) * 100, 2)
                    : 0,
            ];

            return $this->render('admin/dashboard/index.html.twig', [
                'stats' => $stats,
                'recentReservations' => $recentReservations,
                'recentUsers' => $recentUsers,
                'paymentStats' => $paymentStats,
            ]);
        } catch (\Exception $e) {
            $this->logger->error('Erreur lors du chargement du tableau de bord', [
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString()
            ]);

            $this->addFlash('error', 'Erreur lors du chargement du tableau de bord');
            return $this->redirectToRoute('app_home');
        }
    }

    /**
     * Rapports et analytics
     */
    #[Route("/reports", name: "reports", methods: ['GET'])]
    public function reports(): Response
    {
        $this->denyAccessUnlessGranted('ROLE_ADMIN');

        try {
            // Statistiques sur 30 jours
            $thirtyDaysAgo = new \DateTime('-30 days');
            $today = new \DateTime();

            // Récupérer toutes les réservations et filtrer par date
            $allReservations = $this->reservationRepository->findAll();
            $recentReservations = array_filter($allReservations, function($r) use ($thirtyDaysAgo) {
                return $r->getCreatedAt() >= $thirtyDaysAgo;
            });

            $reservationStats = [
                'total' => count($recentReservations),
                'confirmed' => count(array_filter($recentReservations, fn($r) => $r->getStatus() === 'confirmed')),
                'completed' => count(array_filter($recentReservations, fn($r) => $r->getStatus() === 'completed')),
                'cancelled' => count(array_filter($recentReservations, fn($r) => $r->getStatus() === 'cancelled')),
            ];

            // Récupérer tous les paiements et filtrer par date
            $allPayments = $this->paymentRepository->findAll();
            $recentPayments = array_filter($allPayments, function($p) use ($thirtyDaysAgo) {
                return $p->getCreatedAt() >= $thirtyDaysAgo;
            });

            $totalAmount = array_reduce($recentPayments, function($carry, $p) {
                return $carry + ($p->getStatus() === 'completed' ? (float)$p->getAmount() : 0);
            }, 0);

            $paymentStats = [
                'total' => count($recentPayments),
                'completed' => count(array_filter($recentPayments, fn($p) => $p->getStatus() === 'completed')),
                'failed' => count(array_filter($recentPayments, fn($p) => $p->getStatus() === 'failed')),
                'totalAmount' => $totalAmount,
            ];

            return $this->render('admin/dashboard/reports.html.twig', [
                'reservationStats' => $reservationStats,
                'paymentStats' => $paymentStats,
                'period' => '30 derniers jours',
            ]);
        } catch (\Exception $e) {
            $this->logger->error('Erreur lors de la génération des rapports', [
                'error' => $e->getMessage()
            ]);

            $this->addFlash('error', 'Erreur lors de la génération des rapports');
            return $this->redirectToRoute('app_admin_dashboard');
        }
    }

    /**
     * Statistiques en temps réel (API)
     */
    #[Route("/api/stats", name: "api_stats", methods: ['GET'])]
    public function apiStats(): Response
    {
        $this->denyAccessUnlessGranted('ROLE_ADMIN');

        try {
            $activeUsers = $this->userRepository->findBy(['isActive' => true]);
            $activeParkings = $this->parkingRepository->findBy(['isActive' => true]);
            $recentReservations = $this->reservationRepository->findBy([], ['createdAt' => 'DESC'], 100);

            $stats = [
                'users' => count($activeUsers),
                'parkings' => count($activeParkings),
                'recentReservations' => count($recentReservations),
                'revenue' => $this->calculateTotalRevenue(),
            ];

            return $this->json([
                'success' => true,
                'data' => $stats
            ]);
        } catch (\Exception $e) {
            return $this->json([
                'success' => false,
                'error' => 'Erreur lors de la récupération des statistiques'
            ], Response::HTTP_INTERNAL_SERVER_ERROR);
        }
    }

    /**
     * Calculer le revenu total
     */
    private function calculateTotalRevenue(): float
    {
        try {
            $payments = $this->paymentRepository->findAll();
            $completedPayments = array_filter($payments, fn($p) => $p->getStatus() === 'completed');
            
            return array_reduce(
                $completedPayments,
                fn($carry, $p) => $carry + (float)$p->getAmount(),
                0
            );
        } catch (\Exception $e) {
            $this->logger->error('Erreur calcul revenu', ['error' => $e->getMessage()]);
            return 0;
        }
    }
}