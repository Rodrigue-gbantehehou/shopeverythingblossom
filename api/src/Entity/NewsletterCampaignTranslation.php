<?php

namespace App\Entity;

use App\Entity\Trait\HasUuid;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
#[ORM\Table(name: 'newsletter_campaign_translation')]
#[ORM\UniqueConstraint(name: 'uniq_newsletter_campaign_locale', columns: ['campaign_id', 'locale'])]
class NewsletterCampaignTranslation
{
    use HasUuid;

    #[ORM\ManyToOne(targetEntity: NewsletterCampaign::class, inversedBy: 'translations')]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private NewsletterCampaign $campaign;

    #[ORM\Column(length: 2)]
    private string $locale;

    #[ORM\Column(length: 180)]
    private string $subject;

    #[ORM\Column(type: 'text')]
    private string $body;

    public function __construct(string $locale, string $subject, string $body)
    {
        $this->initializeUuid();
        $this->locale = $locale;
        $this->subject = trim($subject);
        $this->body = trim($body);
    }

    public function getId(): string { return $this->id; }
    public function copyFrom(self $other): void { [$this->subject, $this->body] = [$other->subject, $other->body]; }
    public function getLocale(): string { return $this->locale; }
    public function getSubject(): string { return $this->subject; }
    public function getBody(): string { return $this->body; }
    public function setCampaign(NewsletterCampaign $campaign): self { $this->campaign = $campaign; return $this; }
    public function getCampaign(): NewsletterCampaign { return $this->campaign; }
}
