<?php

namespace App\Entity;

use App\Entity\Trait\HasUuid;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
#[ORM\Table(name: 'payment')]
#[ORM\UniqueConstraint(name: 'uniq_payment_idempotency_key', columns: ['idempotency_key'])]
#[ORM\Index(name: 'idx_payment_checkout_cart', columns: ['checkout_cart_id'])]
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

    #[ORM\Column(length: 20, nullable: true)]
    private ?string $payerPhone = null;

    #[ORM\Column(length: 20, nullable: true)]
    private ?string $channel = null;

    #[ORM\Column(length: 500, nullable: true)]
    private ?string $redirectUrl = null;

    #[ORM\Column(length: 40, nullable: true)]
    private ?string $failureCode = null;

    #[ORM\Column(nullable: true)]
    private ?\DateTimeImmutable $lastCheckedAt = null;

    /** Hundredths of a naira for 1,000 F CFA, frozen when the attempt is created. Null when nothing was converted. */
    #[ORM\Column(nullable: true)]
    private ?int $exchangeRate = null;

    #[ORM\Column(nullable: true)]
    private ?\DateTimeImmutable $exchangeRateDate = null;

    /** Total of the order, in its own currency, when the attempt was created. Null for the attempts made before 2027-01-02. */
    #[ORM\Column(nullable: true)]
    private ?int $orderTotalMinor = null;

    /** Nigeria only: chosen bank, or temporary account to credit. @var array<string, int|string>|null */
    #[ORM\Column(type: 'json', nullable: true)]
    private ?array $bankDetails = null;

    /** Not a relation: the cart may be deleted while the payment is kept. */
    #[ORM\Column(type: 'guid', nullable: true)]
    private ?string $checkoutCartId = null;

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
    public function getCreatedAt(): \DateTimeImmutable { return $this->createdAt; }
    public function setPayer(?string $phone, string $channel): self { $this->payerPhone = $phone; $this->channel = $channel; return $this; }
    public function getPayerPhone(): ?string { return $this->payerPhone; }
    public function getChannel(): ?string { return $this->channel; }
    public function setExchangeRate(?int $rate, ?\DateTimeImmutable $date): self { $this->exchangeRate = $rate; $this->exchangeRateDate = $date; return $this; }
    public function setOrderTotalMinor(int $amount): self { $this->orderTotalMinor = $amount; return $this; }
    public function getOrderTotalMinor(): ?int { return $this->orderTotalMinor; }
    public function getExchangeRate(): ?int { return $this->exchangeRate; }
    public function getExchangeRateDate(): ?\DateTimeImmutable { return $this->exchangeRateDate; }
    /** @param array<string, int|string>|null $details */
    public function setBankDetails(?array $details): self { $this->bankDetails = $details; return $this; }
    /** @return array<string, int|string> */
    public function getBankDetails(): array { return $this->bankDetails ?? []; }
    /** What the customer pays: FeexPay may add its fees to the requested amount. */
    public function getChargedMinor(): int { return (int) ($this->bankDetails['chargedMinor'] ?? $this->amountMinor); }
    public function setCheckoutCartId(?string $cartId): self { $this->checkoutCartId = $cartId; return $this; }
    public function getCheckoutCartId(): ?string { return $this->checkoutCartId; }
    public function getRedirectUrl(): ?string { return $this->redirectUrl; }
    public function getFailureCode(): ?string { return $this->failureCode; }
    public function setFailureCode(?string $code): self { $this->failureCode = $code; return $this; }
    public function getExpiresAt(): ?\DateTimeImmutable { return $this->expiresAt; }
    public function setExpiresAt(?\DateTimeImmutable $expiresAt): self { $this->expiresAt = $expiresAt; return $this; }
}
