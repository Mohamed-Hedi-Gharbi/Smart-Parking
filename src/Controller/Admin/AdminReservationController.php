<?php

namespace App\Controller\Admin;

use App\Entity\Reservation;
use App\Repository\ReservationRepository;
use App\Service\ReservationService;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Annotation\Route;
use Psr\Log\LoggerInterface;

#[Route('/admin/reservations', name: 'app_admin_reservation_')]
class AdminReservationController extends AbstractController
{
    private ReservationRepository $reservationRepository;
    private ReservationService $reservationService;
    private EntityManagerInterface $entityManager;
    private LoggerInterface $logger;

    public function __construct(
        ReservationRepository $reservationRepository,
        ReservationService $reservationService,
        EntityManagerInterface $entityManager,
        LoggerInterface $logger
    ) {
        $this->reservationRepository = $reservationRepository;
        $this->reservationService = $reservationService;
        $this->entityManager = $entityManager;
        $this->logger = $logger;
    }

    /**
     * Liste de toutes les réservations
     */
    #[Route('', name: 'index', methods: ['GET'])]
    public function index(): Response
    {
        $this->denyAccessUnlessGranted('ROLE_ADMIN');

        try {
            // Récupérer toutes les réservations
            $reservations = $this->reservationRepository->findBy([], ['createdAt' => 'DESC']);

            // Calculer les statistiques
            $pendingCount = count(array_filter($reservations, fn($r) => $r->getStatus() === 'pending'));
            $confirmedCount = count(array_filter($reservations, fn($r) => $r->getStatus() === 'confirmed'));
            $activeCount = count(array_filter($reservations, fn($r) => $r->getStatus() === 'active'));
            $completedCount = count(array_filter($reservations, fn($r) => $r->getStatus() === 'completed'));

            return $this->render('admin/reservation/index.html.twig', [
                'reservations' => $reservations,
                'pendingCount' => $pendingCount,
                'confirmedCount' => $confirmedCount,
                'activeCount' => $activeCount,
                'completedCount' => $completedCount,
            ]);
        } catch (\Exception $e) {
            $this->logger->error('Erreur lors de la récupération des réservations admin', [
                'error' => $e->getMessage()
            ]);

            $this->addFlash('error', 'Erreur lors du chargement des réservations');
            return $this->redirectToRoute('app_admin_dashboard');
        }
    }

    /**
     * Détails d'une réservation
     */
    #[Route('/{id}', name: 'show', methods: ['GET'])]
    public function show(string $id): Response
    {
        $this->denyAccessUnlessGranted('ROLE_ADMIN');

        try {
            $reservation = $this->reservationRepository->find($id);

            if (!$reservation) {
                throw $this->createNotFoundException('Réservation non trouvée');
            }

            return $this->render('admin/reservation/show.html.twig', [
                'reservation' => $reservation,
            ]);
        } catch (\Exception $e) {
            $this->logger->error('Erreur lors de la récupération de la réservation', [
                'reservationId' => $id,
                'error' => $e->getMessage()
            ]);

            $this->addFlash('error', 'Réservation non trouvée');
            return $this->redirectToRoute('app_admin_reservation_index');
        }
    }

    /**
     * Approuver une réservation
     */
    #[Route('/{id}/approve', name: 'approve', methods: ['POST'])]
    public function approve(string $id, Request $request): Response
    {
        $this->denyAccessUnlessGranted('ROLE_ADMIN');

        if (!$this->isCsrfTokenValid('approve_reservation', $request->request->get('_token'))) {
            $this->addFlash('error', 'Token CSRF invalide');
            return $this->redirectToRoute('app_admin_reservation_index');
        }

        try {
            $reservation = $this->reservationRepository->find($id);

            if (!$reservation) {
                throw $this->createNotFoundException('Réservation non trouvée');
            }

            if ($reservation->getStatus() !== 'pending') {
                $this->addFlash('error', 'Seules les réservations en attente peuvent être approuvées');
                return $this->redirectToRoute('app_admin_reservation_index');
            }

            // Confirmer la réservation
            $this->reservationService->confirmReservation($reservation);

            $this->addFlash('success', 'Réservation approuvée avec succès');
            return $this->redirectToRoute('app_admin_reservation_index');

        } catch (\Exception $e) {
            $this->logger->error('Erreur lors de l\'approbation de la réservation', [
                'reservationId' => $id,
                'error' => $e->getMessage()
            ]);

            $this->addFlash('error', 'Erreur lors de l\'approbation: ' . $e->getMessage());
            return $this->redirectToRoute('app_admin_reservation_index');
        }
    }

    /**
     * Rejeter une réservation
     */
    #[Route('/{id}/reject', name: 'reject', methods: ['POST'])]
    public function reject(string $id, Request $request): Response
    {
        $this->denyAccessUnlessGranted('ROLE_ADMIN');

        if (!$this->isCsrfTokenValid('reject_reservation', $request->request->get('_token'))) {
            $this->addFlash('error', 'Token CSRF invalide');
            return $this->redirectToRoute('app_admin_reservation_index');
        }

        try {
            $reservation = $this->reservationRepository->find($id);

            if (!$reservation) {
                throw $this->createNotFoundException('Réservation non trouvée');
            }

            if ($reservation->getStatus() !== 'pending') {
                $this->addFlash('error', 'Seules les réservations en attente peuvent être rejetées');
                return $this->redirectToRoute('app_admin_reservation_index');
            }

            // Annuler la réservation
            $this->reservationService->cancelReservation(
                $reservation,
                'Rejetée par l\'administrateur',
                false
            );

            $this->addFlash('success', 'Réservation rejetée');
            return $this->redirectToRoute('app_admin_reservation_index');

        } catch (\Exception $e) {
            $this->logger->error('Erreur lors du rejet de la réservation', [
                'reservationId' => $id,
                'error' => $e->getMessage()
            ]);

            $this->addFlash('error', 'Erreur lors du rejet: ' . $e->getMessage());
            return $this->redirectToRoute('app_admin_reservation_index');
        }
    }
}
