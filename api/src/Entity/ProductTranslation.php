<?php

namespace App\Entity;

use Doctrine\ORM\Mapping as ORM;
use App\Util\UuidGenerator;

#[ORM\Entity]
#[ORM\Table(name: 'product_translation')]
#[ORM\UniqueConstraint(name: 'uniq_product_translation_locale', columns: ['product_id', 'locale'])]
class ProductTranslation
{
    #[ORM\Id]
    #[ORM\Column(type: 'guid', unique: true)]
    private string $id;

    #[ORM\ManyToOne(targetEntity: Product::class, inversedBy: 'translations')]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private Product $product;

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
    public function getProduct(): Product { return $this->product; }
    public function setProduct(Product $product): self { $this->product = $product; return $this; }
}
