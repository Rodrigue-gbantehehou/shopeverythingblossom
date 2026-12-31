<?php

namespace App\Entity;

use App\Entity\Trait\HasUuid;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
#[ORM\Table(name: 'cms_page_translation')]
#[ORM\UniqueConstraint(name: 'uniq_cms_page_translation_locale', columns: ['page_id', 'locale'])]
class CmsPageTranslation
{
    use HasUuid;

    #[ORM\ManyToOne(targetEntity: CmsPage::class, inversedBy: 'translations')]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private CmsPage $page;

    #[ORM\Column(length: 2)]
    private string $locale;

    #[ORM\Column(length: 180)]
    private string $title;

    #[ORM\Column(length: 180, nullable: true)]
    private ?string $slug = null;

    #[ORM\Column(type: 'text')]
    private string $body;

    #[ORM\Column(length: 180, nullable: true)]
    private ?string $seoTitle = null;

    #[ORM\Column(length: 320, nullable: true)]
    private ?string $seoDescription = null;

    public function __construct(string $locale, string $title, string $body)
    {
        $this->initializeUuid();
        $this->locale = $locale;
        $this->title = $title;
        $this->body = $body;
    }

    public function getId(): string { return $this->id; }
    public function copyFrom(self $other): void { [$this->title, $this->slug, $this->body, $this->seoTitle, $this->seoDescription] = [$other->title, $other->slug, $other->body, $other->seoTitle, $other->seoDescription]; }
    public function getLocale(): string { return $this->locale; }
    public function getTitle(): string { return $this->title; }
    public function setTitle(string $title): self { $this->title = $title; return $this; }
    public function getSlug(): ?string { return $this->slug; }
    public function setSlug(?string $slug): self { $this->slug = $slug; return $this; }
    public function getBody(): string { return $this->body; }
    public function setBody(string $body): self { $this->body = $body; return $this; }
    public function getSeoTitle(): ?string { return $this->seoTitle; }
    public function setSeoTitle(?string $title): self { $this->seoTitle = $title; return $this; }
    public function getSeoDescription(): ?string { return $this->seoDescription; }
    public function setSeoDescription(?string $description): self { $this->seoDescription = $description; return $this; }
    public function setPage(CmsPage $page): self { $this->page = $page; return $this; }
    public function getPage(): CmsPage { return $this->page; }
}
