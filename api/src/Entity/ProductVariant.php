<?php

namespace App\Entity;

use App\Util\UuidGenerator;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
#[ORM\Table(name: 'product_variant')]
#[ORM\UniqueConstraint(name: 'uniq_product_variant_sku', columns: ['sku'])]
class ProductVariant
{
    #[ORM\Id]
    #[ORM\Column(type: 'guid', unique: true)]
    private string $id;

    #[ORM\ManyToOne(targetEntity: Product::class, inversedBy: 'variants')]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private Product $product;

    #[ORM\Column(length: 80)]
    private string $sku;

    /** @var array<string, scalar|null> */
    #[ORM\Column(type: 'json')]
    private array $options;

    #[ORM\Column(type: 'integer')]
    private int $priceMinor;

    #[ORM\Column(length: 3)]
    private string $currency;

    #[ORM\Column(options: ['default' => true])]
    private bool $active = true;

    #[ORM\Column(options: ['default' => false])]
    private bool $allowBackorder = false;

    #[ORM\OneToOne(targetEntity: InventoryStock::class, mappedBy: 'variant', cascade: ['persist', 'remove'], orphanRemoval: true)]
    private ?InventoryStock $inventory = null;

    /** @param array<string, scalar|null> $options */
    public function __construct(string $sku, array $options, int $priceMinor, string $currency)
    {
        $this->id = UuidGenerator::generate();
        $this->sku = $sku;
        $this->options = $options;
        $this->priceMinor = $priceMinor;
        $this->currency = strtoupper($currency);
    }

    public function getId(): string { return $this->id; }
    public function getProduct(): Product { return $this->product; }
    public function setProduct(Product $product): self { $this->product = $product; return $this; }
    public function getSku(): string { return $this->sku; }
    public function setSku(string $sku): self { $this->sku = $sku; return $this; }
    /** @return array<string, scalar|null> */
    public function getOptions(): array { return $this->options; }
    /** @param array<string, scalar|null> $options */
    public function setOptions(array $options): self { $this->options = $options; return $this; }
    public function getPriceMinor(): int { return $this->priceMinor; }
    public function setPriceMinor(int $priceMinor): self { $this->priceMinor = $priceMinor; return $this; }
    public function getCurrency(): string { return $this->currency; }
    public function setCurrency(string $currency): self { $this->currency = strtoupper($currency); return $this; }
    public function isActive(): bool { return $this->active; }
    public function setActive(bool $active): self { $this->active = $active; return $this; }
    public function isBackorderAllowed(): bool { return $this->allowBackorder; }
    public function setBackorderAllowed(bool $allowBackorder): self { $this->allowBackorder = $allowBackorder; return $this; }
    public function getInventory(): ?InventoryStock { return $this->inventory; }
    public function setInventory(InventoryStock $inventory): self { $this->inventory = $inventory; $inventory->setVariant($this); return $this; }
}
