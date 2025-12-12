<?php

namespace App\Entity;

use App\Repository\ParkingRepository;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Validator\Constraints as Assert;

#[ORM\Entity(repositoryClass: ParkingRepository::class)]
#[ORM\Table(name: 'parkings')]
#[ORM\Index(columns: ['owner_id'])]
#[ORM\Index(columns: ['is_active'])]
class Parking
{
    #[ORM\Id]
    #[ORM\Column(type: 'string', length: 36)]
    #[ORM\GeneratedValue(strategy: 'CUSTOM')]
    #[ORM\CustomIdGenerator(class: 'doctrine.uuid_generator')]
    private ?string $id = null;

    #[ORM\Column(type: 'string', length: 255)]
    #[Assert\NotBlank]
    #[Assert\Length(min: 3)]
    private string $name;

    #[ORM\Column(type: 'text', nullable: true)]
    private ?string $description = null;

    #[ORM\Column(type: 'string', length: 255)]
    #[Assert\NotBlank]
    private string $address;

    #[ORM\Column(type: 'string', length: 100)]
    #[Assert\NotBlank]
    private string $city;

    #[ORM\Column(type: 'string', length: 10)]
    #[Assert\NotBlank]
    private string $postalCode;

    #[ORM\Column(type: 'decimal', precision: 10, scale: 8)]
    #[Assert\NotBlank]
    private string $latitude;

    #[ORM\Column(type: 'decimal', precision: 10, scale: 8)]
    #[Assert\NotBlank]
    private string $longitude;

    #[ORM\Column(type: 'integer')]
    #[Assert\NotBlank]
    #[Assert\Positive]
    private int $totalSpaces;

    #[ORM\Column(type: 'integer')]
    private int $availableSpaces;

    #[ORM\Column(type: 'time')]
    private \DateTime $openingTime;

    #[ORM\Column(type: 'time')]
    private \DateTime $closingTime;

    #[ORM\Column(type: 'decimal', precision: 10, scale: 2)]
    #[Assert\NotBlank]
    #[Assert\Positive]
    private string $hourlyRate;

    #[ORM\Column(type: 'decimal', precision: 10, scale: 2, nullable: true)]
    private ?string $dailyRate = null;

    #[ORM\Column(type: 'decimal', precision: 10, scale: 2, nullable: true)]
    private ?string $monthlyRate = null;

    #[ORM\Column(type: 'string', length: 50)]
    private string $status = 'active';

    #[ORM\Column(type: 'boolean')]
    private bool $isActive = true;

    #[ORM\ManyToOne(targetEntity: User::class, inversedBy: 'parkings')]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private User $owner;

    #[ORM\OneToMany(mappedBy: 'parking', targetEntity: ParkingSpace::class, cascade: ['remove'])]
    private Collection $spaces;

    #[ORM\OneToMany(mappedBy: 'parking', targetEntity: Reservation::class)]
    private Collection $reservations;

    #[ORM\Column(type: 'json', nullable: true)]
    private ?array $amenities = [];

    #[ORM\Column(type: 'boolean')]
    private bool $hasCamera = false;

    #[ORM\Column(type: 'boolean')]
    private bool $hasLighting = true;

    #[ORM\Column(type: 'boolean')]
    private bool $hasEVCharging = false;

    #[ORM\Column(type: 'string', length: 500, nullable: true)]
    private ?string $imageUrl = null;

    #[ORM\Column(type: 'datetime_immutable')]
    private \DateTimeImmutable $createdAt;

    #[ORM\Column(type: 'datetime_immutable', nullable: true)]
    private ?\DateTimeImmutable $updatedAt = null;

    public function __construct()
    {
        $this->createdAt = new \DateTimeImmutable();
        $this->spaces = new ArrayCollection();
        $this->reservations = new ArrayCollection();
    }

    public function getId(): ?string
    {
        return $this->id;
    }

    public function getName(): string
    {
        return $this->name;
    }

    public function setName(string $name): self
    {
        $this->name = $name;
        return $this;
    }

    public function getDescription(): ?string
    {
        return $this->description;
    }

    public function setDescription(?string $description): self
    {
        $this->description = $description;
        return $this;
    }

    public function getAddress(): string
    {
        return $this->address;
    }

    public function setAddress(string $address): self
    {
        $this->address = $address;
        return $this;
    }

    public function getCity(): string
    {
        return $this->city;
    }

    public function setCity(string $city): self
    {
        $this->city = $city;
        return $this;
    }

    public function getPostalCode(): string
    {
        return $this->postalCode;
    }

    public function setPostalCode(string $postalCode): self
    {
        $this->postalCode = $postalCode;
        return $this;
    }

    public function getLatitude(): string
    {
        return $this->latitude;
    }

    public function setLatitude(string $latitude): self
    {
        $this->latitude = $latitude;
        return $this;
    }

    public function getLongitude(): string
    {
        return $this->longitude;
    }

    public function setLongitude(string $longitude): self
    {
        $this->longitude = $longitude;
        return $this;
    }

    public function getTotalSpaces(): int
    {
        return $this->totalSpaces;
    }

    public function setTotalSpaces(int $totalSpaces): self
    {
        $this->totalSpaces = $totalSpaces;
        $this->availableSpaces = $totalSpaces;
        return $this;
    }

    public function getAvailableSpaces(): int
    {
        return $this->availableSpaces;
    }

    public function setAvailableSpaces(int $availableSpaces): self
    {
        $this->availableSpaces = $availableSpaces;
        return $this;
    }

    public function getOccupancyRate(): float
    {
        if ($this->totalSpaces === 0) {
            return 0;
        }
        return (($this->totalSpaces - $this->availableSpaces) / $this->totalSpaces) * 100;
    }

    public function getOpeningTime(): \DateTime
    {
        return $this->openingTime;
    }

    public function setOpeningTime(\DateTime $openingTime): self
    {
        $this->openingTime = $openingTime;
        return $this;
    }

    public function getClosingTime(): \DateTime
    {
        return $this->closingTime;
    }

    public function setClosingTime(\DateTime $closingTime): self
    {
        $this->closingTime = $closingTime;
        return $this;
    }

    public function getHourlyRate(): string
    {
        return $this->hourlyRate;
    }

    public function setHourlyRate(string $hourlyRate): self
    {
        $this->hourlyRate = $hourlyRate;
        return $this;
    }

    public function getDailyRate(): ?string
    {
        return $this->dailyRate;
    }

    public function setDailyRate(?string $dailyRate): self
    {
        $this->dailyRate = $dailyRate;
        return $this;
    }

    public function getMonthlyRate(): ?string
    {
        return $this->monthlyRate;
    }

    public function setMonthlyRate(?string $monthlyRate): self
    {
        $this->monthlyRate = $monthlyRate;
        return $this;
    }

    public function getStatus(): string
    {
        return $this->status;
    }

    public function setStatus(string $status): self
    {
        $this->status = $status;
        return $this;
    }

    public function isActive(): bool
    {
        return $this->isActive;
    }

    public function setIsActive(bool $isActive): self
    {
        $this->isActive = $isActive;
        return $this;
    }

    public function getOwner(): User
    {
        return $this->owner;
    }

    public function setOwner(User $owner): self
    {
        $this->owner = $owner;
        return $this;
    }

    public function getSpaces(): Collection
    {
        return $this->spaces;
    }

    public function getReservations(): Collection
    {
        return $this->reservations;
    }

    public function getAmenities(): ?array
    {
        return $this->amenities;
    }

    public function setAmenities(?array $amenities): self
    {
        $this->amenities = $amenities;
        return $this;
    }

    public function hasCamera(): bool
    {
        return $this->hasCamera;
    }

    public function setHasCamera(bool $hasCamera): self
    {
        $this->hasCamera = $hasCamera;
        return $this;
    }

    public function hasLighting(): bool
    {
        return $this->hasLighting;
    }

    public function setHasLighting(bool $hasLighting): self
    {
        $this->hasLighting = $hasLighting;
        return $this;
    }

    public function hasEVCharging(): bool
    {
        return $this->hasEVCharging;
    }

    public function setHasEVCharging(bool $hasEVCharging): self
    {
        $this->hasEVCharging = $hasEVCharging;
        return $this;
    }

    public function getImageUrl(): ?string
    {
        return $this->imageUrl;
    }

    public function setImageUrl(?string $imageUrl): self
    {
        $this->imageUrl = $imageUrl;
        return $this;
    }

    public function getCreatedAt(): \DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function getUpdatedAt(): ?\DateTimeImmutable
    {
        return $this->updatedAt;
    }

    public function setUpdatedAt(?\DateTimeImmutable $updatedAt): self
    {
        $this->updatedAt = $updatedAt;
        return $this;
    }

    #[ORM\PreUpdate]
    public function onPreUpdate(): void
    {
        $this->updatedAt = new \DateTimeImmutable();
    }
}