<?php

namespace App\Entity;

use App\Entity\Trait\HasUuid;
use App\Entity\Trait\ReplacesTranslations;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity(repositoryClass: \App\Repository\CmsPageRepository::class)]
#[ORM\Table(name: 'cms_page')]
#[ORM\UniqueConstraint(name: 'uniq_cms_page_key', columns: ['page_key'])]
class CmsPage
{
    use HasUuid;
    use ReplacesTranslations;

    #[ORM\Column(name: 'page_key', length: 100)]
    private string $key;

    #[ORM\Column(options: ['default' => false])]
    private bool $published = false;

    #[ORM\Column(nullable: true)]
    private ?\DateTimeImmutable $publishedAt = null;

    /** @var Collection<int, CmsPageTranslation> */
    #[ORM\OneToMany(targetEntity: CmsPageTranslation::class, mappedBy: 'page', cascade: ['persist'], orphanRemoval: true)]
    private Collection $translations;

    public function __construct(string $key)
    {
        $this->initializeUuid();
        $this->key = $key;
        $this->translations = new ArrayCollection();
    }

    public function getId(): string { return $this->id; }
    public function getKey(): string { return $this->key; }
    public function isPublished(): bool { return $this->published; }
    /** Each save of a published page sets it again, so it is also the date of its last update. */
    public function getPublishedAt(): ?\DateTimeImmutable { return $this->publishedAt; }
    public function publish(?\DateTimeImmutable $at = null): self { $this->published = true; $this->publishedAt = $at ?? new \DateTimeImmutable(); return $this; }
    public function unpublish(): self { $this->published = false; return $this; }
    /** @return Collection<int, CmsPageTranslation> */
    public function getTranslations(): Collection { return $this->translations; }
    public function addTranslation(CmsPageTranslation $translation): self { if (!$this->translations->contains($translation)) { $this->translations->add($translation); $translation->setPage($this); } return $this; }
}
