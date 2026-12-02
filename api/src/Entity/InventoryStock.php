<?php

namespace App\Entity;

use App\Util\UuidGenerator;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
#[ORM\Table(name: 'inventory_stock')]
class InventoryStock
{
    #[ORM\Id]
    #[ORM\Column(type: 'guid', unique: true)]
    private string $id;

    #[ORM\OneToOne(targetEntity: ProductVariant::class, inversedBy: 'inventory')]
    #[ORM\JoinColumn(nullable: false, unique: true, onDelete: 'CASCADE')]
    private ProductVariant $variant;

    #[ORM\Column(options: ['default' => 0])]
    private int $onHand = 0;

    #[ORM\Column(options: ['default' => 0])]
    private int $reserved = 0;

    #[ORM\Column]
    private \DateTimeImmutable $updatedAt;

    public function __construct(int $onHand = 0)
    {
        $this->id = UuidGenerator::generate();
        $this->onHand = $onHand;
        $this->updatedAt = new \DateTimeImmutable();
    }

    public function getId(): string { return $this->id; }
    public function getVariant(): ProductVariant { return $this->variant; }
    public function setVariant(ProductVariant $variant): self { $this->variant = $variant; return $this; }
    public function getOnHand(): int { return $this->onHand; }
    public function getReserved(): int { return $this->reserved; }
    public function getAvailable(): int { return max(0, $this->onHand - $this->reserved); }
    public function setOnHand(int $quantity): self { $this->onHand = $quantity; $this->updatedAt = new \DateTimeImmutable(); return $this; }
    public function setReserved(int $quantity): self { $this->reserved = $quantity; $this->updatedAt = new \DateTimeImmutable(); return $this; }
    public function getUpdatedAt(): \DateTimeImmutable { return $this->updatedAt; }
}
