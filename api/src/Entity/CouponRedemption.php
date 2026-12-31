<?php

namespace App\Entity;

use App\Entity\Trait\HasUuid;
use Doctrine\ORM\Mapping as ORM;

/** The use of a coupon by an order, written by CouponUsageService. */
#[ORM\Entity]
#[ORM\Table(name: 'coupon_redemption')]
#[ORM\UniqueConstraint(name: 'uniq_coupon_order_redemption', columns: ['coupon_id', 'order_id'])]
class CouponRedemption
{
    use HasUuid;
    #[ORM\ManyToOne(targetEntity: Coupon::class)]
    #[ORM\JoinColumn(nullable: false, onDelete: 'RESTRICT')]
    private Coupon $coupon;
    #[ORM\ManyToOne(targetEntity: CustomerOrder::class)]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private CustomerOrder $order;
    #[ORM\ManyToOne(targetEntity: User::class)]
    #[ORM\JoinColumn(nullable: true, onDelete: 'SET NULL')]
    private ?User $user;
    #[ORM\Column]
    private int $discountMinor;
    #[ORM\Column(length: 3)]
    private string $currency;
    #[ORM\Column]
    private \DateTimeImmutable $redeemedAt;
    /** Set when the order closed unpaid: the use no longer counts. */
    #[ORM\Column(nullable: true)]
    private ?\DateTimeImmutable $releasedAt = null;
    public function __construct(Coupon $coupon, CustomerOrder $order, int $discountMinor, string $currency, ?User $user = null) { $this->initializeUuid(); $this->coupon = $coupon; $this->order = $order; $this->discountMinor = $discountMinor; $this->currency = strtoupper($currency); $this->user = $user; $this->redeemedAt = new \DateTimeImmutable(); }
}
