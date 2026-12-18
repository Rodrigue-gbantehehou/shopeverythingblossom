<?php

namespace App\Entity;

use App\Repository\CategoryRepository;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\ORM\Mapping as ORM;
use SortDirection;
use App\Util\UuidGenerator;

#[ORM\Entity(repositoryClass: CategoryRepository::class)]
#[ORM\Table(name: 'category')]
#[ORM\UniqueConstraint(name: 'uniq_category_slug', columns: ['slug'])]
class Category
{
    #[ORM\Id]
    #[ORM\Column(type: 'guid', unique: true)]
    private string $id;

    #[ORM\Column(length: 180)]
    private string $slug;

    #[ORM\Column(length: 255, nullable: true)]
    private ?string $imagePath = null;

    /** Icon key chosen in the admin (see the frontend CategoryIcon list); shown on the storefront instead of an image. */
    #[ORM\Column(length: 40, nullable: true)]
    private ?string $icon = null;

    #[ORM\Column(options: ['default' => true])]
    private bool $active = true;

    #[ORM\Column]
    private \DateTimeImmutable $createdAt;

    /** @var Collection<int, CategoryTranslation> */
    #[ORM\OneToMany(targetEntity: CategoryTranslation::class, mappedBy: 'category', cascade: ['persist'], orphanRemoval: true)]
    private Collection $translations;

    /** @var Collection<int, Product> */
    #[ORM\ManyToMany(targetEntity: Product::class, mappedBy: 'categories')]
    private Collection $products;

    #[ORM\ManyToOne(targetEntity: self::class, inversedBy: 'children')]
    #[ORM\JoinColumn(name: 'parent_id', nullable: true, onDelete: 'SET NULL')]
    private ?self $parent = null;

    /** @var Collection<int, Category> */
    #[ORM\OneToMany(targetEntity: self::class, mappedBy: 'parent')]
    #[ORM\OrderBy(['slug' => SortDirection::Ascending])]
    private Collection $children;

    public function __construct(string $slug)
    {
        $this->id = UuidGenerator::generate();
        $this->slug = $slug;
        $this->createdAt = new \DateTimeImmutable();
        $this->translations = new ArrayCollection();
        $this->products = new ArrayCollection();
        $this->children = new ArrayCollection();
    }

    public function getId(): string { return $this->id; }
    public function getSlug(): string { return $this->slug; }
    public function setSlug(string $slug): self { $this->slug = $slug; return $this; }
    public function getImagePath(): ?string { return $this->imagePath; }
    public function setImagePath(?string $imagePath): self { $this->imagePath = $imagePath; return $this; }
    public function getIcon(): ?string { return $this->icon; }
    public function setIcon(?string $icon): self { $this->icon = $icon; return $this; }
    public function isActive(): bool { return $this->active; }
    public function setActive(bool $active): self { $this->active = $active; return $this; }
    public function getParent(): ?self { return $this->parent; }
    public function setParent(?self $parent): self { $this->parent = $parent; return $this; }
    /** @return Collection<int, Category> */
    public function getChildren(): Collection { return $this->children; }
    /** @return Collection<int, Product> */
    public function getProducts(): Collection { return $this->products; }

    /** @return Collection<int, CategoryTranslation> */
    public function getTranslations(): Collection { return $this->translations; }

    public function addTranslation(CategoryTranslation $translation): self
    {
        if (!$this->translations->contains($translation)) {
            $this->translations->add($translation);
            $translation->setCategory($this);
        }

        return $this;
    }

    public function removeTranslation(CategoryTranslation $translation): self
    {
        $this->translations->removeElement($translation);
        return $this;
    }
}
