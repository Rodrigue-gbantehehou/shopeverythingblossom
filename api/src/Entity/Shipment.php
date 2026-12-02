<?php

namespace App\Entity;

use App\Entity\Trait\HasUuid;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
#[ORM\Table(name: 'shipment')]
#[ORM\Index(name: 'idx_shipment_tracking', columns: ['tracking_number'])]
class Shipment
{
    use HasUuid;

    #[ORM\ManyToOne(targetEntity: CustomerOrder::class)]
    #[ORM\JoinColumn(nullable: false, onDelete: 'RESTRICT')]
    private CustomerOrder $order;

    #[ORM\Column(length: 80)]
    private string $methodCode;

    #[ORM\Column(length: 120, nullable: true)]
    private ?string $carrier = null;

    #[ORM\Column(name: 'tracking_number', length: 160, nullable: true)]
    private ?string $trackingNumber = null;

    #[ORM\Column(length: 40)]
    private string $status;

    #[ORM\Column]
    private int $costMinor;

    #[ORM\Column(length: 3)]
    private string $currency;

    #[ORM\Column(nullable: true)]
    private ?\DateTimeImmutable $shippedAt = null;

    #[ORM\Column(nullable: true)]
    private ?\DateTimeImmutable $deliveredAt = null;

    public function __construct(CustomerOrder $order, string $methodCode, int $costMinor, string $currency, string $status = 'pending')
    {
        $this->initializeUuid();
        $this->order = $order;
        $this->methodCode = $methodCode;
        $this->costMinor = $costMinor;
        $this->currency = strtoupper($currency);
        $this->status = $status;
    }

    public function getOrder(): CustomerOrder { return $this->order; }
    public function getMethodCode(): string { return $this->methodCode; }
    public function getCarrier(): ?string { return $this->carrier; }
    public function setCarrier(?string $carrier): self { $this->carrier = $carrier; return $this; }
    public function getTrackingNumber(): ?string { return $this->trackingNumber; }
    public function setTrackingNumber(?string $trackingNumber): self { $this->trackingNumber = $trackingNumber; return $this; }
    public function getStatus(): string { return $this->status; }
    public function transitionTo(string $status): self
    {
        if ($status === $this->status) {
            return $this;
        }

        if ($this->status === 'pending' && $status === 'shipped') {
            $this->status = $status;
            $this->shippedAt = new \DateTimeImmutable();
            return $this;
        }

        if ($this->status === 'shipped' && $status === 'delivered') {
            $this->status = $status;
            $this->deliveredAt = new \DateTimeImmutable();
            return $this;
        }

        throw new \DomainException(sprintf('Shipment cannot transition from "%s" to "%s".', $this->status, $status));
    }
    public function getCostMinor(): int { return $this->costMinor; }
    public function getCurrency(): string { return $this->currency; }
    public function getShippedAt(): ?\DateTimeImmutable { return $this->shippedAt; }
    public function getDeliveredAt(): ?\DateTimeImmutable { return $this->deliveredAt; }
}
