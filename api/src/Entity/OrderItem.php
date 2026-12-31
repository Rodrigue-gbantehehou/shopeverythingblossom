<?php

namespace App\Entity;

use App\Entity\Trait\HasUuid;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
#[ORM\Table(name: 'order_item')]
class OrderItem
{
    use HasUuid;

    #[ORM\ManyToOne(targetEntity: CustomerOrder::class, inversedBy: 'items')]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private CustomerOrder $order;

    #[ORM\Column(type: 'guid', nullable: true)]
    private ?string $productId;

    #[ORM\Column(type: 'guid', nullable: true)]
    private ?string $variantId;

    #[ORM\Column(length: 180)]
    private string $productName;

    #[ORM\Column(length: 180, nullable: true)]
    private ?string $variantLabel;

    #[ORM\Column(length: 80, nullable: true)]
    private ?string $sku;

    #[ORM\Column(type: 'json')]
    private array $variantOptions;

    #[ORM\Column]
    private int $unitPriceMinor;

    #[ORM\Column]
    private int $quantity;

    #[ORM\Column]
    private int $lineTotalMinor;

    #[ORM\Column(length: 3)]
    private string $currency;

    #[ORM\Column(options: ['default' => 0])]
    private int $reservedQuantity = 0;

    /** Taken from the stock for good once the order was paid. Goes back to 0 when a cancellation returns it. */
    #[ORM\Column(options: ['default' => 0])]
    private int $stockTaken = 0;

    /** @param array<string, scalar|null> $variantOptions */
    public function __construct(string $productName, ?string $sku, int $unitPriceMinor, int $quantity, string $currency, ?string $productId = null, ?string $variantId = null, array $variantOptions = [], ?string $variantLabel = null)
    {
        $this->initializeUuid();
        $this->productName = $productName;
        $this->sku = $sku;
        $this->unitPriceMinor = $unitPriceMinor;
        $this->quantity = $quantity;
        $this->lineTotalMinor = $unitPriceMinor * $quantity;
        $this->currency = strtoupper($currency);
        $this->productId = $productId;
        $this->variantId = $variantId;
        $this->variantOptions = $variantOptions;
        $this->variantLabel = $variantLabel;
    }

    public function getOrder(): CustomerOrder { return $this->order; }
    public function getProductId(): ?string { return $this->productId; }
    public function getVariantId(): ?string { return $this->variantId; }
    /** @return array<string, scalar|null> */
    public function getVariantOptions(): array { return $this->variantOptions; }
    public function setOrder(CustomerOrder $order): self { $this->order = $order; return $this; }
    public function getProductName(): string { return $this->productName; }
    public function getVariantLabel(): ?string { return $this->variantLabel; }
    public function getSku(): ?string { return $this->sku; }
    public function getUnitPriceMinor(): int { return $this->unitPriceMinor; }
    /** Only for an order that is not paid yet. */
    public function setUnitPriceMinor(int $amount): self { $this->unitPriceMinor = $amount; $this->lineTotalMinor = $amount * $this->quantity; return $this; }
    public function getStockTaken(): int { return $this->stockTaken; }
    public function setStockTaken(int $quantity): self { $this->stockTaken = $quantity; return $this; }
    public function getQuantity(): int { return $this->quantity; }
    public function getLineTotalMinor(): int { return $this->lineTotalMinor; }
    public function getCurrency(): string { return $this->currency; }
    public function getReservedQuantity(): int { return $this->reservedQuantity; }
    public function setReservedQuantity(int $quantity): self { $this->reservedQuantity = max(0, $quantity); return $this; }
}
