<?php

namespace App\Service;

use App\Entity\Reservation;
use App\Entity\Parking;
use App\Entity\ParkingSpace;
use App\Entity\User;
use App\Repository\ReservationRepository;
use App\Repository\ParkingSpaceRepository;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Log\LoggerInterface;
use Exception;

/**
 * Service de gestion des réservations de parkings
 * 
 * Responsabilités:
 * - Créer des réservations
 * - Valider les disponibilités
 * - Gérer les conflits de réservation
 * - Annuler des réservations
 * - Calculer les prix
 */
class ReservationService
{
    private ReservationRepository $reservationRepository;
    private ParkingSpaceRepository $parkingSpaceRepository;
    private EntityManagerInterface $entityManager;
    private LoggerInterface $logger;
    private NotificationService $notificationService;

    public function __construct(
        ReservationRepository $reservationRepository,
        ParkingSpaceRepository $parkingSpaceRepository,
        EntityManagerInterface $entityManager,
        LoggerInterface $logger,
        NotificationService $notificationService
    ) {
        $this->reservationRepository = $reservationRepository;
        $this->parkingSpaceRepository = $parkingSpaceRepository;
        $this->entityManager = $entityManager;
        $this->logger = $logger;
        $this->notificationService = $notificationService;
    }

    /**
     * Créer une nouvelle réservation
     * 
     * @throws Exception
     */
    public function createReservation(
        User $user,
        Parking $parking,
        \DateTimeImmutable $startTime,
        \DateTimeImmutable $endTime,
        ?ParkingSpace $parkingSpace = null,
        ?string $vehicleRegistration = null,
        ?string $vehicleType = null,
        ?string $notes = null
    ): Reservation {
        try {
            // Valider les horaires
            $this->validateTimeRange($startTime, $endTime);

            // Vérifier les conflits de réservation
            $conflicts = $this->reservationRepository->findConflictingReservations(
                $startTime,
                $endTime,
                $parking
            );

            if (!empty($conflicts)) {
                throw new Exception('Des créneaux horaires ne sont pas disponibles à ces heures');
            }

            // Vérifier la disponibilité du parking
            if ($parking->getAvailableSpaces() <= 0) {
                throw new Exception('Aucun espace disponible dans ce parking');
            }

            // Si pas d'espace spécifique, en attribuer un automatiquement
            if (!$parkingSpace) {
                $availableSpaces = $this->parkingSpaceRepository->findAvailableByParking($parking);
                if (empty($availableSpaces)) {
                    throw new Exception('Aucun espace de stationnement disponible');
                }
                $parkingSpace = $availableSpaces[0];
            }

            // Créer la réservation
            $reservation = new Reservation();
            $reservation->setUser($user);
            $reservation->setParking($parking);
            $reservation->setParkingSpace($parkingSpace);
            $reservation->setStartTime($startTime);
            $reservation->setEndTime($endTime);
            $reservation->setVehicleRegistration($vehicleRegistration);
            $reservation->setVehicleType($vehicleType);
            $reservation->setNotes($notes);
            $reservation->setStatus(Reservation::STATUS_PENDING);

            // Calculer le prix total
            $totalPrice = $this->calculatePrice($parking, $startTime, $endTime);
            $reservation->setTotalPrice((string) $totalPrice);

            // Mettre à jour le statut de l'espace
            $parkingSpace->setStatus(ParkingSpace::STATUS_RESERVED);
            $parking->setAvailableSpaces($parking->getAvailableSpaces() - 1);

            // Persister
            $this->entityManager->persist($reservation);
            $this->entityManager->persist($parkingSpace);
            $this->entityManager->persist($parking);
            $this->entityManager->flush();

            // Envoyer une notification
            $this->notificationService->notifyReservationCreated($user, $reservation);

            $this->logger->info('Réservation créée', [
                'reservationId' => $reservation->getId(),
                'userId' => $user->getId(),
                'parkingId' => $parking->getId()
            ]);

            return $reservation;
        } catch (Exception $e) {
            $this->logger->error('Erreur lors de la création de la réservation', [
                'error' => $e->getMessage()
            ]);
            throw $e;
        }
    }

    /**
     * Confirmer une réservation après paiement
     */
    public function confirmReservation(Reservation $reservation): void
    {
        try {
            $reservation->setStatus(Reservation::STATUS_CONFIRMED);
            $this->entityManager->persist($reservation);
            $this->entityManager->flush();

            $this->notificationService->notifyReservationConfirmed(
                $reservation->getUser(),
                $reservation
            );

            $this->logger->info('Réservation confirmée', [
                'reservationId' => $reservation->getId()
            ]);
        } catch (Exception $e) {
            $this->logger->error('Erreur lors de la confirmation de la réservation', [
                'error' => $e->getMessage()
            ]);
            throw $e;
        }
    }

    /**
     * Activer une réservation (check-in)
     */
    public function checkIn(Reservation $reservation): void
    {
        try {
            if ($reservation->getStatus() !== Reservation::STATUS_CONFIRMED) {
                throw new Exception('Seules les réservations confirmées peuvent être activées');
            }

            $reservation->setStatus(Reservation::STATUS_ACTIVE);
            $reservation->setCheckinTime(new \DateTimeImmutable());

            // Mettre à jour l'espace à occupé
            if ($reservation->getParkingSpace()) {
                $reservation->getParkingSpace()->setStatus(ParkingSpace::STATUS_OCCUPIED);
            }

            $this->entityManager->persist($reservation);
            $this->entityManager->flush();

            $this->logger->info('Check-in effectué', [
                'reservationId' => $reservation->getId()
            ]);
        } catch (Exception $e) {
            $this->logger->error('Erreur lors du check-in', [
                'error' => $e->getMessage()
            ]);
            throw $e;
        }
    }

    /**
     * Finaliser une réservation (check-out)
     */
    public function checkOut(Reservation $reservation): void
    {
        try {
            if ($reservation->getStatus() !== Reservation::STATUS_ACTIVE) {
                throw new Exception('Seules les réservations actives peuvent être finalisées');
            }

            $reservation->setStatus(Reservation::STATUS_COMPLETED);
            $reservation->setCheckoutTime(new \DateTimeImmutable());

            // Mettre à jour l'espace à disponible
            if ($reservation->getParkingSpace()) {
                $reservation->getParkingSpace()->setStatus(ParkingSpace::STATUS_AVAILABLE);
            }

            // Mettre à jour la disponibilité du parking
            $parking = $reservation->getParking();
            $parking->setAvailableSpaces($parking->getAvailableSpaces() + 1);

            $this->entityManager->persist($reservation);
            $this->entityManager->flush();

            $this->notificationService->notifyReservationCompleted(
                $reservation->getUser(),
                $reservation
            );

            $this->logger->info('Check-out effectué', [
                'reservationId' => $reservation->getId()
            ]);
        } catch (Exception $e) {
            $this->logger->error('Erreur lors du check-out', [
                'error' => $e->getMessage()
            ]);
            throw $e;
        }
    }

    /**
     * Annuler une réservation
     * 
     * @throws Exception
     */
    public function cancelReservation(
        Reservation $reservation,
        string $reason = '',
        bool $refund = true
    ): void {
        try {
            if (in_array($reservation->getStatus(), [Reservation::STATUS_COMPLETED, Reservation::STATUS_CANCELLED])) {
                throw new Exception('Cette réservation ne peut pas être annulée');
            }

            $oldStatus = $reservation->getStatus();
            $reservation->setStatus(Reservation::STATUS_CANCELLED);
            $reservation->setCancelledAt(new \DateTimeImmutable());
            $reservation->setCancellationReason($reason);

            // Libérer l'espace de stationnement
            if ($reservation->getParkingSpace()) {
                $reservation->getParkingSpace()->setStatus(ParkingSpace::STATUS_AVAILABLE);
            }

            // Augmenter la disponibilité du parking
            $parking = $reservation->getParking();
            $parking->setAvailableSpaces($parking->getAvailableSpaces() + 1);

            $this->entityManager->persist($reservation);
            $this->entityManager->flush();

            // Notifier l'utilisateur
            $this->notificationService->notifyReservationCancelled(
                $reservation->getUser(),
                $reservation,
                $reason
            );

            $this->logger->info('Réservation annulée', [
                'reservationId' => $reservation->getId(),
                'oldStatus' => $oldStatus,
                'reason' => $reason
            ]);
        } catch (Exception $e) {
            $this->logger->error('Erreur lors de l\'annulation de la réservation', [
                'error' => $e->getMessage()
            ]);
            throw $e;
        }
    }

    /**
     * Calculer le prix total d'une réservation
     */
    public function calculatePrice(
        Parking $parking,
        \DateTimeImmutable $startTime,
        \DateTimeImmutable $endTime
    ): float {
        try {
            $durationInSeconds = $endTime->getTimestamp() - $startTime->getTimestamp();
            $durationInHours = ceil($durationInSeconds / 3600);

            $hourlyRate = (float) $parking->getHourlyRate();

            return $hourlyRate * $durationInHours;
        } catch (Exception $e) {
            $this->logger->error('Erreur lors du calcul du prix', [
                'error' => $e->getMessage()
            ]);
            throw $e;
        }
    }

    /**
     * Obtenir les réservations actives d'un utilisateur
     */
    public function getActiveReservations(User $user): array
    {
        try {
            return $this->reservationRepository->findActiveByUser($user);
        } catch (Exception $e) {
            $this->logger->error('Erreur lors de la récupération des réservations actives', [
                'error' => $e->getMessage()
            ]);
            return [];
        }
    }

    /**
     * Obtenir toutes les réservations d'un utilisateur
     */
    public function getUserReservations(User $user): array
    {
        try {
            return $this->reservationRepository->findByUser($user);
        } catch (Exception $e) {
            $this->logger->error('Erreur lors de la récupération des réservations', [
                'error' => $e->getMessage()
            ]);
            return [];
        }
    }

    /**
     * Vérifier s'il y a des réservations en conflit
     */
    public function hasConflict(
        Parking $parking,
        \DateTimeImmutable $startTime,
        \DateTimeImmutable $endTime
    ): bool {
        try {
            $conflicts = $this->reservationRepository->findConflictingReservations(
                $startTime,
                $endTime,
                $parking
            );
            return !empty($conflicts);
        } catch (Exception $e) {
            $this->logger->error('Erreur lors de la vérification des conflits', [
                'error' => $e->getMessage()
            ]);
            return false;
        }
    }

    /**
     * Obtenir les statistiques des réservations
     */
    public function getReservationStats(?string $period = null): array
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

            $stats = $this->reservationRepository->getReservationStats($startDate, $endDate);

            return [
                'total' => $stats['total'] ?? 0,
                'totalRevenue' => $stats['totalRevenue'] ?? 0,
                'completed' => $stats['completed'] ?? 0,
                'cancelled' => $stats['cancelled'] ?? 0,
            ];
        } catch (Exception $e) {
            $this->logger->error('Erreur lors de la récupération des statistiques', [
                'error' => $e->getMessage()
            ]);
            return [];
        }
    }

    /**
     * Valider la plage horaire
     * 
     * @throws Exception
     */
    private function validateTimeRange(
        \DateTimeImmutable $startTime,
        \DateTimeImmutable $endTime
    ): void {
        if ($startTime >= $endTime) {
            throw new Exception('L\'heure de fin doit être postérieure à l\'heure de début');
        }

        if ($startTime < new \DateTimeImmutable()) {
            throw new Exception('Impossible de réserver dans le passé');
        }

        $maxDuration = 30 * 24 * 3600; // 30 jours
        if ($endTime->getTimestamp() - $startTime->getTimestamp() > $maxDuration) {
            throw new Exception('La durée de réservation ne peut pas dépasser 30 jours');
        }
    }
}