<?php

namespace App\Repository;

use App\Entity\Parking;
use App\Entity\User;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

class ParkingRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Parking::class);
    }

    public function findActive()
    {
        return $this->createQueryBuilder('p')
            ->where('p.isActive = :active')
            ->setParameter('active', true)
            ->orderBy('p.createdAt', 'DESC')
            ->getQuery()
            ->getResult();
    }

    public function findByOwner(User $owner)
    {
        return $this->createQueryBuilder('p')
            ->where('p.owner = :owner')
            ->setParameter('owner', $owner)
            ->orderBy('p.createdAt', 'DESC')
            ->getQuery()
            ->getResult();
    }

    public function findNearby(float $latitude, float $longitude, float $radius = 5)
    {
        return $this->createQueryBuilder('p')
            ->where('p.isActive = :active')
            ->andWhere('p.availableSpaces > 0')
            ->setParameter('active', true)
            ->getQuery()
            ->getResult();
    }

    public function searchParkings(array $filters = [], int $page = 1, int $limit = 20)
    {
        $offset = ($page - 1) * $limit;
        
        $qb = $this->createQueryBuilder('p')
            ->where('p.isActive = :active')
            ->setParameter('active', true);

        if (isset($filters['city'])) {
            $qb->andWhere('p.city = :city')
               ->setParameter('city', $filters['city']);
        }

        if (isset($filters['minPrice'])) {
            $qb->andWhere('p.hourlyRate >= :minPrice')
               ->setParameter('minPrice', $filters['minPrice']);
        }

        if (isset($filters['maxPrice'])) {
            $qb->andWhere('p.hourlyRate <= :maxPrice')
               ->setParameter('maxPrice', $filters['maxPrice']);
        }

        if (isset($filters['hasCamera'])) {
            $qb->andWhere('p.hasCamera = :hasCamera')
               ->setParameter('hasCamera', $filters['hasCamera']);
        }

        if (isset($filters['hasEVCharging'])) {
            $qb->andWhere('p.hasEVCharging = :hasEVCharging')
               ->setParameter('hasEVCharging', $filters['hasEVCharging']);
        }

        if (isset($filters['availableOnly']) && $filters['availableOnly']) {
            $qb->andWhere('p.availableSpaces > 0');
        }

        return $qb
            ->orderBy('p.createdAt', 'DESC')
            ->setFirstResult($offset)
            ->setMaxResults($limit)
            ->getQuery()
            ->getResult();
    }

    public function countSearchResults(array $filters = []): int
    {
        $qb = $this->createQueryBuilder('p')
            ->select('COUNT(p.id)')
            ->where('p.isActive = :active')
            ->setParameter('active', true);

        if (isset($filters['city'])) {
            $qb->andWhere('p.city = :city')
               ->setParameter('city', $filters['city']);
        }

        if (isset($filters['minPrice'])) {
            $qb->andWhere('p.hourlyRate >= :minPrice')
               ->setParameter('minPrice', $filters['minPrice']);
        }

        if (isset($filters['maxPrice'])) {
            $qb->andWhere('p.hourlyRate <= :maxPrice')
               ->setParameter('maxPrice', $filters['maxPrice']);
        }

        return (int) $qb->getQuery()->getSingleScalarResult();
    }

    public function findMostOccupied(): ?Parking
    {
        return $this->createQueryBuilder('p')
            ->where('p.isActive = :active')
            ->setParameter('active', true)
            ->orderBy('((p.totalSpaces - p.availableSpaces) * 1.0 / NULLIF(p.totalSpaces, 0))', 'DESC')
            ->setMaxResults(1)
            ->getQuery()
            ->getOneOrNullResult();
    }

    public function countByCity(string $city): int
    {
        return $this->createQueryBuilder('p')
            ->select('COUNT(p.id)')
            ->where('p.city = :city')
            ->andWhere('p.isActive = :active')
            ->setParameter('city', $city)
            ->setParameter('active', true)
            ->getQuery()
            ->getSingleScalarResult();
    }

    public function findDistinctCities()
    {
        return $this->createQueryBuilder('p')
            ->select('DISTINCT p.city')
            ->where('p.isActive = :active')
            ->setParameter('active', true)
            ->orderBy('p.city', 'ASC')
            ->getQuery()
            ->getResult();
    }
}