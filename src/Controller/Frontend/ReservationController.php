<?php

namespace App\Controller\Frontend;

use App\Entity\Parking;
use App\Entity\Reservation;
use App\Entity\User;
use App\Repository\ParkingRepository;
use App\Repository\ReservationRepository;
use App\Service\ReservationService;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Annotation\Route;
use Psr\Log\LoggerInterface;

#[Route('/reservations', name: 'app_reservation_')]
class ReservationController extends AbstractController
{
    private ReservationService $reservationService;
    private ReservationRepository $reservationRepository;
    private ParkingRepository $parkingRepository;
    private LoggerInterface $logger;

    public function __construct(
        ReservationService $reservationService,
        ReservationRepository $reservationRepository,
        ParkingRepository $parkingRepository,
        LoggerInterface $logger
    ) {
        $this->reservationService = $reservationService;
        $this->reservationRepository = $reservationRepository;
        $this->parkingRepository = $parkingRepository;
        $this->logger = $logger;
    }

    /**
     * Créer une nouvelle réservation
     * 
    */
    #[Route("/new", name: "new", methods: ['GET', 'POST'])]
    public function new(Request $request): Response
    {
        $this->denyAccessUnlessGranted('ROLE_USER');

        $parkingId = $request->query->get('parking');
        $parking = null;

        if ($parkingId) {
            $parking = $this->parkingRepository->find($parkingId);
            if (!$parking || !$parking->isActive()) {
                $this->addFlash('error', 'Parking non trouvé');
                return $this->redirectToRoute('app_parking_index');
            }
        }

        if ($request->isMethod('POST')) {
            return $this->handleReservationCreation($request);
        }

        // Récupérer tous les parkings actifs pour la liste déroulante
        $allParkings = $this->parkingRepository->findActive();

        return $this->render('frontend/reservations/create.html.twig', [
            'parking' => $parking,
            'parkings' => $allParkings,
        ]);
    }

    /**
     * Traiter la création d'une réservation
     */
    private function handleReservationCreation(Request $request): Response
    {
        $user = $this->getUser();
        if (!$user instanceof User) {
            return $this->redirectToRoute('app_login');
        }

        $data = $request->request->all();

        $errors = [];

        if (empty($data['parking_id'])) {
            $errors['parking'] = 'Le parking est requis';
        }

        if (empty($data['start_time'])) {
            $errors['start_time'] = 'La date/heure de début est requise';
        }

        if (empty($data['end_time'])) {
            $errors['end_time'] = 'La date/heure de fin est requise';
        }

        if (!empty($errors)) {
            return $this->render('frontend/reservations/create.html.twig', [
                'errors' => $errors,
                'data' => $data,
            ]);
        }

        try {
            $parking = $this->parkingRepository->find($data['parking_id']);

            if (!$parking) {
                throw new \Exception('Parking non trouvé');
            }

            $startTime = new \DateTimeImmutable($data['start_time']);
            $endTime = new \DateTimeImmutable($data['end_time']);

            $reservation = $this->reservationService->createReservation(
                user: $user,
                parking: $parking,
                startTime: $startTime,
                endTime: $endTime,
                vehicleRegistration: $data['vehicle_registration'] ?? null,
                vehicleType: $data['vehicle_type'] ?? null,
                notes: $data['notes'] ?? null
            );

            $this->addFlash('success', 'Réservation créée avec succès!');
            return $this->redirectToRoute('app_reservation_show', ['id' => $reservation->getId()]);

        } catch (\Exception $e) {
            $this->logger->error('Erreur lors de la création de la réservation', [
                'error' => $e->getMessage()
            ]);

            $this->addFlash('error', $e->getMessage());
            return $this->redirectToRoute('app_reservation_new');
        }
    }

    /**
     * Liste de mes réservations
     * 
    */
    #[Route("/", name: "index", methods: ['GET'])]
    public function index(Request $request): Response
    {
        $this->denyAccessUnlessGranted('ROLE_USER');

        $user = $this->getUser();
        if (!$user instanceof User) {
            return $this->redirectToRoute('app_login');
        }

        $status = $request->query->get('status');

        try {
            $reservations = $this->reservationRepository->findByUser($user);

            // Séparer les réservations par catégorie
            $now = new \DateTimeImmutable();
            $activeReservations = [];
            $upcomingReservations = [];
            $pastReservations = [];
            $cancelledReservations = [];

            foreach ($reservations as $reservation) {
                try {
                    $status = $reservation->getStatus();
                    $startTime = $reservation->getStartTime();
                    $endTime = $reservation->getEndTime();

                    if ($status === 'cancelled') {
                        $cancelledReservations[] = $reservation;
                    } elseif ($status === 'active' || ($startTime <= $now && $endTime >= $now)) {
                        $activeReservations[] = $reservation;
                    } elseif ($startTime > $now) {
                        $upcomingReservations[] = $reservation;
                    } else {
                        $pastReservations[] = $reservation;
                    }
                } catch (\Exception $e) {
                    // Log l'erreur mais continue avec les autres réservations
                    $this->logger->error('Erreur lors du traitement d\'une réservation', [
                        'reservationId' => $reservation->getId(),
                        'error' => $e->getMessage()
                    ]);
                }
            }

            return $this->render('frontend/reservations/index.html.twig', [
                'activeReservations' => $activeReservations,
                'upcomingReservations' => $upcomingReservations,
                'pastReservations' => $pastReservations,
                'cancelledReservations' => $cancelledReservations,
                'activeCount' => count($activeReservations),
                'upcomingCount' => count($upcomingReservations),
            ]);
        } catch (\Exception $e) {
            $this->logger->error('Erreur lors de la récupération des réservations', [
                'userId' => $user->getId(),
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString()
            ]);

            // Afficher la page avec des tableaux vides plutôt que de rediriger
            $this->addFlash('error', 'Erreur lors du chargement des réservations: ' . $e->getMessage());
            
            return $this->render('frontend/reservations/index.html.twig', [
                'activeReservations' => [],
                'upcomingReservations' => [],
                'pastReservations' => [],
                'cancelledReservations' => [],
                'activeCount' => 0,
                'upcomingCount' => 0,
            ]);
        }
    }

    /**
     * Détails d'une réservation
     * 
    */
    #[Route("/{id}", name: "show", methods: ['GET'])]
    public function show(string $id): Response
    {
        $this->denyAccessUnlessGranted('ROLE_USER');

        $user = $this->getUser();
        if (!$user instanceof User) {
            return $this->redirectToRoute('app_login');
        }

        try {
            $reservation = $this->reservationRepository->find($id);

            if (!$reservation || $reservation->getUser()->getId() !== $user->getId()) {
                throw $this->createNotFoundException('Réservation non trouvée');
            }

            return $this->render('frontend/reservations/show.html.twig', [
                'reservation' => $reservation,
            ]);
        } catch (\Exception $e) {
            $this->logger->error('Erreur lors de la récupération de la réservation', [
                'reservationId' => $id,
                'error' => $e->getMessage()
            ]);

            $this->addFlash('error', 'Réservation non trouvée');
            return $this->redirectToRoute('app_reservation_index');
        }
    }

    /**
     * Annuler une réservation
     * 
    */
    #[Route("/{id}/cancel", name: "cancel", methods: ['POST'])]
    public function cancel(string $id, Request $request): Response
    {
        $this->denyAccessUnlessGranted('ROLE_USER');

        $user = $this->getUser();
        if (!$user instanceof User) {
            return $this->redirectToRoute('app_login');
        }

        try {
            $reservation = $this->reservationRepository->find($id);

            if (!$reservation || $reservation->getUser()->getId() !== $user->getId()) {
                throw $this->createNotFoundException('Réservation non trouvée');
            }

            $reason = $request->request->get('reason', '');

            $this->reservationService->cancelReservation(
                reservation: $reservation,
                reason: $reason,
                refund: true
            );

            $this->addFlash('success', 'Réservation annulée avec succès');
            return $this->redirectToRoute('app_reservation_index');

        } catch (\Exception $e) {
            $this->logger->error('Erreur lors de l\'annulation de la réservation', [
                'reservationId' => $id,
                'error' => $e->getMessage()
            ]);

            $this->addFlash('error', $e->getMessage());
            return $this->redirectToRoute('app_reservation_show', ['id' => $id]);
        }
    }

    /**
     * Check-in (arrivée)
     * 
    */
    #[Route("/{id}/checkin", name: "checkin", methods: ['POST'])]
    public function checkin(string $id): Response
    {
        $this->denyAccessUnlessGranted('ROLE_USER');

        $user = $this->getUser();
        if (!$user instanceof User) {
            return $this->redirectToRoute('app_login');
        }

        try {
            $reservation = $this->reservationRepository->find($id);

            if (!$reservation || $reservation->getUser()->getId() !== $user->getId()) {
                throw $this->createNotFoundException('Réservation non trouvée');
            }

            $this->reservationService->checkIn($reservation);

            $this->addFlash('success', 'Check-in effectué avec succès');
            return $this->redirectToRoute('app_reservation_show', ['id' => $id]);

        } catch (\Exception $e) {
            $this->logger->error('Erreur lors du check-in', [
                'reservationId' => $id,
                'error' => $e->getMessage()
            ]);

            $this->addFlash('error', $e->getMessage());
            return $this->redirectToRoute('app_reservation_show', ['id' => $id]);
        }
    }

    /**
     * Check-out (départ)
     * 
    */
    #[Route("/{id}/checkout", name: "checkout", methods: ['POST'])]
    public function checkout(string $id): Response
    {
        $this->denyAccessUnlessGranted('ROLE_USER');

        $user = $this->getUser();
        if (!$user instanceof User) {
            return $this->redirectToRoute('app_login');
        }

        try {
            $reservation = $this->reservationRepository->find($id);

            if (!$reservation || $reservation->getUser()->getId() !== $user->getId()) {
                throw $this->createNotFoundException('Réservation non trouvée');
            }

            $this->reservationService->checkOut($reservation);

            $this->addFlash('success', 'Check-out effectué avec succès');
            return $this->redirectToRoute('app_reservation_show', ['id' => $id]);

        } catch (\Exception $e) {
            $this->logger->error('Erreur lors du check-out', [
                'reservationId' => $id,
                'error' => $e->getMessage()
            ]);

            $this->addFlash('error', $e->getMessage());
            return $this->redirectToRoute('app_reservation_show', ['id' => $id]);
        }
    }

    /**
     * API - Mes réservations
     * 
    */
    #[Route("/api/my-reservations", name: "api_my_reservations", methods: ['GET'])]
    public function apiMyReservations(Request $request): Response
    {
        $this->denyAccessUnlessGranted('ROLE_USER');

        $user = $this->getUser();
        if (!$user instanceof User) {
            return $this->json(['error' => 'Not authenticated'], Response::HTTP_UNAUTHORIZED);
        }

        $status = $request->query->get('status');

        try {
            $reservations = $this->reservationRepository->findByUser($user);

            if ($status) {
                $reservations = array_filter($reservations, fn($r) => $r->getStatus() === $status);
            }

            return $this->json([
                'success' => true,
                'count' => count($reservations),
                'data' => array_map(fn($r) => [
                    'id' => $r->getId(),
                    'code' => $r->getReservationCode(),
                    'parking' => $r->getParking()->getName(),
                    'startTime' => $r->getStartTime()->format('Y-m-d H:i'),
                    'endTime' => $r->getEndTime()->format('Y-m-d H:i'),
                    'status' => $r->getStatus(),
                    'totalPrice' => $r->getTotalPrice(),
                ], $reservations)
            ]);
        } catch (\Exception $e) {
            return $this->json([
                'success' => false,
                'error' => 'Erreur lors de la récupération'
            ], Response::HTTP_INTERNAL_SERVER_ERROR);
        }
    }

    /**
     * API - Détails d'une réservation
     * 
    */
    #[Route("/api/{id}", name: "api_show", methods: ['GET'])]
    public function apiShow(string $id): Response
    {
        $this->denyAccessUnlessGranted('ROLE_USER');

        $user = $this->getUser();
        if (!$user instanceof User) {
            return $this->json(['error' => 'Not authenticated'], Response::HTTP_UNAUTHORIZED);
        }

        try {
            $reservation = $this->reservationRepository->find($id);

            if (!$reservation || $reservation->getUser()->getId() !== $user->getId()) {
                return $this->json([
                    'error' => 'Réservation non trouvée'
                ], Response::HTTP_NOT_FOUND);
            }

            return $this->json([
                'success' => true,
                'data' => [
                    'id' => $reservation->getId(),
                    'code' => $reservation->getReservationCode(),
                    'parking' => [
                        'id' => $reservation->getParking()->getId(),
                        'name' => $reservation->getParking()->getName(),
                        'address' => $reservation->getParking()->getAddress(),
                    ],
                    'startTime' => $reservation->getStartTime()->format('Y-m-d H:i:s'),
                    'endTime' => $reservation->getEndTime()->format('Y-m-d H:i:s'),
                    'status' => $reservation->getStatus(),
                    'totalPrice' => $reservation->getTotalPrice(),
                    'durationHours' => $reservation->getDurationInHours(),
                ]
            ]);
        } catch (\Exception $e) {
            return $this->json([
                'success' => false,
                'error' => 'Erreur lors de la récupération'
            ], Response::HTTP_INTERNAL_SERVER_ERROR);
        }
    }
}