<?php

namespace App\Entity;

use App\Entity\Trait\HasUuid;
use Doctrine\ORM\Mapping as ORM;

/** Money that the store gave back itself, outside the site. The unique key keeps one refund per payment. */
#[ORM\Entity]
#[ORM\Table(name: 'order_refund')]
#[ORM\UniqueConstraint(name: 'uniq_order_refund_payment', columns: ['payment_id'])]
class OrderRefund
{
    use HasUuid;

    public const METHODS = ['mobile_money', 'bank_transfer', 'cash', 'other'];

    #[ORM\ManyToOne(targetEntity: Payment::class)]
    #[ORM\JoinColumn(name: 'payment_id', nullable: false, onDelete: 'CASCADE')]
    private Payment $payment;

    #[ORM\Column]
    private int $amountMinor;

    #[ORM\Column(length: 3)]
    private string $currency;

    #[ORM\Column(type: 'date_immutable')]
    private \DateTimeImmutable $refundedOn;

    #[ORM\Column(length: 20)]
    private string $method;

    #[ORM\Column(length: 120, nullable: true)]
    private ?string $reference;

    #[ORM\Column]
    private \DateTimeImmutable $createdAt;

    public function __construct(Payment $payment, int $amountMinor, \DateTimeImmutable $refundedOn, string $method, ?string $reference)
    {
        $this->initializeUuid();
        $this->payment = $payment;
        $this->amountMinor = $amountMinor;
        $this->currency = $payment->getCurrency();
        $this->refundedOn = $refundedOn;
        $this->method = $method;
        $this->reference = $reference;
        $this->createdAt = new \DateTimeImmutable();
    }

    public function getPayment(): Payment { return $this->payment; }
    public function getOrder(): CustomerOrder { return $this->payment->getOrder(); }
    public function getAmountMinor(): int { return $this->amountMinor; }
    public function getCurrency(): string { return $this->currency; }
    public function getRefundedOn(): \DateTimeImmutable { return $this->refundedOn; }
    public function getMethod(): string { return $this->method; }
    public function getReference(): ?string { return $this->reference; }
    public function getCreatedAt(): \DateTimeImmutable { return $this->createdAt; }
}
