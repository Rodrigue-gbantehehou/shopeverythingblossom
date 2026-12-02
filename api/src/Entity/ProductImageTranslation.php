<?php

namespace App\Entity;

use App\Util\UuidGenerator;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
#[ORM\Table(name: 'product_image_translation')]
#[ORM\UniqueConstraint(name: 'uniq_product_image_translation_locale', columns: ['image_id', 'locale'])]
class ProductImageTranslation
{
    #[ORM\Id]
    #[ORM\Column(type: 'guid', unique: true)]
    private string $id;

    #[ORM\ManyToOne(targetEntity: ProductImage::class, inversedBy: 'translations')]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private ProductImage $image;

    #[ORM\Column(length: 2)]
    private string $locale;

    #[ORM\Column(length: 250)]
    private string $altText;

    public function __construct(string $locale, string $altText)
    {
        $this->id = UuidGenerator::generate();
        $this->locale = $locale;
        $this->altText = $altText;
    }

    public function getId(): string { return $this->id; }
    public function getImage(): ProductImage { return $this->image; }
    public function setImage(ProductImage $image): self { $this->image = $image; return $this; }
    public function getLocale(): string { return $this->locale; }
    public function getAltText(): string { return $this->altText; }
    public function setAltText(string $altText): self { $this->altText = $altText; return $this; }
}
