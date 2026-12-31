<?php

namespace App\Entity;

use App\Entity\Trait\HasUuid;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
#[ORM\Table(name: 'campaign_banner_translation')]
#[ORM\UniqueConstraint(name: 'uniq_campaign_banner_translation_locale', columns: ['banner_id', 'locale'])]
class CampaignBannerTranslation
{
    use HasUuid;

    #[ORM\ManyToOne(targetEntity: CampaignBanner::class, inversedBy: 'translations')]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private CampaignBanner $banner;

    #[ORM\Column(length: 2)]
    private string $locale;

    #[ORM\Column(length: 180)]
    private string $heading;

    #[ORM\Column(type: 'text', nullable: true)]
    private ?string $body = null;

    #[ORM\Column(length: 80, nullable: true)]
    private ?string $callToActionLabel = null;

    #[ORM\Column(length: 500, nullable: true)]
    private ?string $callToActionReference = null;

    public function __construct(string $locale, string $heading)
    {
        $this->initializeUuid();
        $this->locale = $locale;
        $this->heading = $heading;
    }

    public function getId(): string { return $this->id; }
    public function copyFrom(self $other): void { [$this->heading, $this->body, $this->callToActionLabel, $this->callToActionReference] = [$other->heading, $other->body, $other->callToActionLabel, $other->callToActionReference]; }
    public function getLocale(): string { return $this->locale; }
    public function getHeading(): string { return $this->heading; }
    public function setHeading(string $heading): self { $this->heading = $heading; return $this; }
    public function getBody(): ?string { return $this->body; }
    public function setBody(?string $body): self { $this->body = $body; return $this; }
    public function getCallToActionLabel(): ?string { return $this->callToActionLabel; }
    public function setCallToActionLabel(?string $label): self { $this->callToActionLabel = $label; return $this; }
    public function getCallToActionReference(): ?string { return $this->callToActionReference; }
    public function setCallToActionReference(?string $reference): self { $this->callToActionReference = $reference; return $this; }
    public function setBanner(CampaignBanner $banner): self { $this->banner = $banner; return $this; }
    public function getBanner(): CampaignBanner { return $this->banner; }
}
