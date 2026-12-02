<?php

namespace App\Service;

use App\Dto\SaveProductInput;
use App\Entity\Product;
use App\Entity\ProductTranslation;
use App\Exception\CatalogManagementException;
use App\Repository\CategoryRepository;
use App\Repository\ProductRepository;
use Doctrine\ORM\EntityManagerInterface;

final class ProductManagementService
{
    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly ProductRepository $products,
        private readonly CategoryRepository $categories,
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

    /** @return array<string, mixed> */
    public function create(SaveProductInput $input): array
    {
        if ($this->products->findBySlug($input->slug) !== null) {
            throw new CatalogManagementException('product_slug_already_exists', 'This product slug already exists.', 409, 'slug');
        }

        $categories = $this->resolveCategories($input->categoryIds);
        $this->validateTranslations($input->translations);
        $product = new Product($input->slug);
        $product->setActive($input->active)->setFeatured($input->featured)->replaceCategories($categories);
        $this->applyTranslations($product, $input->translations);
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
        $product->setSlug($input->slug)
            ->setActive($input->active)
            ->setFeatured($input->featured)
            ->replaceCategories($categories);
        $this->applyTranslations($product, $input->translations);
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
            $translation->setDescription($fields['description'] ?? null)
                ->setSeoTitle($fields['seoTitle'] ?? null)
                ->setSeoDescription($fields['seoDescription'] ?? null);
        }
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
        $variants = array_map(static fn ($variant): array => [
            'id' => $variant->getId(),
            'sku' => $variant->getSku(),
            'options' => $variant->getOptions(),
            'price' => ['amountMinor' => $variant->getPriceMinor(), 'currency' => $variant->getCurrency()],
            'active' => $variant->isActive(),
            'inventory' => $variant->getInventory() === null ? null : [
                'onHand' => $variant->getInventory()->getOnHand(),
                'reserved' => $variant->getInventory()->getReserved(),
                'available' => $variant->getInventory()->getAvailable(),
            ],
        ], $product->getVariants()->toArray());

        return [
            'id' => $product->getId(),
            'slug' => $product->getSlug(),
            'brand' => $product->getBrand(),
            'barcode' => $product->getBarcode(),
            'packageQuantity' => $product->getPackageQuantity(),
            'dataSource' => $product->getDataSourceName() === null ? null : [
                'name' => $product->getDataSourceName(),
                'url' => $product->getDataSourceUrl(),
                'license' => $product->getDataLicense(),
                'licenseUrl' => $product->getDataLicenseUrl(),
            ],
            'active' => $product->isActive(),
            'featured' => $product->isFeatured(),
            'translations' => $translations,
            'categories' => $categories,
            'variants' => $variants,
            'updatedAt' => $product->getUpdatedAt()->format(DATE_ATOM),
        ];
    }
}
