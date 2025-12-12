<?php

namespace App\Repository;

use App\Entity\ParkingSpace;
use App\Entity\Parking;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

class ParkingSpaceRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, ParkingSpace::class);
    }

    public function findByParking(Parking $parking)
    {
        return $this->createQueryBuilder('ps')
            ->where('ps.parking = :parking')
            ->setParameter('parking', $parking)
            ->orderBy('ps.spaceNumber', 'ASC')
            ->getQuery()
            ->getResult();
    }

    public function findAvailableByParking(Parking $parking)
    {
        return $this->createQueryBuilder('ps')
            ->where('ps.parking = :parking')
            ->andWhere('ps.status = :status')
            ->setParameter('parking', $parking)
            ->setParameter('status', ParkingSpace::STATUS_AVAILABLE)
            ->getQuery()
            ->getResult();
    }

    public function countAvailableByParking(Parking $parking): int
    {
        return (int) $this->createQueryBuilder('ps')
            ->select('COUNT(ps.id)')
            ->where('ps.parking = :parking')
            ->andWhere('ps.status = :status')
            ->setParameter('parking', $parking)
            ->setParameter('status', ParkingSpace::STATUS_AVAILABLE)
            ->getQuery()
            ->getSingleScalarResult();
    }

    public function findHandicapAccessible(Parking $parking)
    {
        return $this->createQueryBuilder('ps')
            ->where('ps.parking = :parking')
            ->andWhere('ps.isHandicapAccessible = :accessible')
            ->andWhere('ps.status = :status')
            ->setParameter('parking', $parking)
            ->setParameter('accessible', true)
            ->setParameter('status', ParkingSpace::STATUS_AVAILABLE)
            ->getQuery()
            ->getResult();
    }

    public function findEVChargingSpaces(Parking $parking)
    {
        return $this->createQueryBuilder('ps')
            ->where('ps.parking = :parking')
            ->andWhere('ps.isEVCharging = :charging')
            ->andWhere('ps.status = :status')
            ->setParameter('parking', $parking)
            ->setParameter('charging', true)
            ->setParameter('status', ParkingSpace::STATUS_AVAILABLE)
            ->getQuery()
            ->getResult();
    }
}