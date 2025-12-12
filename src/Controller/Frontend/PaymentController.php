<?php

namespace App\Controller\Frontend;

use App\Entity\Payment;
use App\Entity\Reservation;
use App\Entity\User;
use App\Repository\PaymentRepository;
use App\Repository\ReservationRepository;
use App\Service\PaymentService;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Annotation\Route;
use Psr\Log\LoggerInterface;

#[Route('/payments', name: 'app_payment_')]
class PaymentController extends AbstractController
{
    private PaymentService $paymentService;
    private PaymentRepository $paymentRepository;
    private ReservationRepository $reservationRepository;
    private LoggerInterface $logger;

    public function __construct(
        PaymentService $paymentService,
        PaymentRepository $paymentRepository,
        ReservationRepository $reservationRepository,
        LoggerInterface $logger
    ) {
        $this->paymentService = $paymentService;
        $this->paymentRepository = $paymentRepository;
        $this->reservationRepository = $reservationRepository;
        $this->logger = $logger;
    }

    /**
     * Créer un paiement pour une réservation
     * 
     */
    #[Route("/new/{reservationId}", name: "new", methods: ["GET", "POST"])]
    public function new(string $reservationId, Request $request): Response
    {
        $this->denyAccessUnlessGranted('ROLE_USER');

        $user = $this->getUser();
        if (!$user instanceof User) {
            return $this->redirectToRoute('app_login');
        }

        try {
            $reservation = $this->reservationRepository->find($reservationId);

            if (!$reservation || $reservation->getUser()->getId() !== $user->getId()) {
                throw $this->createNotFoundException('Réservation non trouvée');
            }

            // Vérifier que la réservation n'a pas déjà un paiement
            if ($reservation->getPayment()) {
                $this->addFlash('info', 'Un paiement existe déjà pour cette réservation');
                return $this->redirectToRoute('app_payment_show', ['id' => $reservation->getPayment()->getId()]);
            }

            if ($request->isMethod('POST')) {
                return $this->handlePaymentCreation($reservation, $request);
            }

            return $this->render('frontend/payment/new.html.twig', [
                'reservation' => $reservation,
            ]);
        } catch (\Exception $e) {
            $this->logger->error('Erreur lors de la création du paiement', [
                'reservationId' => $reservationId,
                'error' => $e->getMessage()
            ]);

            $this->addFlash('error', 'Erreur lors du traitement du paiement');
            return $this->redirectToRoute('app_reservation_show', ['id' => $reservationId]);
        }
    }

    /**
     * Traiter la création d'un paiement
     */
    private function handlePaymentCreation(Reservation $reservation, Request $request): Response
    {
        $user = $this->getUser();
        if (!$user instanceof User) {
            return $this->redirectToRoute('app_login');
        }

        $data = $request->request->all();

        $errors = [];

        if (empty($data['payment_method'])) {
            $errors['payment_method'] = 'La méthode de paiement est requise';
        }

        if (!empty($errors)) {
            return $this->render('frontend/payment/new.html.twig', [
                'reservation' => $reservation,
                'errors' => $errors,
            ]);
        }

        try {
            $payment = $this->paymentService->createPayment(
                reservation: $reservation,
                user: $user,
                paymentMethod: $data['payment_method'],
                cardToken: $data['card_token'] ?? null,
                metadata: [
                    'userAgent' => $request->headers->get('User-Agent'),
                    'ipAddress' => $request->getClientIp(),
                ]
            );

            return $this->redirectToRoute('app_payment_checkout', ['id' => $payment->getId()]);

        } catch (\Exception $e) {
            $this->logger->error('Erreur lors de la création du paiement', [
                'error' => $e->getMessage()
            ]);

            $this->addFlash('error', $e->getMessage());
            return $this->redirectToRoute('app_payment_new', ['reservationId' => $reservation->getId()]);
        }
    }

    /**
     * Page de paiement (checkout)
     * 
     */
    #[Route("/{id}/checkout", name:"checkout", methods: ["GET", "POST"])]
    public function checkout(string $id, Request $request): Response
    {
        $this->denyAccessUnlessGranted('ROLE_USER');

        $user = $this->getUser();
        if (!$user instanceof User) {
            return $this->redirectToRoute('app_login');
        }

        try {
            $payment = $this->paymentRepository->find($id);

            if (!$payment || $payment->getUser()->getId() !== $user->getId()) {
                throw $this->createNotFoundException('Paiement non trouvé');
            }

            // Si le paiement est déjà traité, rediriger
            if ($payment->getStatus() === Payment::STATUS_COMPLETED) {
                $this->addFlash('info', 'Ce paiement a déjà été traité');
                return $this->redirectToRoute('app_payment_show', ['id' => $payment->getId()]);
            }

            if ($request->isMethod('POST')) {
                return $this->processPayment($payment, $request);
            }

            return $this->render('frontend/payment/checkout.html.twig', [
                'payment' => $payment,
                'reservation' => $payment->getReservation(),
            ]);
        } catch (\Exception $e) {
            $this->logger->error('Erreur lors du checkout', [
                'paymentId' => $id,
                'error' => $e->getMessage()
            ]);

            $this->addFlash('error', 'Erreur lors du paiement');
            return $this->redirectToRoute('app_dashboard');
        }
    }

    /**
     * Traiter le paiement
     */
    private function processPayment(Payment $payment, Request $request): Response
    {
        $data = $request->request->all();

        try {
            $token = $data['payment_token'] ?? null;

            if (!$token) {
                throw new \Exception('Token de paiement requis');
            }

            $this->paymentService->processPayment(
                payment: $payment,
                token: $token,
                additionalData: [
                    'userAgent' => $request->headers->get('User-Agent'),
                    'ipAddress' => $request->getClientIp(),
                ]
            );

            $this->addFlash('success', 'Paiement réussi! Votre réservation est confirmée.');
            return $this->redirectToRoute('app_payment_success', ['id' => $payment->getId()]);

        } catch (\Exception $e) {
            $this->logger->error('Erreur lors du traitement du paiement', [
                'paymentId' => $payment->getId(),
                'error' => $e->getMessage()
            ]);

            $this->addFlash('error', $e->getMessage());
            return $this->redirectToRoute('app_payment_checkout', ['id' => $payment->getId()]);
        }
    }

    /**
     * Confirmation de paiement
     * 
     */
    #[Route("/{id}/success", name:"success", methods:["GET"])]
    public function success(string $id): Response
    {
        $this->denyAccessUnlessGranted('ROLE_USER');

        $user = $this->getUser();
        if (!$user instanceof User) {
            return $this->redirectToRoute('app_login');
        }

        try {
            $payment = $this->paymentRepository->find($id);

            if (!$payment || $payment->getUser()->getId() !== $user->getId()) {
                throw $this->createNotFoundException('Paiement non trouvé');
            }

            return $this->render('frontend/payment/success.html.twig', [
                'payment' => $payment,
                'reservation' => $payment->getReservation(),
            ]);
        } catch (\Exception $e) {
            return $this->redirectToRoute('app_dashboard');
        }
    }

    /**
     * Affichage d'un paiement
     * 
     */
    #[Route("/{id}", name:"show", methods:["GET"])]
    public function show(string $id): Response
    {
        $this->denyAccessUnlessGranted('ROLE_USER');

        $user = $this->getUser();
        if (!$user instanceof User) {
            return $this->redirectToRoute('app_login');
        }

        try {
            $payment = $this->paymentRepository->find($id);

            if (!$payment || $payment->getUser()->getId() !== $user->getId()) {
                throw $this->createNotFoundException('Paiement non trouvé');
            }

            return $this->render('frontend/payment/show.html.twig', [
                'payment' => $payment,
                'reservation' => $payment->getReservation(),
            ]);
        } catch (\Exception $e) {
            $this->addFlash('error', 'Paiement non trouvé');
            return $this->redirectToRoute('app_dashboard');
        }
    }

    /**
     * Liste de mes paiements
     * 
     */
    #[Route("/", name:"index", methods:["GET"])]
    public function index(Request $request): Response
    {
        $this->denyAccessUnlessGranted('ROLE_USER');

        $user = $this->getUser();
        if (!$user instanceof User) {
            return $this->redirectToRoute('app_login');
        }

        $status = $request->query->get('status');

        try {
            $payments = $this->paymentRepository->findByUser($user);

            if ($status) {
                $payments = array_filter($payments, fn($p) => $p->getStatus() === $status);
            }

            // Trier par date décroissante
            usort($payments, fn($a, $b) => $b->getCreatedAt() <=> $a->getCreatedAt());

            return $this->render('frontend/payment/index.html.twig', [
                'payments' => $payments,
                'statusFilter' => $status,
            ]);
        } catch (\Exception $e) {
            $this->logger->error('Erreur lors de la récupération des paiements', [
                'error' => $e->getMessage()
            ]);

            $this->addFlash('error', 'Erreur lors du chargement des paiements');
            return $this->redirectToRoute('app_dashboard');
        }
    }

    /**
     * Demander un remboursement
     * 
     */
    #[Route("/{id}/refund-request", name:"refund_request", methods:["POST"])]
    public function refundRequest(string $id, Request $request): Response
    {
        $this->denyAccessUnlessGranted('ROLE_USER');

        $user = $this->getUser();
        if (!$user instanceof User) {
            return $this->redirectToRoute('app_login');
        }

        try {
            $payment = $this->paymentRepository->find($id);

            if (!$payment || $payment->getUser()->getId() !== $user->getId()) {
                throw $this->createNotFoundException('Paiement non trouvé');
            }

            if ($payment->getStatus() !== Payment::STATUS_COMPLETED) {
                throw new \Exception('Seuls les paiements complétés peuvent être remboursés');
            }

            $reason = $request->request->get('reason', 'Remboursement demandé par l\'utilisateur');

            $this->paymentService->refundPayment(
                payment: $payment,
                reason: $reason
            );

            $this->addFlash('success', 'Remboursement traité avec succès');
            return $this->redirectToRoute('app_payment_show', ['id' => $payment->getId()]);

        } catch (\Exception $e) {
            $this->logger->error('Erreur lors de la demande de remboursement', [
                'paymentId' => $id,
                'error' => $e->getMessage()
            ]);

            $this->addFlash('error', $e->getMessage());
            return $this->redirectToRoute('app_payment_show', ['id' => $id]);
        }
    }

    /**
     * API - Mes paiements
     * 
     */
    #[Route("/api/my-payments", name:"api_my_payments", methods:["GET"])]
    public function apiMyPayments(Request $request): Response
    {
        $this->denyAccessUnlessGranted('ROLE_USER');

        $user = $this->getUser();
        if (!$user instanceof User) {
            return $this->json(['error' => 'Not authenticated'], Response::HTTP_UNAUTHORIZED);
        }

        $status = $request->query->get('status');

        try {
            $payments = $this->paymentRepository->findByUser($user);

            if ($status) {
                $payments = array_filter($payments, fn($p) => $p->getStatus() === $status);
            }

            return $this->json([
                'success' => true,
                'count' => count($payments),
                'data' => array_map(fn($p) => [
                    'id' => $p->getId(),
                    'transactionId' => $p->getTransactionId(),
                    'amount' => $p->getAmount(),
                    'currency' => $p->getCurrency(),
                    'status' => $p->getStatus(),
                    'method' => $p->getPaymentMethod(),
                    'createdAt' => $p->getCreatedAt()->format('Y-m-d H:i:s'),
                ], $payments)
            ]);
        } catch (\Exception $e) {
            return $this->json([
                'success' => false,
                'error' => 'Erreur lors de la récupération'
            ], Response::HTTP_INTERNAL_SERVER_ERROR);
        }
    }

    /**
     * API - Détails d'un paiement
     * 
    */
    #[Route("/api/{id}", name:"api_show", methods:["GET"])]
    public function apiShow(string $id): Response
    {
        $this->denyAccessUnlessGranted('ROLE_USER');

        $user = $this->getUser();
        if (!$user instanceof User) {
            return $this->json(['error' => 'Not authenticated'], Response::HTTP_UNAUTHORIZED);
        }

        try {
            $payment = $this->paymentRepository->find($id);

            if (!$payment || $payment->getUser()->getId() !== $user->getId()) {
                return $this->json([
                    'error' => 'Paiement non trouvé'
                ], Response::HTTP_NOT_FOUND);
            }

            return $this->json([
                'success' => true,
                'data' => [
                    'id' => $payment->getId(),
                    'transactionId' => $payment->getTransactionId(),
                    'amount' => $payment->getAmount(),
                    'currency' => $payment->getCurrency(),
                    'status' => $payment->getStatus(),
                    'method' => $payment->getPaymentMethod(),
                    'createdAt' => $payment->getCreatedAt()->format('Y-m-d H:i:s'),
                    'processedAt' => $payment->getProcessedAt()?->format('Y-m-d H:i:s'),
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