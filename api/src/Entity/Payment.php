<?php

namespace App\Entity;

use App\Entity\Trait\HasUuid;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
#[ORM\Table(name: 'payment')]
#[ORM\UniqueConstraint(name: 'uniq_payment_idempotency_key', columns: ['idempotency_key'])]
#[ORM\Index(name: 'idx_payment_provider_reference', columns: ['provider', 'provider_reference'])]
class Payment
{
    use HasUuid;

    #[ORM\ManyToOne(targetEntity: CustomerOrder::class)]
    #[ORM\JoinColumn(nullable: false, onDelete: 'RESTRICT')]
    private CustomerOrder $order;

    #[ORM\Column(length: 80)]
    private string $provider;

    #[ORM\Column(length: 190, nullable: true)]
    private ?string $providerReference = null;

    #[ORM\Column(length: 40)]
    private string $status;

    #[ORM\Column]
    private int $amountMinor;

    #[ORM\Column(length: 3)]
    private string $currency;

    #[ORM\Column(length: 100, nullable: true)]
    private ?string $idempotencyKey = null;

    #[ORM\Column]
    private \DateTimeImmutable $createdAt;

    #[ORM\Column(nullable: true)]
    private ?\DateTimeImmutable $expiresAt = null;

    public function __construct(CustomerOrder $order, string $provider, int $amountMinor, string $currency, string $status = 'pending')
    {
        $this->initializeUuid();
        $this->order = $order;
        $this->provider = $provider;
        $this->amountMinor = $amountMinor;
        $this->currency = strtoupper($currency);
        $this->status = $status;
        $this->createdAt = new \DateTimeImmutable();
    }

    public function getOrder(): CustomerOrder { return $this->order; }
    public function getProvider(): string { return $this->provider; }
    public function setProviderReference(?string $reference): self { $this->providerReference = $reference; return $this; }
    public function getProviderReference(): ?string { return $this->providerReference; }
    public function getStatus(): string { return $this->status; }
    public function setStatus(string $status): self { $this->status = $status; return $this; }
    public function getAmountMinor(): int { return $this->amountMinor; }
    public function getCurrency(): string { return $this->currency; }
    public function setIdempotencyKey(?string $key): self { $this->idempotencyKey = $key; return $this; }
    public function getIdempotencyKey(): ?string { return $this->idempotencyKey; }
    public function getExpiresAt(): ?\DateTimeImmutable { return $this->expiresAt; }
    public function setExpiresAt(?\DateTimeImmutable $expiresAt): self { $this->expiresAt = $expiresAt; return $this; }
}
