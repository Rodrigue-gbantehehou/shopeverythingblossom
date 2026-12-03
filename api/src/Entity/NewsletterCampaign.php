<?php

namespace App\Entity;

use App\Entity\Trait\HasUuid;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
#[ORM\Table(name: 'newsletter_campaign')]
class NewsletterCampaign
{
    use HasUuid;

    #[ORM\Column(length: 120)]
    private string $name;

    #[ORM\Column]
    private \DateTimeImmutable $createdAt;

    #[ORM\Column]
    private \DateTimeImmutable $updatedAt;

    /** @var Collection<int, NewsletterCampaignTranslation> */
    #[ORM\OneToMany(targetEntity: NewsletterCampaignTranslation::class, mappedBy: 'campaign', cascade: ['persist'], orphanRemoval: true)]
    private Collection $translations;

    public function __construct(string $name)
    {
        $this->initializeUuid();
        $this->name = trim($name);
        $this->createdAt = $this->updatedAt = new \DateTimeImmutable();
        $this->translations = new ArrayCollection();
    }

    public function getId(): string { return $this->id; }
    public function getName(): string { return $this->name; }
    public function setName(string $name): self { $this->name = trim($name); $this->touch(); return $this; }
    public function getCreatedAt(): \DateTimeImmutable { return $this->createdAt; }
    public function getUpdatedAt(): \DateTimeImmutable { return $this->updatedAt; }

    /** @return Collection<int, NewsletterCampaignTranslation> */
    public function getTranslations(): Collection { return $this->translations; }

    public function clearTranslations(): self
    {
        $this->translations->clear();
        return $this;
    }

    public function addTranslation(NewsletterCampaignTranslation $translation): self
    {
        if (!$this->translations->contains($translation)) {
            $this->translations->add($translation);
            $translation->setCampaign($this);
        }
        $this->touch();
        return $this;
    }

    private function touch(): void { $this->updatedAt = new \DateTimeImmutable(); }
}
