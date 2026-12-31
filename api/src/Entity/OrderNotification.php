<?php

namespace App\Entity;

use App\Entity\Trait\HasUuid;
use Doctrine\ORM\Mapping as ORM;

/** One e-mail to send about an order. The unique key guarantees a single e-mail of each kind per order. */
#[ORM\Entity]
#[ORM\Table(name: 'order_notification')]
#[ORM\UniqueConstraint(name: 'uniq_order_notification_kind', columns: ['order_id', 'kind'])]
#[ORM\Index(name: 'idx_order_notification_due', columns: ['sent_at', 'next_attempt_at'])]
class OrderNotification
{
    use HasUuid;

    public const CUSTOMER = 'customer';
    public const STORE = 'store';
    /** To the customer. */
    public const CANCELLED = 'cancelled';
    public const REFUNDED = 'refunded';

    #[ORM\ManyToOne(targetEntity: CustomerOrder::class)]
    #[ORM\JoinColumn(name: 'order_id', nullable: false, onDelete: 'CASCADE')]
    private CustomerOrder $order;

    #[ORM\Column(length: 20)]
    private string $kind;

    #[ORM\Column(options: ['default' => 0])]
    private int $attempts = 0;

    #[ORM\Column]
    private \DateTimeImmutable $nextAttemptAt;

    #[ORM\Column(nullable: true)]
    private ?\DateTimeImmutable $sentAt = null;

    public function __construct(CustomerOrder $order, string $kind)
    {
        $this->initializeUuid();
        $this->order = $order;
        $this->kind = $kind;
        $this->nextAttemptAt = new \DateTimeImmutable();
    }

    public function getOrder(): CustomerOrder { return $this->order; }
    public function getKind(): string { return $this->kind; }
    public function getAttempts(): int { return $this->attempts; }
    public function getSentAt(): ?\DateTimeImmutable { return $this->sentAt; }
}
