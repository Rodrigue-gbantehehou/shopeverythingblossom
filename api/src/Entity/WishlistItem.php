<?php

namespace App\Entity;

use App\Entity\Trait\HasUuid;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
#[ORM\Table(name: 'wishlist_item')]
#[ORM\UniqueConstraint(name: 'uniq_wishlist_product', columns: ['wishlist_id', 'product_id'])]
class WishlistItem
{
    use HasUuid;
    #[ORM\ManyToOne(targetEntity: Wishlist::class, inversedBy: 'items')]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private Wishlist $wishlist;
    #[ORM\ManyToOne(targetEntity: Product::class)]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private Product $product;
    #[ORM\Column]
    private \DateTimeImmutable $createdAt;
    public function __construct(Product $product) { $this->initializeUuid(); $this->product = $product; $this->createdAt = new \DateTimeImmutable(); }
    public function setWishlist(Wishlist $wishlist): self { $this->wishlist = $wishlist; return $this; }
    public function getProduct(): Product { return $this->product; }
}
