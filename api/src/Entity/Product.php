<?php

namespace App\Entity;

use App\Repository\ProductRepository;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\ORM\Mapping as ORM;
use SortDirection;
use App\Util\UuidGenerator;

#[ORM\Entity(repositoryClass: ProductRepository::class)]
#[ORM\Table(name: 'product')]
#[ORM\UniqueConstraint(name: 'uniq_product_slug', columns: ['slug'])]
class Product
{
    #[ORM\Id]
    #[ORM\Column(type: 'guid', unique: true)]
    private string $id;

    #[ORM\Column(length: 180)]
    private string $slug;

    #[ORM\Column(type: 'integer', nullable: true)]
    private ?int $priceMinor = null;

    #[ORM\Column(type: 'integer', nullable: true)]
    private ?int $promotionPriceMinor = null;

    /** Fixed price in kobo for payments in naira. Null: converted at the rate of the day. */
    #[ORM\Column(nullable: true)]
    private ?int $priceNgnMinor = null;

    /** Fixed price in pesewas. Saved only: no payment from Ghana exists yet. */
    #[ORM\Column(nullable: true)]
    private ?int $priceGhsMinor = null;

    #[ORM\Column(type: 'integer', options: ['default' => 0])]
    private int $stockQuantity = 0;

    #[ORM\Column(length: 180, nullable: true)]
    private ?string $brand = null;

    #[ORM\Column(length: 32, nullable: true, unique: true)]
    private ?string $barcode = null;

    #[ORM\Column(length: 80, nullable: true)]
    private ?string $packageQuantity = null;

    #[ORM\Column(length: 120, nullable: true)]
    private ?string $dataSourceName = null;

    #[ORM\Column(length: 500, nullable: true)]
    private ?string $dataSourceUrl = null;

    #[ORM\Column(length: 80, nullable: true)]
    private ?string $dataLicense = null;

    #[ORM\Column(length: 500, nullable: true)]
    private ?string $dataLicenseUrl = null;

    #[ORM\Column(options: ['default' => true])]
    private bool $active = true;

    #[ORM\Column(options: ['default' => false])]
    private bool $featured = false;

    #[ORM\Column]
    private \DateTimeImmutable $createdAt;

    #[ORM\Column]
    private \DateTimeImmutable $updatedAt;

    /** @var Collection<int, ProductTranslation> */
    #[ORM\OneToMany(targetEntity: ProductTranslation::class, mappedBy: 'product', cascade: ['persist'], orphanRemoval: true)]
    private Collection $translations;

    /** @var Collection<int, Category> */
    #[ORM\ManyToMany(targetEntity: Category::class, inversedBy: 'products')]
    #[ORM\JoinTable(name: 'product_category')]
    private Collection $categories;

    /** @var Collection<int, ProductImage> */
    #[ORM\OneToMany(targetEntity: ProductImage::class, mappedBy: 'product', cascade: ['persist'], orphanRemoval: true)]
    #[ORM\OrderBy(['position' => SortDirection::Ascending])]
    private Collection $images;

    public function __construct(string $slug)
    {
        $this->id = UuidGenerator::generate();
        $this->slug = $slug;
        $this->createdAt = $this->updatedAt = new \DateTimeImmutable();
        $this->translations = new ArrayCollection();
        $this->categories = new ArrayCollection();
        $this->images = new ArrayCollection();
    }

    public function getId(): string { return $this->id; }
    public function getSlug(): string { return $this->slug; }
    public function setSlug(string $slug): self { $this->slug = $slug; $this->touch(); return $this; }
    public function getPriceMinor(): ?int { return $this->priceMinor; }
    public function setPriceMinor(?int $priceMinor): self { $this->priceMinor = $priceMinor; $this->touch(); return $this; }
    public function getPromotionPriceMinor(): ?int { return $this->promotionPriceMinor; }
    public function setPromotionPriceMinor(?int $promotionPriceMinor): self { $this->promotionPriceMinor = $promotionPriceMinor; $this->touch(); return $this; }
    public function getPriceNgnMinor(): ?int { return $this->priceNgnMinor; }
    public function setPriceNgnMinor(?int $amount): self { $this->priceNgnMinor = $amount; $this->touch(); return $this; }
    public function getPriceGhsMinor(): ?int { return $this->priceGhsMinor; }
    public function setPriceGhsMinor(?int $amount): self { $this->priceGhsMinor = $amount; $this->touch(); return $this; }
    public function getStockQuantity(): int { return $this->stockQuantity; }
    public function setStockQuantity(int $stockQuantity): self { $this->stockQuantity = $stockQuantity; $this->touch(); return $this; }
    public function getBrand(): ?string { return $this->brand; }
    public function setBrand(?string $brand): self { $this->brand = $brand; $this->touch(); return $this; }
    public function getBarcode(): ?string { return $this->barcode; }
    public function setBarcode(?string $barcode): self { $this->barcode = $barcode; $this->touch(); return $this; }
    public function getPackageQuantity(): ?string { return $this->packageQuantity; }
    public function setPackageQuantity(?string $packageQuantity): self { $this->packageQuantity = $packageQuantity; $this->touch(); return $this; }
    public function getDataSourceName(): ?string { return $this->dataSourceName; }
    public function setDataSourceName(?string $dataSourceName): self { $this->dataSourceName = $dataSourceName; $this->touch(); return $this; }
    public function getDataSourceUrl(): ?string { return $this->dataSourceUrl; }
    public function setDataSourceUrl(?string $dataSourceUrl): self { $this->dataSourceUrl = $dataSourceUrl; $this->touch(); return $this; }
    public function getDataLicense(): ?string { return $this->dataLicense; }
    public function setDataLicense(?string $dataLicense): self { $this->dataLicense = $dataLicense; $this->touch(); return $this; }
    public function getDataLicenseUrl(): ?string { return $this->dataLicenseUrl; }
    public function setDataLicenseUrl(?string $dataLicenseUrl): self { $this->dataLicenseUrl = $dataLicenseUrl; $this->touch(); return $this; }
    public function isActive(): bool { return $this->active; }
    public function setActive(bool $active): self { $this->active = $active; $this->touch(); return $this; }
    public function isFeatured(): bool { return $this->featured; }
    public function setFeatured(bool $featured): self { $this->featured = $featured; $this->touch(); return $this; }
    public function getCreatedAt(): \DateTimeImmutable { return $this->createdAt; }
    public function getUpdatedAt(): \DateTimeImmutable { return $this->updatedAt; }

    /** @return Collection<int, ProductTranslation> */
    public function getTranslations(): Collection { return $this->translations; }

    public function addTranslation(ProductTranslation $translation): self
    {
        if (!$this->translations->contains($translation)) {
            $this->translations->add($translation);
            $translation->setProduct($this);
        }

        return $this;
    }

    public function removeTranslation(ProductTranslation $translation): self
    {
        $this->translations->removeElement($translation);
        return $this;
    }

    /** @return Collection<int, Category> */
    public function getCategories(): Collection { return $this->categories; }

    public function addCategory(Category $category): self
    {
        if (!$this->categories->contains($category)) {
            $this->categories->add($category);
        }

        return $this;
    }

    /** @param list<Category> $categories */
    public function replaceCategories(array $categories): self
    {
        $this->categories->clear();
        foreach ($categories as $category) {
            $this->addCategory($category);
        }
        $this->touch();
        return $this;
    }

    /** @return Collection<int, ProductImage> */
    public function getImages(): Collection { return $this->images; }
    public function addImage(ProductImage $image): self
    {
        if (!$this->images->contains($image)) {
            $this->images->add($image);
            $image->setProduct($this);
        }
        return $this;
    }

    public function removeImage(ProductImage $image): self
    {
        $this->images->removeElement($image);
        return $this;
    }

    private function touch(): void { $this->updatedAt = new \DateTimeImmutable(); }
}
