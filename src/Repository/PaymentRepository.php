<?php

namespace App\Repository;

use App\Entity\Payment;
use App\Entity\User;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

class PaymentRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Payment::class);
    }

    public function findByUser(User $user)
    {
        return $this->createQueryBuilder('p')
            ->where('p.user = :user')
            ->setParameter('user', $user)
            ->orderBy('p.createdAt', 'DESC')
            ->getQuery()
            ->getResult();
    }

    public function findByStatus(string $status)
    {
        return $this->createQueryBuilder('p')
            ->where('p.status = :status')
            ->setParameter('status', $status)
            ->orderBy('p.createdAt', 'DESC')
            ->getQuery()
            ->getResult();
    }

    public function findByStripePaymentIntentId(string $intentId): ?Payment
    {
        return $this->findOneBy(['stripePaymentIntentId' => $intentId]);
    }

    public function getPaymentStats(\DateTime $startDate, \DateTime $endDate)
    {
        return $this->createQueryBuilder('p')
            ->select('
                COUNT(p.id) as totalPayments,
                SUM(p.amount) as totalAmount,
                COUNT(CASE WHEN p.status = :completed THEN 1 END) as successfulPayments,
                COUNT(CASE WHEN p.status = :failed THEN 1 END) as failedPayments
            ')
            ->where('p.createdAt >= :startDate')
            ->andWhere('p.createdAt <= :endDate')
            ->setParameter('startDate', $startDate)
            ->setParameter('endDate', $endDate)
            ->setParameter('completed', Payment::STATUS_COMPLETED)
            ->setParameter('failed', Payment::STATUS_FAILED)
            ->getQuery()
            ->getOneOrNullResult();
    }
}