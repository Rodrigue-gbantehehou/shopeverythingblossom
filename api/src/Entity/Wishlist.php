<?php

namespace App\Entity;

use App\Entity\Trait\HasUuid;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
#[ORM\Table(name: 'wishlist')]
class Wishlist
{
    use HasUuid;
    #[ORM\ManyToOne(targetEntity: User::class)]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private User $user;
    /** @var Collection<int, WishlistItem> */
    #[ORM\OneToMany(targetEntity: WishlistItem::class, mappedBy: 'wishlist', cascade: ['persist', 'remove'], orphanRemoval: true)]
    private Collection $items;
    #[ORM\Column]
    private \DateTimeImmutable $createdAt;
    public function __construct(User $user) { $this->initializeUuid(); $this->user = $user; $this->items = new ArrayCollection(); $this->createdAt = new \DateTimeImmutable(); }
    public function getUser(): User { return $this->user; }
    /** @return Collection<int, WishlistItem> */
    public function getItems(): Collection { return $this->items; }
    public function addItem(WishlistItem $item): self { if (!$this->items->contains($item)) { $this->items->add($item); $item->setWishlist($this); } return $this; }
}
