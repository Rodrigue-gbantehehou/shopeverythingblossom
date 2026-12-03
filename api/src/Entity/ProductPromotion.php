<?php

namespace App\Entity;

use App\Entity\Trait\HasUuid;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity(repositoryClass: \App\Repository\ProductPromotionRepository::class)]
#[ORM\Table(name: 'product_promotion')]
class ProductPromotion
{
    use HasUuid;

    #[ORM\ManyToOne(targetEntity: ProductVariant::class)]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private ProductVariant $variant;

    #[ORM\Column(length: 20)]
    private string $discountType;

    #[ORM\Column(type: 'integer')]
    private int $discountValue;

    #[ORM\Column(length: 3, nullable: true)]
    private ?string $currency;

    #[ORM\Column]
    private \DateTimeImmutable $startsAt;

    #[ORM\Column]
    private \DateTimeImmutable $endsAt;

    #[ORM\Column(options: ['default' => true])]
    private bool $active = true;

    public function __construct(ProductVariant $variant, string $discountType, int $discountValue, ?string $currency, \DateTimeImmutable $startsAt, \DateTimeImmutable $endsAt)
    {
        $this->initializeUuid();
        $this->variant = $variant;
        $this->discountType = $discountType;
        $this->discountValue = $discountValue;
        $this->currency = $currency === null ? null : strtoupper($currency);
        $this->startsAt = $startsAt;
        $this->endsAt = $endsAt;
    }

    public function getId(): string { return $this->id; }
    public function getVariant(): ProductVariant { return $this->variant; }
    public function setVariant(ProductVariant $variant): self { $this->variant = $variant; return $this; }
    public function getDiscountType(): string { return $this->discountType; }
    public function setDiscountType(string $discountType): self { $this->discountType = $discountType; return $this; }
    public function getDiscountValue(): int { return $this->discountValue; }
    public function setDiscountValue(int $discountValue): self { $this->discountValue = $discountValue; return $this; }
    public function getCurrency(): ?string { return $this->currency; }
    public function setCurrency(?string $currency): self { $this->currency = $currency === null ? null : strtoupper($currency); return $this; }
    public function getStartsAt(): \DateTimeImmutable { return $this->startsAt; }
    public function setStartsAt(\DateTimeImmutable $startsAt): self { $this->startsAt = $startsAt; return $this; }
    public function getEndsAt(): \DateTimeImmutable { return $this->endsAt; }
    public function setEndsAt(\DateTimeImmutable $endsAt): self { $this->endsAt = $endsAt; return $this; }
    public function isActive(): bool { return $this->active; }
    public function setActive(bool $active): self { $this->active = $active; return $this; }
}
