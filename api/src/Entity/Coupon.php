<?php

namespace App\Entity;

use App\Entity\Trait\HasUuid;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
#[ORM\Table(name: 'coupon')]
#[ORM\UniqueConstraint(name: 'uniq_coupon_code', columns: ['code'])]
class Coupon
{
    use HasUuid;

    #[ORM\Column(length: 80)]
    private string $code;
    #[ORM\Column(length: 20)]
    private string $discountType;
    #[ORM\Column]
    private int $discountValue;
    #[ORM\Column(length: 3, nullable: true)]
    private ?string $currency = null;
    #[ORM\Column(nullable: true)]
    private ?\DateTimeImmutable $startsAt = null;
    #[ORM\Column(nullable: true)]
    private ?\DateTimeImmutable $endsAt = null;
    #[ORM\Column(nullable: true)]
    private ?int $usageLimit = null;
    #[ORM\Column(options: ['default' => 0])]
    private int $usageCount = 0;
    #[ORM\Column(options: ['default' => true])]
    private bool $active = true;

    /** @var Collection<int, CouponTranslation> */
    #[ORM\OneToMany(targetEntity: CouponTranslation::class, mappedBy: 'coupon', cascade: ['persist'], orphanRemoval: true)]
    private Collection $translations;

    public function __construct(string $code, string $discountType, int $discountValue)
    {
        $this->initializeUuid();
        $this->code = strtoupper(trim($code));
        $this->discountType = $discountType;
        $this->discountValue = $discountValue;
        $this->translations = new ArrayCollection();
    }
    public function getCode(): string { return $this->code; }
    public function setCode(string $code): self { $this->code = strtoupper(trim($code)); return $this; }
    public function getDiscountType(): string { return $this->discountType; }
    public function setDiscountType(string $discountType): self { $this->discountType = $discountType; return $this; }
    public function getDiscountValue(): int { return $this->discountValue; }
    public function setDiscountValue(int $discountValue): self { $this->discountValue = $discountValue; return $this; }
    public function getCurrency(): ?string { return $this->currency; }
    public function setCurrency(?string $currency): self { $this->currency = $currency === null ? null : strtoupper($currency); return $this; }
    public function getStartsAt(): ?\DateTimeImmutable { return $this->startsAt; }
    public function setStartsAt(?\DateTimeImmutable $startsAt): self { $this->startsAt = $startsAt; return $this; }
    public function getEndsAt(): ?\DateTimeImmutable { return $this->endsAt; }
    public function setEndsAt(?\DateTimeImmutable $endsAt): self { $this->endsAt = $endsAt; return $this; }
    public function getUsageLimit(): ?int { return $this->usageLimit; }
    public function setUsageLimit(?int $usageLimit): self { $this->usageLimit = $usageLimit; return $this; }
    public function getUsageCount(): int { return $this->usageCount; }
    public function isActive(): bool { return $this->active; }
    public function setActive(bool $active): self { $this->active = $active; return $this; }
    public function replaceTranslations(array $translations): self
    {
        foreach ($this->translations->toArray() as $translation) {
            $this->translations->removeElement($translation);
        }
        foreach ($translations as $translation) $this->addTranslation($translation);
        return $this;
    }
    /** @return Collection<int, CouponTranslation> */
    public function getTranslations(): Collection { return $this->translations; }
    public function addTranslation(CouponTranslation $translation): self { if (!$this->translations->contains($translation)) { $this->translations->add($translation); $translation->setCoupon($this); } return $this; }
}
