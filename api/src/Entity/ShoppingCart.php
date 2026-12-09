<?php

namespace App\Entity;

use App\Entity\Trait\HasUuid;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
#[ORM\Table(name: 'shopping_cart')]
#[ORM\Index(name: 'idx_cart_expiration', columns: ['expires_at'])]
class ShoppingCart
{
    use HasUuid;

    #[ORM\ManyToOne(targetEntity: User::class)]
    #[ORM\JoinColumn(nullable: true, onDelete: 'SET NULL')]
    private ?User $user = null;

    #[ORM\ManyToOne(targetEntity: SalesMarket::class)]
    #[ORM\JoinColumn(nullable: true, onDelete: 'SET NULL')]
    private ?SalesMarket $market = null;

    #[ORM\ManyToOne(targetEntity: Coupon::class)]
    #[ORM\JoinColumn(nullable: true, onDelete: 'SET NULL')]
    private ?Coupon $coupon = null;

    #[ORM\Column(length: 64, nullable: true, unique: true)]
    private ?string $guestTokenHash = null;

    #[ORM\Column(type: 'guid', nullable: true)]
    private ?string $activeCheckoutOrderId = null;

    #[ORM\Column]
    private \DateTimeImmutable $expiresAt;

    #[ORM\Column]
    private \DateTimeImmutable $createdAt;

    #[ORM\Column]
    private \DateTimeImmutable $updatedAt;

    /** @var Collection<int, CartItem> */
    #[ORM\OneToMany(targetEntity: CartItem::class, mappedBy: 'cart', cascade: ['persist', 'remove'], orphanRemoval: true)]
    private Collection $items;

    public function __construct(\DateTimeImmutable $expiresAt, ?User $user = null, ?string $guestTokenHash = null)
    {
        $this->initializeUuid();
        $this->expiresAt = $expiresAt;
        $this->user = $user;
        $this->guestTokenHash = $guestTokenHash;
        $this->createdAt = $this->updatedAt = new \DateTimeImmutable();
        $this->items = new ArrayCollection();
    }

    public function getUser(): ?User { return $this->user; }
    public function setUser(?User $user): self { $this->user = $user; $this->touch(); return $this; }
    public function getMarket(): ?SalesMarket { return $this->market; }
    public function setMarket(?SalesMarket $market): self { $this->market = $market; $this->touch(); return $this; }
    public function getCoupon(): ?Coupon { return $this->coupon; }
    public function setCoupon(?Coupon $coupon): self { $this->coupon = $coupon; $this->touch(); return $this; }
    public function getGuestTokenHash(): ?string { return $this->guestTokenHash; }
    public function getActiveCheckoutOrderId(): ?string { return $this->activeCheckoutOrderId; }
    public function setActiveCheckoutOrderId(?string $orderId): self { $this->activeCheckoutOrderId = $orderId; $this->touch(); return $this; }
    public function setGuestTokenHash(?string $hash): self { $this->guestTokenHash = $hash; $this->touch(); return $this; }
    public function getExpiresAt(): \DateTimeImmutable { return $this->expiresAt; }
    public function getUpdatedAt(): \DateTimeImmutable { return $this->updatedAt; }
    public function setExpiresAt(\DateTimeImmutable $expiresAt): self { $this->expiresAt = $expiresAt; $this->touch(); return $this; }
    /** @return Collection<int, CartItem> */
    public function getItems(): Collection { return $this->items; }
    public function addItem(CartItem $item): self { if (!$this->items->contains($item)) { $this->items->add($item); $item->setCart($this); } return $this; }
    public function removeItem(CartItem $item): self { if ($this->items->removeElement($item)) { $this->touch(); } return $this; }
    public function clearItems(): self { $this->items->clear(); $this->coupon = null; $this->touch(); return $this; }
    public function touch(): void { $this->updatedAt = new \DateTimeImmutable(); }
}
