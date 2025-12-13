<?php

namespace App\Service;

use App\Entity\Notification;
use App\Entity\User;
use App\Entity\Reservation;
use App\Entity\Payment;
use App\Repository\NotificationRepository;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Log\LoggerInterface;
use Exception;

/**
 * Service de gestion des notifications
 * 
 * Responsabilités:
 * - Créer des notifications
 * - Envoyer des notifications
 * - Gérer les canaux de communication
 * - Marquer comme lues
 * - Gérer les préférences
 */
class NotificationService
{
    private NotificationRepository $notificationRepository;
    private EntityManagerInterface $entityManager;
    private LoggerInterface $logger;

    public function __construct(
        NotificationRepository $notificationRepository,
        EntityManagerInterface $entityManager,
        LoggerInterface $logger
    ) {
        $this->notificationRepository = $notificationRepository;
        $this->entityManager = $entityManager;
        $this->logger = $logger;
    }

    /**
     * Créer une notification générique
     * 
     * @throws Exception
     */
    public function createNotification(
        User $user,
        string $type,
        string $title,
        string $message,
        ?array $data = null,
        ?string $sendChannel = null,
        ?\DateTimeImmutable $expiresAt = null
    ): Notification {
        try {
            // Valider le type
            $validTypes = [
                Notification::TYPE_RESERVATION,
                Notification::TYPE_PAYMENT,
                Notification::TYPE_ALERT,
                Notification::TYPE_SYSTEM,
                Notification::TYPE_PROMOTION,
            ];

            if (!in_array($type, $validTypes)) {
                throw new Exception("Type de notification invalide: $type");
            }

            // Créer la notification
            $notification = new Notification();
            $notification->setUser($user);
            $notification->setType($type);
            $notification->setTitle($title);
            $notification->setMessage($message);
            $notification->setData($data ?? []);
            $notification->setSendChannel($sendChannel);
            $notification->setExpiresAt($expiresAt);

            $this->entityManager->persist($notification);
            $this->entityManager->flush();

            // Envoyer si un canal est spécifié
            if ($sendChannel) {
                $this->sendNotification($notification);
            }

            $this->logger->info('Notification créée', [
                'notificationId' => $notification->getId(),
                'userId' => $user->getId(),
                'type' => $type
            ]);

            return $notification;
        } catch (Exception $e) {
            $this->logger->error('Erreur lors de la création de la notification', [
                'error' => $e->getMessage()
            ]);
            throw $e;
        }
    }

    /**
     * Notifier la création d'une réservation
     */
    public function notifyReservationCreated(User $user, Reservation $reservation): void
    {
        try {
            $this->createNotification(
                $user,
                Notification::TYPE_RESERVATION,
                'Réservation créée',
                sprintf(
                    'Votre réservation #%s pour %s a été créée. Confirmez votre paiement pour valider.',
                    $reservation->getReservationCode(),
                    $reservation->getParking()->getName()
                ),
                [
                    'reservationId' => $reservation->getId(),
                    'reservationCode' => $reservation->getReservationCode(),
                    'parkingName' => $reservation->getParking()->getName(),
                ],
                'email',
                (new \DateTimeImmutable())->modify('+7 days')
            );
        } catch (Exception $e) {
            $this->logger->error('Erreur lors de la notification de création de réservation', [
                'error' => $e->getMessage()
            ]);
        }
    }

    /**
     * Notifier la confirmation d'une réservation
     */
    public function notifyReservationConfirmed(User $user, Reservation $reservation): void
    {
        try {
            $this->createNotification(
                $user,
                Notification::TYPE_RESERVATION,
                'Réservation confirmée',
                sprintf(
                    'Votre réservation #%s est confirmée pour le %s de %s à %s.',
                    $reservation->getReservationCode(),
                    $reservation->getStartTime()->format('d/m/Y'),
                    $reservation->getStartTime()->format('H:i'),
                    $reservation->getEndTime()->format('H:i')
                ),
                [
                    'reservationId' => $reservation->getId(),
                    'reservationCode' => $reservation->getReservationCode(),
                    'startTime' => $reservation->getStartTime()->format('d/m/Y H:i'),
                    'endTime' => $reservation->getEndTime()->format('d/m/Y H:i'),
                    'parkingName' => $reservation->getParking()->getName(),
                    'spaceNumber' => $reservation->getParkingSpace()?->getSpaceNumber(),
                ],
                'email',
                (new \DateTimeImmutable())->modify('+1 day')
            );
        } catch (Exception $e) {
            $this->logger->error('Erreur lors de la notification de confirmation', [
                'error' => $e->getMessage()
            ]);
        }
    }

    /**
     * Notifier le completion d'une réservation
     */
    public function notifyReservationCompleted(User $user, Reservation $reservation): void
    {
        try {
            $this->createNotification(
                $user,
                Notification::TYPE_RESERVATION,
                'Réservation complétée',
                sprintf(
                    'Votre réservation #%s est complétée. Merci d\'avoir utilisé Smart Parking!',
                    $reservation->getReservationCode()
                ),
                [
                    'reservationId' => $reservation->getId(),
                    'reservationCode' => $reservation->getReservationCode(),
                    'duration' => $reservation->getDurationInHours(),
                    'totalPrice' => $reservation->getTotalPrice(),
                ],
                'email',
                (new \DateTimeImmutable())->modify('+30 days')
            );
        } catch (Exception $e) {
            $this->logger->error('Erreur lors de la notification de completion', [
                'error' => $e->getMessage()
            ]);
        }
    }

    /**
     * Notifier l'annulation d'une réservation
     */
    public function notifyReservationCancelled(
        User $user,
        Reservation $reservation,
        string $reason = ''
    ): void {
        try {
            $this->createNotification(
                $user,
                Notification::TYPE_RESERVATION,
                'Réservation annulée',
                sprintf(
                    'Votre réservation #%s a été annulée. Raison: %s',
                    $reservation->getReservationCode(),
                    $reason ?: 'Non spécifiée'
                ),
                [
                    'reservationId' => $reservation->getId(),
                    'reservationCode' => $reservation->getReservationCode(),
                    'reason' => $reason,
                ],
                'email',
                (new \DateTimeImmutable())->modify('+30 days')
            );
        } catch (Exception $e) {
            $this->logger->error('Erreur lors de la notification d\'annulation', [
                'error' => $e->getMessage()
            ]);
        }
    }

    /**
     * Notifier la confirmation d'un paiement
     */
    public function notifyPaymentConfirmed(User $user, Payment $payment): void
    {
        try {
            $this->createNotification(
                $user,
                Notification::TYPE_PAYMENT,
                'Paiement confirmé',
                sprintf(
                    'Votre paiement de %.2f TND a été confirmé. Transaction: %s',
                    $payment->getAmount(),
                    $payment->getTransactionId()
                ),
                [
                    'paymentId' => $payment->getId(),
                    'transactionId' => $payment->getTransactionId(),
                    'amount' => $payment->getAmount(),
                    'method' => $payment->getPaymentMethod(),
                ],
                'email',
                (new \DateTimeImmutable())->modify('+30 days')
            );
        } catch (Exception $e) {
            $this->logger->error('Erreur lors de la notification de paiement confirmé', [
                'error' => $e->getMessage()
            ]);
        }
    }

    /**
     * Notifier l'échec d'un paiement
     */
    public function notifyPaymentFailed(User $user, Payment $payment): void
    {
        try {
            $this->createNotification(
                $user,
                Notification::TYPE_ALERT,
                'Paiement échoué',
                sprintf(
                    'Votre paiement de %.2f TND a échoué. Raison: %s. Veuillez réessayer.',
                    $payment->getAmount(),
                    $payment->getFailureReason() ?: 'Non spécifiée'
                ),
                [
                    'paymentId' => $payment->getId(),
                    'transactionId' => $payment->getTransactionId(),
                    'amount' => $payment->getAmount(),
                    'failureReason' => $payment->getFailureReason(),
                ],
                'email'
            );
        } catch (Exception $e) {
            $this->logger->error('Erreur lors de la notification de paiement échoué', [
                'error' => $e->getMessage()
            ]);
        }
    }

    /**
     * Notifier un remboursement
     */
    public function notifyPaymentRefunded(User $user, Payment $payment, float $amount): void
    {
        try {
            $this->createNotification(
                $user,
                Notification::TYPE_PAYMENT,
                'Remboursement traité',
                sprintf(
                    'Un remboursement de %.2f TND a été effectué vers votre compte.',
                    $amount
                ),
                [
                    'paymentId' => $payment->getId(),
                    'refundAmount' => $amount,
                    'refundReason' => $payment->getRefundReason(),
                ],
                'email',
                (new \DateTimeImmutable())->modify('+30 days')
            );
        } catch (Exception $e) {
            $this->logger->error('Erreur lors de la notification de remboursement', [
                'error' => $e->getMessage()
            ]);
        }
    }

    /**
     * Notifier un rappel de réservation imminente
     */
    public function notifyReservationReminder(User $user, Reservation $reservation): void
    {
        try {
            $hoursUntil = ($reservation->getStartTime()->getTimestamp() - time()) / 3600;

            $this->createNotification(
                $user,
                Notification::TYPE_ALERT,
                'Rappel de réservation',
                sprintf(
                    'Votre réservation #%s au parking %s commence dans %.0f heures (%s à %s)',
                    $reservation->getReservationCode(),
                    $reservation->getParking()->getName(),
                    $hoursUntil,
                    $reservation->getStartTime()->format('H:i'),
                    $reservation->getEndTime()->format('H:i')
                ),
                [
                    'reservationId' => $reservation->getId(),
                    'reservationCode' => $reservation->getReservationCode(),
                    'hoursUntil' => $hoursUntil,
                ],
                'email'
            );
        } catch (Exception $e) {
            $this->logger->error('Erreur lors de la notification de rappel', [
                'error' => $e->getMessage()
            ]);
        }
    }

    /**
     * Marquer une notification comme lue
     */
    public function markAsRead(Notification $notification): void
    {
        try {
            $notification->setIsRead(true);
            $this->entityManager->persist($notification);
            $this->entityManager->flush();

            $this->logger->info('Notification marquée comme lue', [
                'notificationId' => $notification->getId()
            ]);
        } catch (Exception $e) {
            $this->logger->error('Erreur lors du marquage comme lue', [
                'error' => $e->getMessage()
            ]);
        }
    }

    /**
     * Marquer toutes les notifications comme lues
     */
    public function markAllAsRead(User $user): void
    {
        try {
            $notifications = $this->notificationRepository->findUnreadByUser($user);

            foreach ($notifications as $notification) {
                $notification->setIsRead(true);
                $this->entityManager->persist($notification);
            }

            $this->entityManager->flush();

            $this->logger->info('Toutes les notifications marquées comme lues', [
                'userId' => $user->getId()
            ]);
        } catch (Exception $e) {
            $this->logger->error('Erreur lors du marquage de toutes comme lues', [
                'error' => $e->getMessage()
            ]);
        }
    }

    /**
     * Supprimer une notification
     */
    public function deleteNotification(Notification $notification): void
    {
        try {
            $notification->setIsDeleted(true);
            $this->entityManager->persist($notification);
            $this->entityManager->flush();

            $this->logger->info('Notification supprimée', [
                'notificationId' => $notification->getId()
            ]);
        } catch (Exception $e) {
            $this->logger->error('Erreur lors de la suppression', [
                'error' => $e->getMessage()
            ]);
        }
    }

    /**
     * Obtenir les notifications non lues d'un utilisateur
     */
    public function getUnreadNotifications(User $user): array
    {
        try {
            return $this->notificationRepository->findUnreadByUser($user);
        } catch (Exception $e) {
            $this->logger->error('Erreur lors de la récupération des notifications non lues', [
                'error' => $e->getMessage()
            ]);
            return [];
        }
    }

    /**
     * Compter les notifications non lues
     */
    public function countUnreadNotifications(User $user): int
    {
        try {
            return $this->notificationRepository->countUnreadByUser($user);
        } catch (Exception $e) {
            $this->logger->error('Erreur lors du comptage des notifications non lues', [
                'error' => $e->getMessage()
            ]);
            return 0;
        }
    }

    /**
     * Envoyer une notification
     */
    private function sendNotification(Notification $notification): void
    {
        try {
            // Implémenter la logique d'envoi selon le canal
            $channel = $notification->getSendChannel() ?? 'database';

            switch ($channel) {
                case 'email':
                    $this->sendEmailNotification($notification);
                    break;
                case 'sms':
                    $this->sendSmsNotification($notification);
                    break;
                case 'push':
                    $this->sendPushNotification($notification);
                    break;
            }

            $notification->setIsSent(true);
            $this->entityManager->persist($notification);
            $this->entityManager->flush();

            $this->logger->info('Notification envoyée', [
                'notificationId' => $notification->getId(),
                'channel' => $channel
            ]);
        } catch (Exception $e) {
            $this->logger->error('Erreur lors de l\'envoi de la notification', [
                'error' => $e->getMessage()
            ]);
        }
    }

    /**
     * Envoyer par email
     */
    private function sendEmailNotification(Notification $notification): void
    {
        // À implémenter avec votre service d'email
        $this->logger->info('Email notification queue', [
            'to' => $notification->getUser()->getEmail(),
            'subject' => $notification->getTitle()
        ]);
    }

    /**
     * Envoyer par SMS
     */
    private function sendSmsNotification(Notification $notification): void
    {
        // À implémenter avec votre service SMS
        $this->logger->info('SMS notification queue', [
            'to' => $notification->getUser()->getPhone(),
            'message' => $notification->getMessage()
        ]);
    }

    /**
     * Envoyer par push notification
     */
    private function sendPushNotification(Notification $notification): void
    {
        // À implémenter avec votre service de push
        $this->logger->info('Push notification queue', [
            'userId' => $notification->getUser()->getId(),
            'title' => $notification->getTitle()
        ]);
    }
}