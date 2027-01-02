<?php

namespace App\Service;

use App\Dto\SaveProductInput;
use App\Entity\Product;
use App\Entity\ProductImage;
use App\Entity\ProductImageTranslation;
use App\Entity\ProductTranslation;
use App\Exception\CatalogManagementException;
use App\Repository\CategoryRepository;
use App\Repository\ProductRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

final class ProductManagementService
{
    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly ProductRepository $products,
        private readonly CategoryRepository $categories,
        #[Autowire('%kernel.project_dir%')]
        private readonly string $projectDir,
    ) {
    }

    /** @return array{items: list<array<string, mixed>>, total: int} */
    public function list(int $page, int $pageSize): array
    {
        return [
            'items' => array_map($this->serialize(...), $this->products->findAdminPage($page, $pageSize)),
            'total' => $this->products->countAll(),
        ];
    }

    /** @return array<string, mixed>|null */
    public function get(string $id): ?array
    {
        $product = $this->products->findForAdministration($id);
        return $product === null ? null : $this->serialize($product);
    }

    /** Quick stock change from the admin Stock page. @return array<string, mixed>|null */
    public function updateStock(string $id, int $stockQuantity): ?array
    {
        if ($stockQuantity < 0 || $stockQuantity > 1000000) {
            throw new CatalogManagementException('invalid_stock_quantity', 'The stock quantity must be between 0 and 1,000,000.', 422, 'stockQuantity');
        }
        $product = $this->products->findForAdministration($id);
        if ($product === null) {
            return null;
        }
        $product->setStockQuantity($stockQuantity);
        $this->entityManager->flush();

        return $this->serialize($product);
    }

    /** @return array<string, mixed> */
    public function create(SaveProductInput $input): array
    {
        if ($this->products->findBySlug($input->slug) !== null) {
            throw new CatalogManagementException('product_slug_already_exists', 'This product slug already exists.', 409, 'slug');
        }

        $categories = $this->resolveCategories($input->categoryIds);
        $this->validateTranslations($input->translations);
        $this->validatePriceFields($input);
        $product = new Product($input->slug);
        $this->assertBarcodeAvailable($input->barcode);
        $product->setActive($input->active)
            ->setFeatured($input->featured)
            ->setBrand($this->nullableTrim($input->brand))
            ->setBarcode($this->nullableTrim($input->barcode))
            ->setPackageQuantity($this->nullableTrim($input->packageQuantity))
            ->setPriceMinor($input->priceMinor)
            ->setPromotionPriceMinor($input->promotionPriceMinor)
            ->setPriceNgnMinor($input->priceNgnMinor)
            ->setPriceGhsMinor($input->priceGhsMinor)
            ->setStockQuantity($input->stockQuantity)
            ->replaceCategories($categories);
        $this->applyTranslations($product, $input->translations);
        $this->replaceManagedImage($product, $input->imagePath, $input->translations, $input->removeImage);
        $this->entityManager->persist($product);
        $this->entityManager->flush();

        return $this->serialize($this->products->findForAdministration($product->getId()) ?? $product);
    }

    /** @return array<string, mixed>|null */
    public function update(string $id, SaveProductInput $input): ?array
    {
        $product = $this->products->findForAdministration($id);
        if ($product === null) {
            return null;
        }
        $existingSlug = $this->products->findBySlug($input->slug);
        if ($existingSlug !== null && $existingSlug->getId() !== $product->getId()) {
            throw new CatalogManagementException('product_slug_already_exists', 'This product slug already exists.', 409, 'slug');
        }

        $categories = $this->resolveCategories($input->categoryIds);
        $this->validateTranslations($input->translations);
        $this->validatePriceFields($input);
        $this->assertBarcodeAvailable($input->barcode, $product);
        $product->setSlug($input->slug)
            ->setActive($input->active)
            ->setFeatured($input->featured)
            ->setBrand($this->nullableTrim($input->brand))
            ->setBarcode($this->nullableTrim($input->barcode))
            ->setPackageQuantity($this->nullableTrim($input->packageQuantity))
            ->setPriceMinor($input->priceMinor)
            ->setPromotionPriceMinor($input->promotionPriceMinor)
            ->setPriceNgnMinor($input->priceNgnMinor)
            ->setPriceGhsMinor($input->priceGhsMinor)
            ->setStockQuantity($input->stockQuantity)
            ->replaceCategories($categories);
        $this->applyTranslations($product, $input->translations);
        $this->replaceManagedImage($product, $input->imagePath, $input->translations, $input->removeImage);
        $this->entityManager->flush();

        return $this->serialize($this->products->findForAdministration($product->getId()) ?? $product);
    }

    /** @param list<string> $categoryIds @return list<\App\Entity\Category> */
    private function resolveCategories(array $categoryIds): array
    {
        $normalizedIds = array_values(array_unique(array_map('strtolower', $categoryIds)));
        if (count($normalizedIds) !== count($categoryIds)) {
            throw new CatalogManagementException('duplicate_category_reference', 'Category references must be unique.', 422, 'categoryIds');
        }

        $categories = $this->categories->findActiveByIds($normalizedIds);
        if (count($categories) !== count($normalizedIds)) {
            throw new CatalogManagementException('unknown_or_inactive_category', 'Every category ID must refer to an active category.', 422, 'categoryIds');
        }

        return $categories;
    }

    /** @param array<string, array<string, mixed>> $payload */
    private function validateTranslations(array $payload): void
    {
        if (!array_key_exists('en', $payload)) {
            throw new CatalogManagementException('english_translation_required', 'An English product translation is required.', 422, 'translations.en');
        }
        foreach ($payload as $locale => $fields) {
            if (!in_array($locale, ['en', 'fr'], true) || !is_array($fields)) {
                throw new CatalogManagementException('invalid_product_translation', 'Translations must use the supported en or fr locales.', 422, 'translations');
            }
            $name = $fields['name'] ?? null;
            if (!is_string($name) || trim($name) === '' || iconv_strlen(trim($name), 'UTF-8') > 180) {
                throw new CatalogManagementException('invalid_product_translation', 'Each translation requires a name of at most 180 characters.', 422, sprintf('translations.%s.name', $locale));
            }
            foreach (['description' => null, 'seoTitle' => 180, 'seoDescription' => 320] as $field => $maxLength) {
                if (!array_key_exists($field, $fields) || $fields[$field] === null) {
                    continue;
                }
                if (!is_string($fields[$field]) || ($maxLength !== null && iconv_strlen($fields[$field], 'UTF-8') > $maxLength)) {
                    throw new CatalogManagementException('invalid_product_translation', sprintf('The translation field "%s" is invalid.', $field), 422, sprintf('translations.%s.%s', $locale, $field));
                }
            }
            if (array_diff(array_keys($fields), ['name', 'description', 'seoTitle', 'seoDescription']) !== []) {
                throw new CatalogManagementException('invalid_product_translation', 'A translation contains unsupported fields.', 422, sprintf('translations.%s', $locale));
            }
        }
    }

    private function validatePriceFields(SaveProductInput $input): void
    {
        if ($input->promotionPriceMinor !== null && ($input->priceMinor === null || $input->promotionPriceMinor >= $input->priceMinor)) {
            throw new CatalogManagementException('invalid_product_promotion_price', 'A promotion price must be lower than a configured sale price.', 422, 'promotionPriceMinor');
        }
    }

    /** @param array<string, array<string, mixed>> $payload */
    private function applyTranslations(Product $product, array $payload): void
    {
        $existing = [];
        foreach ($product->getTranslations() as $translation) {
            $existing[$translation->getLocale()] = $translation;
        }
        foreach ($existing as $locale => $translation) {
            if (!array_key_exists($locale, $payload)) {
                $product->removeTranslation($translation);
            }
        }
        foreach ($payload as $locale => $fields) {
            $translation = $existing[$locale] ?? null;
            if ($translation === null) {
                $translation = new ProductTranslation($locale, trim($fields['name']));
                $product->addTranslation($translation);
            } else {
                $translation->setName(trim($fields['name']));
            }
            $name = trim($fields['name']);
            $description = isset($fields['description']) && is_string($fields['description']) ? trim($fields['description']) : null;
            $seoTitle = isset($fields['seoTitle']) && is_string($fields['seoTitle']) && trim($fields['seoTitle']) !== '' ? trim($fields['seoTitle']) : null;
            $seoDescription = isset($fields['seoDescription']) && is_string($fields['seoDescription']) && trim($fields['seoDescription']) !== '' ? trim($fields['seoDescription']) : null;
            $translation->setDescription($description !== '' ? $description : null)
                ->setSeoTitle($seoTitle ?? self::automaticSeoTitle($name))
                ->setSeoDescription($seoDescription ?? self::automaticSeoDescription($locale, $name, $description));
        }
    }

    private const SEO_BRAND = 'Blossom Treasure Cosmetics';

    /** Google shows about 60 characters: product name first, brand when it fits. */
    private static function automaticSeoTitle(string $name): string
    {
        $withBrand = $name.' | '.self::SEO_BRAND;

        return mb_strlen($withBrand) <= 65 ? $withBrand : self::cut($name, 65);
    }

    /** About 155 characters from the description, or a short sentence when there is none. */
    private static function automaticSeoDescription(string $locale, string $name, ?string $description): string
    {
        $text = $description !== null ? trim((string) preg_replace('/\s+/u', ' ', strip_tags($description))) : '';
        if ($text === '') {
            $text = $locale === 'fr'
                ? sprintf('Découvrez %s chez %s.', $name, self::SEO_BRAND)
                : sprintf('Discover %s at %s.', $name, self::SEO_BRAND);
        }

        return self::cut($text, 155);
    }

    private static function cut(string $text, int $max): string
    {
        if (mb_strlen($text) <= $max) {
            return $text;
        }
        $short = mb_substr($text, 0, $max - 1);
        $space = mb_strrpos($short, ' ');

        return rtrim($space !== false && $space > $max / 2 ? mb_substr($short, 0, $space) : $short, " ,.;:-").'…';
    }

    /** @param array<string, array<string, mixed>> $translations */
    private function replaceManagedImage(Product $product, ?string $imagePath, array $translations, bool $removeImage): void
    {
        if ($imagePath === null && !$removeImage) {
            return;
        }

        if ($imagePath !== null && (!preg_match('#^/media/[a-f0-9]{32}\.(?:jpg|png|webp)$#', $imagePath) || !is_file($this->projectDir.'/public'.$imagePath))) {
            throw new CatalogManagementException('invalid_product_image', 'Choose an image uploaded to the media library.', 422, 'imagePath');
        }

        foreach ($product->getImages()->toArray() as $image) {
            if (str_starts_with($image->getPath(), '/media/')) {
                $product->removeImage($image);
                $this->entityManager->remove($image);
            } elseif ($imagePath !== null) {
                $image->setCover(false)->setPosition($image->getPosition() + 1);
            }
        }

        if ($imagePath === null) {
            return;
        }

        $image = new ProductImage($imagePath, 0, true);
        foreach ($translations as $locale => $fields) {
            $name = trim((string) ($fields['name'] ?? ''));
            if ($name !== '') {
                $image->addTranslation(new ProductImageTranslation($locale, $name));
            }
        }
        $product->addImage($image);
    }

    private function assertBarcodeAvailable(?string $barcode, ?Product $currentProduct = null): void
    {
        $normalizedBarcode = $this->nullableTrim($barcode);
        if ($normalizedBarcode === null) {
            return;
        }

        $existingProduct = $this->products->findByBarcode($normalizedBarcode);
        if ($existingProduct !== null && $existingProduct->getId() !== $currentProduct?->getId()) {
            throw new CatalogManagementException('product_barcode_already_exists', 'This product code already exists.', 409, 'barcode');
        }
    }

    private function nullableTrim(?string $value): ?string
    {
        $value = trim((string) $value);
        return $value === '' ? null : $value;
    }

    /** @return array<string, mixed> */
    private function serialize(Product $product): array
    {
        $translations = [];
        foreach ($product->getTranslations() as $translation) {
            $translations[$translation->getLocale()] = [
                'name' => $translation->getName(),
                'description' => $translation->getDescription(),
                'seoTitle' => $translation->getSeoTitle(),
                'seoDescription' => $translation->getSeoDescription(),
            ];
        }
        ksort($translations);
        $categories = array_map(static fn ($category): array => [
            'id' => $category->getId(),
            'slug' => $category->getSlug(),
        ], $product->getCategories()->toArray());
        usort($categories, static fn (array $a, array $b): int => $a['slug'] <=> $b['slug']);
        return [
            'id' => $product->getId(),
            'slug' => $product->getSlug(),
            'brand' => $product->getBrand(),
            'barcode' => $product->getBarcode(),
            'packageQuantity' => $product->getPackageQuantity(),
            'priceMinor' => $product->getPriceMinor(),
            'promotionPriceMinor' => $product->getPromotionPriceMinor(),
            'priceNgnMinor' => $product->getPriceNgnMinor(),
            'priceGhsMinor' => $product->getPriceGhsMinor(),
            'stockQuantity' => $product->getStockQuantity(),
            'dataSource' => $product->getDataSourceName() === null ? null : [
                'name' => $product->getDataSourceName(),
                'url' => $product->getDataSourceUrl(),
                'license' => $product->getDataLicense(),
                'licenseUrl' => $product->getDataLicenseUrl(),
            ],
            'active' => $product->isActive(),
            'featured' => $product->isFeatured(),
            'coverImagePath' => $this->coverImagePath($product),
            'managedImagePath' => $this->managedImagePath($product),
            'translations' => $translations,
            'categories' => $categories,
            'updatedAt' => $product->getUpdatedAt()->format(DATE_ATOM),
        ];
    }

    private function managedImagePath(Product $product): ?string
    {
        foreach ($product->getImages() as $image) {
            if (str_starts_with($image->getPath(), '/media/')) {
                return $image->getPath();
            }
        }

        return null;
    }

    private function coverImagePath(Product $product): ?string
    {
        $images = $product->getImages()->toArray();
        usort($images, static fn (ProductImage $left, ProductImage $right): int => ($right->isCover() <=> $left->isCover()) ?: ($left->getPosition() <=> $right->getPosition()));

        return $images === [] ? null : $images[0]->getPath();
    }
}
