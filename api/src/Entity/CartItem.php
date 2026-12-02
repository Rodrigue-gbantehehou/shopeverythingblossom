<?php

namespace App\Entity;

use App\Entity\Trait\HasUuid;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
#[ORM\Table(name: 'cart_item')]
#[ORM\UniqueConstraint(name: 'uniq_cart_variant', columns: ['cart_id', 'variant_id'])]
class CartItem
{
    use HasUuid;

    #[ORM\ManyToOne(targetEntity: ShoppingCart::class, inversedBy: 'items')]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private ShoppingCart $cart;

    #[ORM\ManyToOne(targetEntity: ProductVariant::class)]
    #[ORM\JoinColumn(nullable: false, onDelete: 'RESTRICT')]
    private ProductVariant $variant;

    #[ORM\Column]
    private int $quantity;

    public function __construct(ProductVariant $variant, int $quantity)
    {
        $this->initializeUuid();
        $this->variant = $variant;
        $this->quantity = $quantity;
    }

    public function getCart(): ShoppingCart { return $this->cart; }
    public function setCart(ShoppingCart $cart): self { $this->cart = $cart; return $this; }
    public function getVariant(): ProductVariant { return $this->variant; }
    public function getQuantity(): int { return $this->quantity; }
    public function setQuantity(int $quantity): self { $this->quantity = $quantity; $this->cart->touch(); return $this; }
}
