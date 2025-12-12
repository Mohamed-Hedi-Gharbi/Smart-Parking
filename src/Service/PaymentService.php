<?php

namespace App\Service;

use App\Entity\Payment;
use App\Entity\Reservation;
use App\Entity\User;
use App\Repository\PaymentRepository;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Log\LoggerInterface;
use Exception;

/**
 * Service de gestion des paiements
 * 
 * Responsabilités:
 * - Créer des paiements
 * - Traiter les paiements
 * - Gérer les remboursements
 * - Valider les statuts
 * - Enregistrer les transactions
 */
class PaymentService
{
    private PaymentRepository $paymentRepository;
    private EntityManagerInterface $entityManager;
    private LoggerInterface $logger;
    private NotificationService $notificationService;
    private AuditService $auditService;

    public function __construct(
        PaymentRepository $paymentRepository,
        EntityManagerInterface $entityManager,
        LoggerInterface $logger,
        NotificationService $notificationService,
        AuditService $auditService
    ) {
        $this->paymentRepository = $paymentRepository;
        $this->entityManager = $entityManager;
        $this->logger = $logger;
        $this->notificationService = $notificationService;
        $this->auditService = $auditService;
    }

    /**
     * Créer un paiement pour une réservation
     * 
     * @throws Exception
     */
    public function createPayment(
        Reservation $reservation,
        User $user,
        string $paymentMethod,
        ?string $cardToken = null,
        ?array $metadata = null
    ): Payment {
        try {
            // Vérifier que la réservation n'a pas déjà un paiement
            if ($reservation->getPayment()) {
                throw new Exception('Cette réservation a déjà un paiement associé');
            }

            // Valider le montant
            $amount = (float) $reservation->getTotalPrice();
            if ($amount <= 0) {
                throw new Exception('Le montant du paiement doit être positif');
            }

            // Créer le paiement
            $payment = new Payment();
            $payment->setReservation($reservation);
            $payment->setUser($user);
            $payment->setAmount((string) $amount);
            $payment->setPaymentMethod($paymentMethod);
            $payment->setCardToken($cardToken);
            $payment->setStatus(Payment::STATUS_PENDING);
            $payment->setMetadata($metadata ?? []);

            $this->entityManager->persist($payment);
            $this->entityManager->flush();

            $this->logger->info('Paiement créé', [
                'paymentId' => $payment->getId(),
                'amount' => $amount,
                'method' => $paymentMethod
            ]);

            return $payment;
        } catch (Exception $e) {
            $this->logger->error('Erreur lors de la création du paiement', [
                'error' => $e->getMessage()
            ]);
            throw $e;
        }
    }

    /**
     * Traiter un paiement avec validation
     * 
     * @throws Exception
     */
    public function processPayment(
        Payment $payment,
        string $token,
        array $additionalData = []
    ): bool {
        try {
            // Vérifier le statut
            if ($payment->getStatus() !== Payment::STATUS_PENDING) {
                throw new Exception('Ce paiement a déjà été traité');
            }

            // Valider le token
            if (empty($token) || strlen($token) < 10) {
                throw new Exception('Token de paiement invalide');
            }

            // Simuler le traitement du paiement
            // En production, appeler votre service de paiement (Stripe, PayPal, etc.)
            $paymentProcessed = $this->validatePaymentWithProvider(
                $payment,
                $token,
                $additionalData
            );

            if (!$paymentProcessed) {
                $payment->setStatus(Payment::STATUS_FAILED);
                $payment->setFailureReason('Échec du traitement auprès du fournisseur');
                $this->entityManager->persist($payment);
                $this->entityManager->flush();

                $this->notificationService->notifyPaymentFailed(
                    $payment->getUser(),
                    $payment
                );

                throw new Exception('Le paiement a échoué');
            }

            // Marquer comme complété
            $payment->setStatus(Payment::STATUS_COMPLETED);
            $payment->setProcessedAt(new \DateTimeImmutable());

            // Stocker l'identifiant de transaction du fournisseur
            if (isset($additionalData['provider_transaction_id'])) {
                $payment->setCardToken($additionalData['provider_transaction_id']);
            }

            $this->entityManager->persist($payment);
            $this->entityManager->flush();

            // Confirmer la réservation associée
            $reservation = $payment->getReservation();
            if ($reservation) {
                $reservation->setStatus('confirmed');
                $this->entityManager->persist($reservation);
                $this->entityManager->flush();
            }

            // Envoyer les notifications
            $this->notificationService->notifyPaymentConfirmed(
                $payment->getUser(),
                $payment
            );

            // Enregistrer l'audit
            $this->auditService->logAction(
                $payment->getUser(),
                'PAYMENT_PROCESSED',
                'Payment',
                $payment->getId(),
                [
                    'amount' => $payment->getAmount(),
                    'method' => $payment->getPaymentMethod(),
                    'transactionId' => $payment->getTransactionId()
                ]
            );

            $this->logger->info('Paiement traité avec succès', [
                'paymentId' => $payment->getId(),
                'amount' => $payment->getAmount()
            ]);

            return true;
        } catch (Exception $e) {
            $this->logger->error('Erreur lors du traitement du paiement', [
                'error' => $e->getMessage(),
                'paymentId' => $payment->getId()
            ]);
            throw $e;
        }
    }

    /**
     * Rembourser un paiement
     * 
     * @throws Exception
     */
    public function refundPayment(
        Payment $payment,
        ?float $refundAmount = null,
        string $reason = ''
    ): bool {
        try {
            // Vérifier si le paiement peut être remboursé
            if ($payment->getStatus() !== Payment::STATUS_COMPLETED) {
                throw new Exception('Seuls les paiements complétés peuvent être remboursés');
            }

            // Utiliser le montant total par défaut
            if ($refundAmount === null) {
                $refundAmount = (float) $payment->getAmount();
            }

            // Valider le montant
            if ($refundAmount <= 0 || $refundAmount > (float) $payment->getAmount()) {
                throw new Exception('Le montant du remboursement est invalide');
            }

            // Traiter le remboursement auprès du fournisseur
            $refundProcessed = $this->processRefundWithProvider($payment, $refundAmount);

            if (!$refundProcessed) {
                throw new Exception('Le remboursement a échoué auprès du fournisseur');
            }

            // Mettre à jour le paiement
            $payment->setStatus(Payment::STATUS_REFUNDED);
            $payment->setRefundedAmount((string) $refundAmount);
            $payment->setRefundReason($reason);
            $payment->setRefundedAt(new \DateTimeImmutable());

            $this->entityManager->persist($payment);
            $this->entityManager->flush();

            // Notifier l'utilisateur
            $this->notificationService->notifyPaymentRefunded(
                $payment->getUser(),
                $payment,
                $refundAmount
            );

            // Enregistrer l'audit
            $this->auditService->logAction(
                $payment->getUser(),
                'PAYMENT_REFUNDED',
                'Payment',
                $payment->getId(),
                [
                    'originalAmount' => $payment->getAmount(),
                    'refundAmount' => $refundAmount,
                    'reason' => $reason
                ]
            );

            $this->logger->info('Paiement remboursé', [
                'paymentId' => $payment->getId(),
                'refundAmount' => $refundAmount,
                'reason' => $reason
            ]);

            return true;
        } catch (Exception $e) {
            $this->logger->error('Erreur lors du remboursement du paiement', [
                'error' => $e->getMessage(),
                'paymentId' => $payment->getId()
            ]);
            throw $e;
        }
    }

    /**
     * Obtenir l'historique des paiements d'un utilisateur
     */
    public function getUserPaymentHistory(User $user, int $limit = 20): array
    {
        try {
            $payments = $this->paymentRepository->findByUser($user);
            return array_slice($payments, 0, $limit);
        } catch (Exception $e) {
            $this->logger->error('Erreur lors de la récupération de l\'historique', [
                'error' => $e->getMessage()
            ]);
            return [];
        }
    }

    /**
     * Obtenir les statistiques des paiements
     */
    public function getPaymentStats(?string $period = null): array
    {
        try {
            $startDate = null;
            $endDate = null;

            // Déterminer la période
            if ($period === 'today') {
                $startDate = new \DateTime('today');
                $endDate = new \DateTime('tomorrow');
            } elseif ($period === 'week') {
                $startDate = new \DateTime('monday this week');
                $endDate = new \DateTime('sunday this week');
            } elseif ($period === 'month') {
                $startDate = new \DateTime('first day of this month');
                $endDate = new \DateTime('first day of next month');
            }

            $stats = $this->paymentRepository->getPaymentStats($startDate, $endDate);

            return [
                'totalPayments' => $stats['totalPayments'] ?? 0,
                'totalAmount' => $stats['totalAmount'] ?? 0,
                'successfulPayments' => $stats['successfulPayments'] ?? 0,
                'failedPayments' => $stats['failedPayments'] ?? 0,
                'successRate' => $this->calculateSuccessRate(
                    $stats['successfulPayments'] ?? 0,
                    $stats['totalPayments'] ?? 0
                ),
            ];
        } catch (Exception $e) {
            $this->logger->error('Erreur lors de la récupération des statistiques', [
                'error' => $e->getMessage()
            ]);
            return [];
        }
    }

    /**
     * Valider la sécurité du paiement
     */
    public function validatePaymentSecurity(Payment $payment): bool
    {
        try {
            // Vérifier montant raisonnable
            $amount = (float) $payment->getAmount();
            if ($amount > 10000) { // Limite de 10000 par transaction
                return false;
            }

            // Vérifier que c'est lié à une réservation valide
            if (!$payment->getReservation()) {
                return false;
            }

            return true;
        } catch (Exception $e) {
            $this->logger->error('Erreur lors de la validation de sécurité', [
                'error' => $e->getMessage()
            ]);
            return false;
        }
    }

    /**
     * Calculer le taux de succès des paiements
     */
    private function calculateSuccessRate(int $successful, int $total): float
    {
        if ($total === 0) {
            return 0;
        }
        return round(($successful / $total) * 100, 2);
    }

    /**
     * Valider le paiement auprès du fournisseur (simulé)
     * 
     * À remplacer par votre intégration réelle (Stripe, PayPal, etc.)
     */
    private function validatePaymentWithProvider(
        Payment $payment,
        string $token,
        array $additionalData
    ): bool {
        // Simulation du traitement
        // En production, appeler l'API du fournisseur
        
        $this->logger->info('Validation du paiement auprès du fournisseur', [
            'paymentId' => $payment->getId(),
            'method' => $payment->getPaymentMethod()
        ]);

        // Retourner true pour simulation (remplacer par logique réelle)
        return true;
    }

    /**
     * Traiter le remboursement auprès du fournisseur (simulé)
     */
    private function processRefundWithProvider(Payment $payment, float $amount): bool
    {
        // Simulation du remboursement
        // En production, appeler l'API du fournisseur

        $this->logger->info('Traitement du remboursement auprès du fournisseur', [
            'paymentId' => $payment->getId(),
            'amount' => $amount
        ]);

        // Retourner true pour simulation (remplacer par logique réelle)
        return true;
    }
}