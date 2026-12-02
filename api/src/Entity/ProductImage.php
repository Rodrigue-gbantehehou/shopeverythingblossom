<?php

namespace App\Entity;

use App\Util\UuidGenerator;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
#[ORM\Table(name: 'product_image')]
class ProductImage
{
    #[ORM\Id]
    #[ORM\Column(type: 'guid', unique: true)]
    private string $id;

    #[ORM\ManyToOne(targetEntity: Product::class, inversedBy: 'images')]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private Product $product;

    #[ORM\Column(length: 500)]
    private string $path;

    #[ORM\Column(options: ['default' => 0])]
    private int $position = 0;

    #[ORM\Column(options: ['default' => false])]
    private bool $cover = false;

    #[ORM\Column(length: 255, nullable: true)]
    private ?string $sourceAttribution = null;

    #[ORM\Column(length: 500, nullable: true)]
    private ?string $sourceUrl = null;

    #[ORM\Column(length: 80, nullable: true)]
    private ?string $license = null;

    #[ORM\Column(length: 500, nullable: true)]
    private ?string $licenseUrl = null;

    /** @var Collection<int, ProductImageTranslation> */
    #[ORM\OneToMany(targetEntity: ProductImageTranslation::class, mappedBy: 'image', cascade: ['persist'], orphanRemoval: true)]
    private Collection $translations;

    public function __construct(string $path, int $position = 0, bool $cover = false)
    {
        $this->id = UuidGenerator::generate();
        $this->path = $path;
        $this->position = $position;
        $this->cover = $cover;
        $this->translations = new ArrayCollection();
    }

    public function getId(): string { return $this->id; }
    public function getProduct(): Product { return $this->product; }
    public function setProduct(Product $product): self { $this->product = $product; return $this; }
    public function getPath(): string { return $this->path; }
    public function setPath(string $path): self { $this->path = $path; return $this; }
    public function getPosition(): int { return $this->position; }
    public function setPosition(int $position): self { $this->position = $position; return $this; }
    public function isCover(): bool { return $this->cover; }
    public function setCover(bool $cover): self { $this->cover = $cover; return $this; }
    public function getSourceAttribution(): ?string { return $this->sourceAttribution; }
    public function setSourceAttribution(?string $sourceAttribution): self { $this->sourceAttribution = $sourceAttribution; return $this; }
    public function getSourceUrl(): ?string { return $this->sourceUrl; }
    public function setSourceUrl(?string $sourceUrl): self { $this->sourceUrl = $sourceUrl; return $this; }
    public function getLicense(): ?string { return $this->license; }
    public function setLicense(?string $license): self { $this->license = $license; return $this; }
    public function getLicenseUrl(): ?string { return $this->licenseUrl; }
    public function setLicenseUrl(?string $licenseUrl): self { $this->licenseUrl = $licenseUrl; return $this; }
    /** @return Collection<int, ProductImageTranslation> */
    public function getTranslations(): Collection { return $this->translations; }
    public function addTranslation(ProductImageTranslation $translation): self
    {
        if (!$this->translations->contains($translation)) {
            $this->translations->add($translation);
            $translation->setImage($this);
        }
        return $this;
    }
}
