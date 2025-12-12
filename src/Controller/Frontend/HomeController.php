<?php

namespace App\Controller\Frontend;

use App\Entity\User;
use App\Repository\ParkingRepository;
use App\Repository\ReservationRepository;
use App\Repository\PaymentRepository;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Annotation\Route;
use Psr\Log\LoggerInterface;

class HomeController extends AbstractController
{
    private ParkingRepository $parkingRepository;
    private ReservationRepository $reservationRepository;
    private PaymentRepository $paymentRepository;
    private LoggerInterface $logger;

    public function __construct(
        ParkingRepository $parkingRepository,
        ReservationRepository $reservationRepository,
        PaymentRepository $paymentRepository,
        LoggerInterface $logger
    ) {
        $this->parkingRepository = $parkingRepository;
        $this->reservationRepository = $reservationRepository;
        $this->paymentRepository = $paymentRepository;
        $this->logger = $logger;
    }

    #[Route('/', name: 'app_home', methods: ['GET'])]
    public function index(): Response
    {
        $featuredParkings = $this->parkingRepository->findActive();
        $featuredParkings = array_slice($featuredParkings, 0, 6);

        $stats = [
            'totalParkings' => count($this->parkingRepository->findActive()),
            'totalReservations' => 0,
        ];

        $user = $this->getUser();
        if ($user instanceof User) {
            $userReservations = $this->reservationRepository->findByUser($user);
            $stats['userReservations'] = count($userReservations);
            $stats['activeReservations'] = count($this->reservationRepository->findActiveByUser($user));

            return $this->render('frontend/home.html.twig', [
                'featuredParkings' => $featuredParkings,
                'userStats' => $stats,
                'user' => $user,
            ]);
        }

        return $this->render('frontend/home.html.twig', [
            'featuredParkings' => $featuredParkings,
            'stats' => $stats,
        ]);
    }

    #[Route('/dashboard', name: 'app_dashboard', methods: ['GET'])]
    public function dashboard(): Response
    {
        $this->denyAccessUnlessGranted('ROLE_USER');

        $user = $this->getUser();
        if (!$user instanceof User) {
            return $this->redirectToRoute('app_login');
        }

        $reservations = $this->reservationRepository->findByUser($user);
        $activeReservations = $this->reservationRepository->findActiveByUser($user);
        $payments = $this->paymentRepository->findByUser($user);

        $completedReservations = array_filter($reservations, fn($r) => $r->getStatus() === 'completed');
        $cancelledReservations = array_filter($reservations, fn($r) => $r->getStatus() === 'cancelled');

        $totalSpent = array_reduce(
            array_filter($payments, fn($p) => $p->getStatus() === 'completed'),
            fn($carry, $p) => $carry + (float)$p->getAmount(),
            0
        );

        return $this->render('frontend/dashboard.html.twig', [
            'user' => $user,
            'activeReservations' => $activeReservations,
            'allReservations' => $reservations,
            'completedReservations' => count($completedReservations),
            'cancelledReservations' => count($cancelledReservations),
            'totalSpent' => $totalSpent,
            'recentPayments' => array_slice($payments, 0, 5),
        ]);
    }

    #[Route('/about', name: 'app_about', methods: ['GET'])]
    public function about(): Response
    {
        return $this->render('frontend/about.html.twig');
    }

    #[Route('/contact', name: 'app_contact', methods: ['GET', 'POST'])]
    public function contact(Request $request): Response
    {
        if ($request->isMethod('POST')) {
            $data = $request->request->all();

            $errors = [];
            if (empty($data['name'])) $errors['name'] = 'Le nom est requis';
            if (empty($data['email'])) $errors['email'] = 'L\'email est requis';
            if (empty($data['message'])) $errors['message'] = 'Le message est requis';

            if (!empty($errors)) {
                return $this->render('frontend/contact.html.twig', [
                    'errors' => $errors,
                    'data' => $data
                ]);
            }

            $this->logger->info('Nouveau message de contact', [
                'name' => $data['name'],
                'email' => $data['email'],
            ]);

            $this->addFlash('success', 'Merci pour votre message. Nous vous répondrons bientôt!');
            return $this->redirectToRoute('app_home');
        }

        return $this->render('frontend/contact.html.twig');
    }

    #[Route('/terms', name: 'app_terms', methods: ['GET'])]
    public function terms(): Response
    {
        return $this->render('frontend/terms.html.twig');
    }

    #[Route('/privacy', name: 'app_privacy', methods: ['GET'])]
    public function privacy(): Response
    {
        return $this->render('frontend/privacy.html.twig');
    }

    #[Route('/help', name: 'app_help', methods: ['GET'])]
    public function help(): Response
    {
        return $this->render('frontend/help.html.twig');
    }

    #[Route('/api/dashboard-stats', name: 'api_dashboard_stats', methods: ['GET'])]
    public function getDashboardStats(): Response
    {
        $this->denyAccessUnlessGranted('ROLE_USER');

        $user = $this->getUser();
        if (!$user instanceof User) {
            return $this->json(['error' => 'Not authenticated'], Response::HTTP_UNAUTHORIZED);
        }

        $reservations = $this->reservationRepository->findByUser($user);
        $activeCount = count($this->reservationRepository->findActiveByUser($user));
        $completedCount = count(array_filter($reservations, fn($r) => $r->getStatus() === 'completed'));

        return $this->json([
            'success' => true,
            'data' => [
                'totalReservations' => count($reservations),
                'activeReservations' => $activeCount,
                'completedReservations' => $completedCount,
                'user' => [
                    'id' => $user->getId(),
                    'email' => $user->getEmail(),
                    'firstName' => $user->getFirstName(),
                    'lastName' => $user->getLastName(),
                ]
            ]
        ]);
    }
}