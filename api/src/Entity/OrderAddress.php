<?php

namespace App\Entity;

use App\Entity\Trait\HasUuid;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
#[ORM\Table(name: 'order_address')]
class OrderAddress
{
    use HasUuid;

    #[ORM\ManyToOne(targetEntity: CustomerOrder::class, inversedBy: 'addresses')]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private CustomerOrder $order;

    #[ORM\Column(length: 20)]
    private string $type;

    #[ORM\Column(length: 160)]
    private string $recipientName;

    #[ORM\Column(length: 40)]
    private string $phone;

    #[ORM\Column(length: 2)]
    private string $countryCode;

    #[ORM\Column(length: 120)]
    private string $city;

    #[ORM\Column(length: 120, nullable: true)]
    private ?string $region;

    #[ORM\Column(length: 190)]
    private string $addressLine1;

    #[ORM\Column(length: 190, nullable: true)]
    private ?string $addressLine2;

    #[ORM\Column(length: 30, nullable: true)]
    private ?string $postalCode;

    public function __construct(string $type, string $recipientName, string $phone, string $countryCode, string $city, string $addressLine1, ?string $region = null, ?string $addressLine2 = null, ?string $postalCode = null)
    {
        $this->initializeUuid();
        $this->type = $type;
        $this->recipientName = $recipientName;
        $this->phone = $phone;
        $this->countryCode = strtoupper($countryCode);
        $this->city = $city;
        $this->addressLine1 = $addressLine1;
        $this->region = $region;
        $this->addressLine2 = $addressLine2;
        $this->postalCode = $postalCode;
    }

    public function getOrder(): CustomerOrder { return $this->order; }
    public function setOrder(CustomerOrder $order): self { $this->order = $order; return $this; }
    public function getType(): string { return $this->type; }
    public function getRecipientName(): string { return $this->recipientName; }
    public function getPhone(): string { return $this->phone; }
    public function getCountryCode(): string { return $this->countryCode; }
    public function getCity(): string { return $this->city; }
    public function getRegion(): ?string { return $this->region; }
    public function getAddressLine1(): string { return $this->addressLine1; }
    public function getAddressLine2(): ?string { return $this->addressLine2; }
    public function getPostalCode(): ?string { return $this->postalCode; }
}
