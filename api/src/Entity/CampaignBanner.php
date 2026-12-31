<?php

namespace App\Entity;

use App\Entity\Trait\HasUuid;
use App\Entity\Trait\ReplacesTranslations;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
#[ORM\Table(name: 'campaign_banner')]
#[ORM\Index(name: 'idx_campaign_banner_active_window', columns: ['active', 'starts_at', 'ends_at'])]
class CampaignBanner
{
    use HasUuid;
    use ReplacesTranslations;

    #[ORM\Column(length: 180, nullable: true)]
    private ?string $imagePath;

    #[ORM\Column(length: 16, options: ['default' => 'product'])]
    private string $kind = 'product';

    #[ORM\Column(length: 180, nullable: true)]
    private ?string $mobileImagePath = null;

    #[ORM\Column(options: ['default' => 0])]
    private int $position = 0;

    #[ORM\Column(options: ['default' => true])]
    private bool $active = true;

    #[ORM\Column(nullable: true)]
    private ?\DateTimeImmutable $startsAt = null;

    #[ORM\Column(nullable: true)]
    private ?\DateTimeImmutable $endsAt = null;

    /** @var Collection<int, CampaignBannerTranslation> */
    #[ORM\OneToMany(targetEntity: CampaignBannerTranslation::class, mappedBy: 'banner', cascade: ['persist'], orphanRemoval: true)]
    private Collection $translations;

    public function __construct(?string $imagePath = null, string $kind = 'product')
    {
        $this->initializeUuid();
        $this->imagePath = $imagePath;
        $this->kind = $kind;
        $this->translations = new ArrayCollection();
    }

    public function getId(): string { return $this->id; }
    public function getImagePath(): ?string { return $this->imagePath; }
    public function setImagePath(?string $path): self { $this->imagePath = $path; return $this; }
    public function getKind(): string { return $this->kind; }
    public function setKind(string $kind): self { $this->kind = $kind; return $this; }
    public function getMobileImagePath(): ?string { return $this->mobileImagePath; }
    public function setMobileImagePath(?string $path): self { $this->mobileImagePath = $path; return $this; }
    public function getPosition(): int { return $this->position; }
    public function setPosition(int $position): self { $this->position = $position; return $this; }
    public function isActive(): bool { return $this->active; }
    public function getStartsAt(): ?\DateTimeImmutable { return $this->startsAt; }
    public function getEndsAt(): ?\DateTimeImmutable { return $this->endsAt; }
    public function setActive(bool $active): self { $this->active = $active; return $this; }
    public function setSchedule(?\DateTimeImmutable $startsAt, ?\DateTimeImmutable $endsAt): self { $this->startsAt = $startsAt; $this->endsAt = $endsAt; return $this; }
    /** @return Collection<int, CampaignBannerTranslation> */
    public function getTranslations(): Collection { return $this->translations; }
    public function addTranslation(CampaignBannerTranslation $translation): self { if (!$this->translations->contains($translation)) { $this->translations->add($translation); $translation->setBanner($this); } return $this; }
}
