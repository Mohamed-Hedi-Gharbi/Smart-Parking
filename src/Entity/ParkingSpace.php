<?php

namespace App\Entity;

use App\Repository\ParkingSpaceRepository;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Validator\Constraints as Assert;

#[ORM\Entity(repositoryClass: ParkingSpaceRepository::class)]
#[ORM\Table(name: 'parking_spaces')]
#[ORM\Index(columns: ['parking_id'])]
#[ORM\Index(columns: ['space_number'])]
#[ORM\Index(columns: ['status'])]
class ParkingSpace
{
    public const STATUS_AVAILABLE = 'available';
    public const STATUS_OCCUPIED = 'occupied';
    public const STATUS_RESERVED = 'reserved';
    public const STATUS_MAINTENANCE = 'maintenance';

    #[ORM\Id]
    #[ORM\Column(type: 'string', length: 36)]
    #[ORM\GeneratedValue(strategy: 'CUSTOM')]
    #[ORM\CustomIdGenerator(class: 'doctrine.uuid_generator')]
    private ?string $id = null;

    #[ORM\Column(type: 'string', length: 50)]
    #[Assert\NotBlank]
    private string $spaceNumber;

    #[ORM\Column(type: 'string', length: 50)]
    #[Assert\NotBlank]
    private string $floor;

    #[ORM\Column(type: 'string', length: 50, nullable: true)]
    private ?string $section = null;

    #[ORM\Column(type: 'string', length: 50)]
    private string $status = self::STATUS_AVAILABLE;

    #[ORM\ManyToOne(targetEntity: Parking::class, inversedBy: 'spaces')]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private Parking $parking;

    #[ORM\OneToMany(mappedBy: 'parkingSpace', targetEntity: Reservation::class)]
    private Collection $reservations;

    #[ORM\Column(type: 'string', length: 50, nullable: true)]
    private ?string $type = null;

    #[ORM\Column(type: 'boolean')]
    private bool $isHandicapAccessible = false;

    #[ORM\Column(type: 'boolean')]
    private bool $isEVCharging = false;

    #[ORM\Column(type: 'decimal', precision: 10, scale: 8, nullable: true)]
    private ?string $latitude = null;

    #[ORM\Column(type: 'decimal', precision: 10, scale: 8, nullable: true)]
    private ?string $longitude = null;

    #[ORM\Column(type: 'datetime_immutable', nullable: true)]
    private ?\DateTimeImmutable $lastUpdatedAt = null;

    #[ORM\Column(type: 'datetime_immutable')]
    private \DateTimeImmutable $createdAt;

    public function __construct()
    {
        $this->createdAt = new \DateTimeImmutable();
        $this->lastUpdatedAt = new \DateTimeImmutable();
        $this->reservations = new ArrayCollection();
    }

    public function getId(): ?string
    {
        return $this->id;
    }

    public function getSpaceNumber(): string
    {
        return $this->spaceNumber;
    }

    public function setSpaceNumber(string $spaceNumber): self
    {
        $this->spaceNumber = $spaceNumber;
        return $this;
    }

    public function getFloor(): string
    {
        return $this->floor;
    }

    public function setFloor(string $floor): self
    {
        $this->floor = $floor;
        return $this;
    }

    public function getSection(): ?string
    {
        return $this->section;
    }

    public function setSection(?string $section): self
    {
        $this->section = $section;
        return $this;
    }

    public function getStatus(): string
    {
        return $this->status;
    }

    public function setStatus(string $status): self
    {
        if (!in_array($status, [self::STATUS_AVAILABLE, self::STATUS_OCCUPIED, self::STATUS_RESERVED, self::STATUS_MAINTENANCE])) {
            throw new \InvalidArgumentException("Invalid status: $status");
        }
        $this->status = $status;
        return $this;
    }

    public function isAvailable(): bool
    {
        return $this->status === self::STATUS_AVAILABLE;
    }

    public function isOccupied(): bool
    {
        return $this->status === self::STATUS_OCCUPIED;
    }

    public function isReserved(): bool
    {
        return $this->status === self::STATUS_RESERVED;
    }

    public function getParking(): Parking
    {
        return $this->parking;
    }

    public function setParking(Parking $parking): self
    {
        $this->parking = $parking;
        return $this;
    }

    public function getReservations(): Collection
    {
        return $this->reservations;
    }

    public function getType(): ?string
    {
        return $this->type;
    }

    public function setType(?string $type): self
    {
        $this->type = $type;
        return $this;
    }

    public function isHandicapAccessible(): bool
    {
        return $this->isHandicapAccessible;
    }

    public function setIsHandicapAccessible(bool $isHandicapAccessible): self
    {
        $this->isHandicapAccessible = $isHandicapAccessible;
        return $this;
    }

    public function isEVCharging(): bool
    {
        return $this->isEVCharging;
    }

    public function setIsEVCharging(bool $isEVCharging): self
    {
        $this->isEVCharging = $isEVCharging;
        return $this;
    }

    public function getLatitude(): ?string
    {
        return $this->latitude;
    }

    public function setLatitude(?string $latitude): self
    {
        $this->latitude = $latitude;
        return $this;
    }

    public function getLongitude(): ?string
    {
        return $this->longitude;
    }

    public function setLongitude(?string $longitude): self
    {
        $this->longitude = $longitude;
        return $this;
    }

    public function getLastUpdatedAt(): ?\DateTimeImmutable
    {
        return $this->lastUpdatedAt;
    }

    public function setLastUpdatedAt(?\DateTimeImmutable $lastUpdatedAt): self
    {
        $this->lastUpdatedAt = $lastUpdatedAt;
        return $this;
    }

    public function getCreatedAt(): \DateTimeImmutable
    {
        return $this->createdAt;
    }

    #[ORM\PreUpdate]
    public function onPreUpdate(): void
    {
        $this->lastUpdatedAt = new \DateTimeImmutable();
    }
}