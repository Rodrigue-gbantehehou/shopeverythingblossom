<?php

namespace App\Entity;

use App\Entity\Trait\HasUuid;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
#[ORM\Table(name: 'customer_order')]
#[ORM\UniqueConstraint(name: 'uniq_order_number', columns: ['order_number'])]
#[ORM\Index(name: 'idx_order_created_status', columns: ['created_at', 'status'])]
class CustomerOrder
{
    use HasUuid;

    #[ORM\Column(name: 'order_number', length: 40)]
    private string $orderNumber;

    #[ORM\ManyToOne(targetEntity: User::class)]
    #[ORM\JoinColumn(nullable: true, onDelete: 'SET NULL')]
    private ?User $customer = null;

    #[ORM\Column(length: 190)]
    private string $email;

    #[ORM\Column(length: 2, options: ['default' => 'en'])]
    private string $locale = 'en';

    #[ORM\Column(length: 40)]
    private string $status = 'pending';

    #[ORM\Column(length: 3)]
    private string $currency;

    #[ORM\Column]
    private int $subtotalMinor;

    #[ORM\Column(options: ['default' => 0])]
    private int $discountMinor = 0;

    #[ORM\Column(options: ['default' => 0])]
    private int $shippingMinor = 0;

    #[ORM\Column]
    private int $totalMinor;

    #[ORM\Column]
    private \DateTimeImmutable $createdAt;

    #[ORM\Column]
    private \DateTimeImmutable $updatedAt;

    /** @var Collection<int, OrderItem> */
    #[ORM\OneToMany(targetEntity: OrderItem::class, mappedBy: 'order', cascade: ['persist'], orphanRemoval: true)]
    private Collection $items;

    /** @var Collection<int, OrderAddress> */
    #[ORM\OneToMany(targetEntity: OrderAddress::class, mappedBy: 'order', cascade: ['persist'], orphanRemoval: true)]
    private Collection $addresses;

    /** @var Collection<int, OrderStatusHistory> */
    #[ORM\OneToMany(targetEntity: OrderStatusHistory::class, mappedBy: 'order', cascade: ['persist'], orphanRemoval: true)]
    private Collection $statusHistory;

    public function __construct(string $orderNumber, string $email, string $currency, int $subtotalMinor, int $totalMinor, ?User $customer = null, string $locale = 'en')
    {
        $this->initializeUuid();
        $this->orderNumber = $orderNumber;
        $this->email = mb_strtolower(trim($email));
        $this->setLocale($locale);
        $this->currency = strtoupper($currency);
        $this->subtotalMinor = $subtotalMinor;
        $this->totalMinor = $totalMinor;
        $this->customer = $customer;
        $this->createdAt = $this->updatedAt = new \DateTimeImmutable();
        $this->items = new ArrayCollection();
        $this->addresses = new ArrayCollection();
        $this->statusHistory = new ArrayCollection();
    }

    public function getOrderNumber(): string { return $this->orderNumber; }
    public function getCustomer(): ?User { return $this->customer; }
    public function getEmail(): string { return $this->email; }
    public function getLocale(): string { return $this->locale; }
    public function setLocale(string $locale): self { $this->locale = in_array($locale, ['en', 'fr'], true) ? $locale : 'en'; return $this; }
    public function getStatus(): string { return $this->status; }
    public function setStatus(string $status): self { $this->status = $status; $this->updatedAt = new \DateTimeImmutable(); return $this; }
    public function getCurrency(): string { return $this->currency; }
    public function getSubtotalMinor(): int { return $this->subtotalMinor; }
    public function setSubtotalMinor(int $amount): self { $this->subtotalMinor = $amount; return $this; }
    public function getDiscountMinor(): int { return $this->discountMinor; }
    public function setDiscountMinor(int $amount): self { $this->discountMinor = $amount; return $this; }
    public function getShippingMinor(): int { return $this->shippingMinor; }
    public function setShippingMinor(int $amount): self { $this->shippingMinor = $amount; return $this; }
    public function getTotalMinor(): int { return $this->totalMinor; }
    public function setTotalMinor(int $amount): self { $this->totalMinor = $amount; $this->updatedAt = new \DateTimeImmutable(); return $this; }
    public function getCreatedAt(): \DateTimeImmutable { return $this->createdAt; }
    /** @return Collection<int, OrderItem> */
    public function getItems(): Collection { return $this->items; }
    public function addItem(OrderItem $item): self { if (!$this->items->contains($item)) { $this->items->add($item); $item->setOrder($this); } return $this; }
    /** @return Collection<int, OrderAddress> */
    public function getAddresses(): Collection { return $this->addresses; }
    /** Recipient of the shipping address, used to show who ordered in the admin. */
    public function getShippingAddress(): ?OrderAddress
    {
        foreach ($this->addresses as $address) {
            if ($address->getType() === 'shipping') {
                return $address;
            }
        }

        return null;
    }
    public function addAddress(OrderAddress $address): self { if (!$this->addresses->contains($address)) { $this->addresses->add($address); $address->setOrder($this); } return $this; }
    /** @return Collection<int, OrderStatusHistory> */
    public function getStatusHistory(): Collection { return $this->statusHistory; }
    public function addStatusHistory(OrderStatusHistory $entry): self { if (!$this->statusHistory->contains($entry)) { $this->statusHistory->add($entry); $entry->setOrder($this); } return $this; }
}
