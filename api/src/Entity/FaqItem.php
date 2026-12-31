<?php

namespace App\Entity;

use App\Entity\Trait\HasUuid;
use App\Entity\Trait\ReplacesTranslations;
use App\Repository\FaqItemRepository;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity(repositoryClass: FaqItemRepository::class)]
#[ORM\Table(name: 'faq_item')]
#[ORM\Index(name: 'idx_faq_item_published_position', columns: ['published', 'position'])]
class FaqItem
{
    use HasUuid;
    use ReplacesTranslations;

    #[ORM\Column(options: ['default' => 0])]
    private int $position = 0;

    #[ORM\Column(options: ['default' => true])]
    private bool $published = true;

    /** @var Collection<int, FaqTranslation> */
    #[ORM\OneToMany(targetEntity: FaqTranslation::class, mappedBy: 'faqItem', cascade: ['persist'], orphanRemoval: true)]
    private Collection $translations;

    public function __construct(int $position = 0)
    {
        $this->initializeUuid();
        $this->position = $position;
        $this->translations = new ArrayCollection();
    }

    public function getId(): string { return $this->id; }
    public function getPosition(): int { return $this->position; }
    public function setPosition(int $position): self { $this->position = $position; return $this; }
    public function isPublished(): bool { return $this->published; }
    public function setPublished(bool $published): self { $this->published = $published; return $this; }
    /** @return Collection<int, FaqTranslation> */
    public function getTranslations(): Collection { return $this->translations; }
    public function addTranslation(FaqTranslation $translation): self { if (!$this->translations->contains($translation)) { $this->translations->add($translation); $translation->setFaqItem($this); } return $this; }
}
