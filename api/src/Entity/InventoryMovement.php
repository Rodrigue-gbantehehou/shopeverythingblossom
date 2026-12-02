<?php

namespace App\Entity;

use App\Util\UuidGenerator;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
#[ORM\Table(name: 'inventory_movement')]
class InventoryMovement
{
    #[ORM\Id]
    #[ORM\Column(type: 'guid', unique: true)]
    private string $id;

    #[ORM\ManyToOne(targetEntity: ProductVariant::class)]
    #[ORM\JoinColumn(nullable: false, onDelete: 'RESTRICT')]
    private ProductVariant $variant;

    #[ORM\Column]
    private int $quantityDelta;

    #[ORM\Column(length: 80)]
    private string $reason;

    #[ORM\Column(length: 190, nullable: true)]
    private ?string $reference = null;

    #[ORM\Column]
    private \DateTimeImmutable $createdAt;

    public function __construct(ProductVariant $variant, int $quantityDelta, string $reason)
    {
        $this->id = UuidGenerator::generate();
        $this->variant = $variant;
        $this->quantityDelta = $quantityDelta;
        $this->reason = $reason;
        $this->createdAt = new \DateTimeImmutable();
    }

    public function getId(): string { return $this->id; }
    public function getVariant(): ProductVariant { return $this->variant; }
    public function getQuantityDelta(): int { return $this->quantityDelta; }
    public function getReason(): string { return $this->reason; }
    public function getReference(): ?string { return $this->reference; }
    public function setReference(?string $reference): self { $this->reference = $reference; return $this; }
    public function getCreatedAt(): \DateTimeImmutable { return $this->createdAt; }
}
