<?php

namespace App\Repository;

use App\Entity\Reservation;
use App\Entity\User;
use App\Entity\Parking;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

class ReservationRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Reservation::class);
    }

    public function findByUser(User $user)
    {
        return $this->createQueryBuilder('r')
            ->where('r.user = :user')
            ->setParameter('user', $user)
            ->orderBy('r.startTime', 'DESC')
            ->getQuery()
            ->getResult();
    }

    public function findActiveByUser(User $user)
    {
        return $this->createQueryBuilder('r')
            ->where('r.user = :user')
            ->andWhere('r.status IN (:statuses)')
            ->setParameter('user', $user)
            ->setParameter('statuses', ['confirmed', 'active'])
            ->orderBy('r.startTime', 'DESC')
            ->getQuery()
            ->getResult();
    }

    public function findByParking(Parking $parking)
    {
        return $this->createQueryBuilder('r')
            ->where('r.parking = :parking')
            ->setParameter('parking', $parking)
            ->orderBy('r.startTime', 'DESC')
            ->getQuery()
            ->getResult();
    }

    public function findByStatus(string $status)
    {
        return $this->createQueryBuilder('r')
            ->where('r.status = :status')
            ->setParameter('status', $status)
            ->orderBy('r.createdAt', 'DESC')
            ->getQuery()
            ->getResult();
    }

    public function findConflictingReservations(\DateTimeImmutable $startTime, \DateTimeImmutable $endTime, ?Parking $parking = null)
    {
        $qb = $this->createQueryBuilder('r')
            ->where('r.status IN (:statuses)')
            ->andWhere('r.startTime < :endTime')
            ->andWhere('r.endTime > :startTime')
            ->setParameter('statuses', ['confirmed', 'active', 'pending'])
            ->setParameter('startTime', $startTime)
            ->setParameter('endTime', $endTime);

        if ($parking) {
            $qb->andWhere('r.parking = :parking')
               ->setParameter('parking', $parking);
        }

        return $qb->getQuery()->getResult();
    }

    public function findPendingPayment()
    {
        return $this->createQueryBuilder('r')
            ->where('r.status = :status')
            ->andWhere('r.payment IS NULL')
            ->setParameter('status', Reservation::STATUS_PENDING)
            ->orderBy('r.createdAt', 'ASC')
            ->getQuery()
            ->getResult();
    }

    public function findExpiredReservations()
    {
        return $this->createQueryBuilder('r')
            ->where('r.status NOT IN (:statuses)')
            ->andWhere('r.endTime < :now')
            ->setParameter('statuses', [Reservation::STATUS_COMPLETED, Reservation::STATUS_CANCELLED])
            ->setParameter('now', new \DateTimeImmutable())
            ->getQuery()
            ->getResult();
    }

    public function getReservationStats(?\DateTime $startDate = null, ?\DateTime $endDate = null)
    {
        $qb = $this->createQueryBuilder('r')
            ->select('
                COUNT(r.id) as total,
                SUM(r.totalPrice) as totalRevenue,
                COUNT(CASE WHEN r.status = :completed THEN 1 END) as completed,
                COUNT(CASE WHEN r.status = :cancelled THEN 1 END) as cancelled
            ')
            ->setParameter('completed', Reservation::STATUS_COMPLETED)
            ->setParameter('cancelled', Reservation::STATUS_CANCELLED);

        if ($startDate) {
            $qb->andWhere('r.createdAt >= :startDate')
               ->setParameter('startDate', $startDate);
        }

        if ($endDate) {
            $qb->andWhere('r.createdAt <= :endDate')
               ->setParameter('endDate', $endDate);
        }

        return $qb->getQuery()->getOneOrNullResult();
    }

    public function findRecent(int $limit = 10)
    {
        return $this->createQueryBuilder('r')
            ->where('r.status != :cancelled')
            ->setParameter('cancelled', Reservation::STATUS_CANCELLED)
            ->orderBy('r.createdAt', 'DESC')
            ->setMaxResults($limit)
            ->getQuery()
            ->getResult();
    }

    public function hasActiveReservation(User $user): bool
    {
        return (bool) $this->createQueryBuilder('r')
            ->select('COUNT(r.id)')
            ->where('r.user = :user')
            ->andWhere('r.status = :status')
            ->andWhere('r.endTime > :now')
            ->setParameter('user', $user)
            ->setParameter('status', Reservation::STATUS_ACTIVE)
            ->setParameter('now', new \DateTimeImmutable())
            ->getQuery()
            ->getSingleScalarResult();
    }
}