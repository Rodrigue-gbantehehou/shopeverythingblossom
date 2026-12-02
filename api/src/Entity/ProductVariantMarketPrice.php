<?php

namespace App\Entity;

use App\Entity\Trait\HasUuid;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
#[ORM\Table(name: 'product_variant_market_price')]
#[ORM\UniqueConstraint(name: 'uniq_variant_market_price', columns: ['variant_id', 'market_id'])]
class ProductVariantMarketPrice
{
    use HasUuid;

    #[ORM\ManyToOne(targetEntity: ProductVariant::class)]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private ProductVariant $variant;

    #[ORM\ManyToOne(targetEntity: SalesMarket::class)]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private SalesMarket $market;

    #[ORM\Column(type: 'integer')]
    private int $amountMinor;

    #[ORM\Column]
    private \DateTimeImmutable $createdAt;

    #[ORM\Column]
    private \DateTimeImmutable $updatedAt;

    public function __construct(ProductVariant $variant, SalesMarket $market, int $amountMinor)
    {
        $this->initializeUuid();
        $this->variant = $variant;
        $this->market = $market;
        $this->amountMinor = $amountMinor;
        $this->createdAt = $this->updatedAt = new \DateTimeImmutable();
    }

    public function getVariant(): ProductVariant { return $this->variant; }
    public function getMarket(): SalesMarket { return $this->market; }
    public function getAmountMinor(): int { return $this->amountMinor; }
    public function setAmountMinor(int $amountMinor): self { $this->amountMinor = $amountMinor; $this->updatedAt = new \DateTimeImmutable(); return $this; }
}
