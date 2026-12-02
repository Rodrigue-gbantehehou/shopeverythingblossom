<?php

namespace App\Entity;

use App\Util\UuidGenerator;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
#[ORM\Table(name: 'address')]
class Address
{
    #[ORM\Id]
    #[ORM\Column(type: 'guid', unique: true)]
    private string $id;

    #[ORM\ManyToOne(targetEntity: User::class)]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private User $user;

    #[ORM\Column(length: 80)]
    private string $label;

    #[ORM\Column(length: 160)]
    private string $recipientName;

    #[ORM\Column(length: 40)]
    private string $phone;

    #[ORM\Column(length: 2)]
    private string $countryCode;

    #[ORM\Column(length: 120)]
    private string $city;

    #[ORM\Column(length: 120, nullable: true)]
    private ?string $region = null;

    #[ORM\Column(length: 190)]
    private string $addressLine1;

    #[ORM\Column(length: 190, nullable: true)]
    private ?string $addressLine2 = null;

    #[ORM\Column(length: 30, nullable: true)]
    private ?string $postalCode = null;

    #[ORM\Column(options: ['default' => false])]
    private bool $defaultShipping = false;

    #[ORM\Column(options: ['default' => false])]
    private bool $defaultBilling = false;

    #[ORM\Column]
    private \DateTimeImmutable $createdAt;

    public function __construct(User $user, string $label, string $recipientName, string $phone, string $countryCode, string $city, string $addressLine1)
    {
        $this->id = UuidGenerator::generate();
        $this->user = $user;
        $this->label = $label;
        $this->recipientName = $recipientName;
        $this->phone = $phone;
        $this->countryCode = strtoupper($countryCode);
        $this->city = $city;
        $this->addressLine1 = $addressLine1;
        $this->createdAt = new \DateTimeImmutable();
    }

    public function getId(): string { return $this->id; }
    public function getUser(): User { return $this->user; }
    public function getLabel(): string { return $this->label; }
    public function setLabel(string $label): self { $this->label = $label; return $this; }
    public function getRecipientName(): string { return $this->recipientName; }
    public function getPhone(): string { return $this->phone; }
    public function getCountryCode(): string { return $this->countryCode; }
    public function getCity(): string { return $this->city; }
    public function getRegion(): ?string { return $this->region; }
    public function getAddressLine1(): string { return $this->addressLine1; }
    public function getAddressLine2(): ?string { return $this->addressLine2; }
    public function getPostalCode(): ?string { return $this->postalCode; }
    public function updateDetails(
        string $label,
        string $recipientName,
        string $phone,
        string $countryCode,
        string $city,
        string $addressLine1,
        ?string $region,
        ?string $addressLine2,
        ?string $postalCode,
    ): self {
        $this->label = trim($label);
        $this->recipientName = trim($recipientName);
        $this->phone = trim($phone);
        $this->countryCode = strtoupper(trim($countryCode));
        $this->city = trim($city);
        $this->addressLine1 = trim($addressLine1);
        $this->region = $region === null || trim($region) === '' ? null : trim($region);
        $this->addressLine2 = $addressLine2 === null || trim($addressLine2) === '' ? null : trim($addressLine2);
        $this->postalCode = $postalCode === null || trim($postalCode) === '' ? null : trim($postalCode);
        return $this;
    }
    public function setRegion(?string $region): self { $this->region = $region; return $this; }
    public function setAddressLine2(?string $line): self { $this->addressLine2 = $line; return $this; }
    public function setPostalCode(?string $postalCode): self { $this->postalCode = $postalCode; return $this; }
    public function isDefaultShipping(): bool { return $this->defaultShipping; }
    public function setDefaultShipping(bool $default): self { $this->defaultShipping = $default; return $this; }
    public function isDefaultBilling(): bool { return $this->defaultBilling; }
    public function setDefaultBilling(bool $default): self { $this->defaultBilling = $default; return $this; }
}
