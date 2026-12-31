<?php

namespace App\Entity;

use App\Entity\Trait\HasUuid;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
#[ORM\Table(name: 'coupon_translation')]
#[ORM\UniqueConstraint(name: 'uniq_coupon_translation_locale', columns: ['coupon_id', 'locale'])]
class CouponTranslation
{
    use HasUuid;
    #[ORM\ManyToOne(targetEntity: Coupon::class, inversedBy: 'translations')]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private Coupon $coupon;
    #[ORM\Column(length: 2)]
    private string $locale;
    #[ORM\Column(length: 180)]
    private string $label;
    #[ORM\Column(type: 'text', nullable: true)]
    private ?string $description = null;
    public function __construct(string $locale, string $label) { $this->initializeUuid(); $this->locale = $locale; $this->label = $label; }
    public function setCoupon(Coupon $coupon): self { $this->coupon = $coupon; return $this; }
    public function copyFrom(self $other): void { [$this->label, $this->description] = [$other->label, $other->description]; }
    public function getCoupon(): Coupon { return $this->coupon; }
    public function getLocale(): string { return $this->locale; }
    public function getLabel(): string { return $this->label; }
    public function getDescription(): ?string { return $this->description; }
    public function setDescription(?string $description): self { $this->description = $description; return $this; }
}
