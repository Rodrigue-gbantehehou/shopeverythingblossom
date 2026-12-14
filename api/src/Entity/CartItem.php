<?php

namespace App\Entity;

use App\Entity\Trait\HasUuid;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
#[ORM\Table(name: 'cart_item')]
#[ORM\UniqueConstraint(name: 'uniq_cart_product', columns: ['cart_id', 'product_id'])]
class CartItem
{
    use HasUuid;

    #[ORM\ManyToOne(targetEntity: ShoppingCart::class, inversedBy: 'items')]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private ShoppingCart $cart;

    #[ORM\ManyToOne(targetEntity: Product::class)]
    #[ORM\JoinColumn(nullable: false, onDelete: 'RESTRICT')]
    private Product $product;

    #[ORM\Column]
    private int $quantity;

    public function __construct(Product $product, int $quantity)
    {
        $this->initializeUuid();
        $this->product = $product;
        $this->quantity = $quantity;
    }

    public function getCart(): ShoppingCart { return $this->cart; }
    public function setCart(ShoppingCart $cart): self { $this->cart = $cart; return $this; }
    public function getProduct(): Product { return $this->product; }
    public function getQuantity(): int { return $this->quantity; }
    public function setQuantity(int $quantity): self { $this->quantity = $quantity; $this->cart->touch(); return $this; }
}
