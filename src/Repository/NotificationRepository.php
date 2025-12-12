<?php

namespace App\Repository;

use App\Entity\Notification;
use App\Entity\User;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

class NotificationRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Notification::class);
    }

    public function findByUser(User $user)
    {
        return $this->createQueryBuilder('n')
            ->where('n.user = :user')
            ->andWhere('n.isDeleted = :deleted')
            ->setParameter('user', $user)
            ->setParameter('deleted', false)
            ->orderBy('n.createdAt', 'DESC')
            ->getQuery()
            ->getResult();
    }

    public function findUnreadByUser(User $user)
    {
        return $this->createQueryBuilder('n')
            ->where('n.user = :user')
            ->andWhere('n.isRead = :read')
            ->andWhere('n.isDeleted = :deleted')
            ->setParameter('user', $user)
            ->setParameter('read', false)
            ->setParameter('deleted', false)
            ->orderBy('n.createdAt', 'DESC')
            ->getQuery()
            ->getResult();
    }

    public function countUnreadByUser(User $user): int
    {
        return (int) $this->createQueryBuilder('n')
            ->select('COUNT(n.id)')
            ->where('n.user = :user')
            ->andWhere('n.isRead = :read')
            ->andWhere('n.isDeleted = :deleted')
            ->setParameter('user', $user)
            ->setParameter('read', false)
            ->setParameter('deleted', false)
            ->getQuery()
            ->getSingleScalarResult();
    }

    public function findByType(User $user, string $type)
    {
        return $this->createQueryBuilder('n')
            ->where('n.user = :user')
            ->andWhere('n.type = :type')
            ->andWhere('n.isDeleted = :deleted')
            ->setParameter('user', $user)
            ->setParameter('type', $type)
            ->setParameter('deleted', false)
            ->orderBy('n.createdAt', 'DESC')
            ->getQuery()
            ->getResult();
    }

    public function findUnsent()
    {
        return $this->createQueryBuilder('n')
            ->where('n.isSent = :sent')
            ->andWhere('n.isDeleted = :deleted')
            ->setParameter('sent', false)
            ->setParameter('deleted', false)
            ->orderBy('n.createdAt', 'ASC')
            ->getQuery()
            ->getResult();
    }

    public function deleteExpiredNotifications()
    {
        return $this->createQueryBuilder('n')
            ->update()
            ->set('n.isDeleted', true)
            ->where('n.expiresAt < :now')
            ->setParameter('now', new \DateTimeImmutable())
            ->getQuery()
            ->execute();
    }
}