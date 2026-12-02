<?php

namespace App\Entity;

use Doctrine\ORM\Mapping as ORM;
use App\Util\UuidGenerator;

#[ORM\Entity]
#[ORM\Table(name: 'category_translation')]
#[ORM\UniqueConstraint(name: 'uniq_category_translation_locale', columns: ['category_id', 'locale'])]
class CategoryTranslation
{
    #[ORM\Id]
    #[ORM\Column(type: 'guid', unique: true)]
    private string $id;

    #[ORM\ManyToOne(targetEntity: Category::class, inversedBy: 'translations')]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private Category $category;

    #[ORM\Column(length: 2)]
    private string $locale;

    #[ORM\Column(length: 180)]
    private string $name;

    #[ORM\Column(type: 'text', nullable: true)]
    private ?string $description = null;

    #[ORM\Column(length: 180, nullable: true)]
    private ?string $seoTitle = null;

    #[ORM\Column(length: 320, nullable: true)]
    private ?string $seoDescription = null;

    public function __construct(string $locale, string $name)
    {
        $this->id = UuidGenerator::generate();
        $this->locale = $locale;
        $this->name = $name;
    }

    public function getId(): string { return $this->id; }
    public function getLocale(): string { return $this->locale; }
    public function getName(): string { return $this->name; }
    public function setName(string $name): self { $this->name = $name; return $this; }
    public function getDescription(): ?string { return $this->description; }
    public function setDescription(?string $description): self { $this->description = $description; return $this; }
    public function getSeoTitle(): ?string { return $this->seoTitle; }
    public function setSeoTitle(?string $seoTitle): self { $this->seoTitle = $seoTitle; return $this; }
    public function getSeoDescription(): ?string { return $this->seoDescription; }
    public function setSeoDescription(?string $seoDescription): self { $this->seoDescription = $seoDescription; return $this; }
    public function setCategory(Category $category): self { $this->category = $category; return $this; }
    public function getCategory(): Category { return $this->category; }
}
