<?php

namespace App\Service;

use App\Entity\Category;
use App\Entity\Product;
use App\Entity\ProductImage;
use App\Entity\ProductReview;
use Doctrine\ORM\EntityManagerInterface;
use App\Repository\CategoryRepository;
use App\Repository\CategoryTranslationRepository;
use App\Repository\ProductImageRepository;
use App\Repository\ProductImageTranslationRepository;
use App\Repository\ProductRepository;
use App\Repository\ProductTranslationRepository;

final class ProductCatalogService
{
    public function __construct(
        private readonly ProductRepository $products,
        private readonly ProductTranslationRepository $translations,
        private readonly ProductImageRepository $images,
        private readonly ProductImageTranslationRepository $imageTranslations,
        private readonly CategoryRepository $categories,
        private readonly CategoryTranslationRepository $categoryTranslations,
        private readonly EntityManagerInterface $entityManager,
    ) {
    }

    /** @param array{q?: string, category?: string, brand?: string, inStock?: bool} $filters
     *  @return array{items: list<array<string, mixed>>, total: int}
     */
    public function list(int $page, int $pageSize, string $locale, array $filters = []): array
    {
        $products = $this->products->findActivePage($page, $pageSize, $locale, $filters);
        $ids = array_map(static fn (Product $product): string => $product->getId(), $products);
        $translations = $this->translations->findForProducts($ids, array_values(array_unique([$locale, 'en'])));
        $images = $this->groupImages($this->images->findForProducts($ids));
        $imageTranslations = $this->imageTranslations->findForImages(
            array_keys($this->flattenImages($images)),
            array_values(array_unique([$locale, 'en'])),
        );
        $categories = $this->groupCategories($this->categories->findForProducts($ids));
        $categoryTranslations = $this->categoryTranslations->findForCategories(
            array_keys($this->flattenCategories($categories)),
            array_values(array_unique([$locale, 'en'])),
        );
        $ratings = $this->ratingSummaries($ids);

        return [
            'items' => array_map(fn (Product $product): array => $this->serialize($product, $translations, $images, $imageTranslations, $categories, $categoryTranslations, $locale, $ratings), $products),
            'total' => $this->products->countActive($filters, $locale),
        ];
    }

    /** @return list<string> */
    public function brands(): array
    {
        return $this->products->findActiveBrands();
    }

    /** @return array<string, mixed>|null */
    public function get(string $id, string $locale): ?array
    {
        $product = $this->products->findActiveById($id);
        if ($product === null) return null;

        $translations = $this->translations->findForProducts([$id], array_values(array_unique([$locale, 'en'])));
        $images = $this->groupImages($this->images->findForProducts([$id]));
        $imageTranslations = $this->imageTranslations->findForImages(
            array_keys($this->flattenImages($images)),
            array_values(array_unique([$locale, 'en'])),
        );
        $categories = $this->groupCategories($this->categories->findForProducts([$id]));
        $categoryTranslations = $this->categoryTranslations->findForCategories(
            array_keys($this->flattenCategories($categories)),
            array_values(array_unique([$locale, 'en'])),
        );

        return $this->serialize($product, $translations, $images, $imageTranslations, $categories, $categoryTranslations, $locale, $this->ratingSummaries([$id]));
    }

    /**
     * Average rating and count of approved reviews, in one query for the whole page.
     * @param list<string> $productIds
     * @return array<string, array{average: float, count: int}>
     */
    private function ratingSummaries(array $productIds): array
    {
        if ($productIds === []) return [];
        $rows = $this->entityManager->createQueryBuilder()
            ->select('IDENTITY(review.product) AS productId', 'AVG(review.rating) AS average', 'COUNT(review.id) AS total')
            ->from(ProductReview::class, 'review')
            ->andWhere('review.product IN (:ids)')
            ->andWhere('review.status = :status')
            ->setParameter('ids', $productIds)
            ->setParameter('status', 'approved')
            ->groupBy('review.product')
            ->getQuery()
            ->getArrayResult();
        $summaries = [];
        foreach ($rows as $row) {
            $summaries[(string) $row['productId']] = ['average' => round((float) $row['average'], 1), 'count' => (int) $row['total']];
        }

        return $summaries;
    }

    /** @param array<string, \App\Entity\ProductTranslation> $translations
     *  @param array<string, list<ProductImage>> $images
     *  @param array<string, \App\Entity\ProductImageTranslation> $imageTranslations
     *  @param array<string, list<Category>> $categories
     *  @param array<string, \App\Entity\CategoryTranslation> $categoryTranslations
     *  @return array<string, mixed>
     */
    private function serialize(Product $product, array $translations, array $images, array $imageTranslations, array $categories, array $categoryTranslations, string $locale, array $ratings = []): array
    {
        $productKey = $product->getId();
        $translation = $translations[$productKey.':'.$locale] ?? $translations[$productKey.':en'] ?? null;
        $priceMinor = $product->getPriceMinor();
        $promotionPriceMinor = $product->getPromotionPriceMinor();

        return [
            'id' => $productKey,
            'slug' => $this->publicSlug($product),
            'brand' => $product->getBrand(),
            'packageQuantity' => $product->getPackageQuantity(),
            'dataSource' => $product->getDataSourceName() === null ? null : [
                'name' => $product->getDataSourceName(),
                'url' => $product->getDataSourceUrl(),
                'license' => $product->getDataLicense(),
                'licenseUrl' => $product->getDataLicenseUrl(),
            ],
            'name' => $translation?->getName(),
            'description' => $translation?->getDescription(),
            'seoTitle' => $translation?->getSeoTitle(),
            'seoDescription' => $translation?->getSeoDescription(),
            'contentLocale' => $translation?->getLocale(),
            'price' => $priceMinor === null ? null : ['amountMinor' => $priceMinor, 'currency' => 'XOF'],
            'promotionPrice' => $promotionPriceMinor === null ? null : ['amountMinor' => $promotionPriceMinor, 'currency' => 'XOF'],
            'stockQuantity' => $product->getStockQuantity(),
            'inStock' => $product->getStockQuantity() > 0,
            'categories' => array_map(function (Category $category) use ($locale, $categoryTranslations): array {
                $categoryTranslation = $categoryTranslations[$category->getId().':'.$locale]
                    ?? $categoryTranslations[$category->getId().':en']
                    ?? null;
                return [
                    'id' => $category->getId(),
                    'slug' => $category->getSlug(),
                    'name' => $categoryTranslation?->getName(),
                    'contentLocale' => $categoryTranslation?->getLocale(),
                ];
            }, $categories[$productKey] ?? []),
            'images' => array_map(function (ProductImage $image) use ($locale, $imageTranslations): array {
                $imageTranslation = $imageTranslations[$image->getId().':'.$locale]
                    ?? $imageTranslations[$image->getId().':en']
                    ?? null;
                return [
                    'id' => $image->getId(),
                    'path' => $image->getPath(),
                    'position' => $image->getPosition(),
                    'cover' => $image->isCover(),
                    'altText' => $imageTranslation?->getAltText(),
                    'attribution' => $image->getSourceAttribution(),
                    'sourceUrl' => $image->getSourceUrl(),
                    'license' => $image->getLicense(),
                    'licenseUrl' => $image->getLicenseUrl(),
                ];
            }, $images[$productKey] ?? []),
            'featured' => $product->isFeatured(),
            'rating' => isset($ratings[$product->getId()]) ? $ratings[$product->getId()] : null,
        ];
    }

    /** Keep imported product identifiers such as GTINs out of public canonical URLs. */
    private function publicSlug(Product $product): string
    {
        $slug = $product->getSlug();
        $barcode = $product->getBarcode();
        $identifierSuffix = $barcode === null ? '' : '-'.$barcode;

        return $identifierSuffix !== '' && str_ends_with($slug, $identifierSuffix)
            ? substr($slug, 0, -strlen($identifierSuffix))
            : $slug;
    }

    /** @param list<ProductImage> $images @return array<string, list<ProductImage>> */
    private function groupImages(array $images): array
    {
        $grouped = [];
        foreach ($images as $image) $grouped[$image->getProduct()->getId()][] = $image;
        return $grouped;
    }

    /** @param array<string, list<ProductImage>> $images @return array<string, ProductImage> */
    private function flattenImages(array $images): array
    {
        $flat = [];
        foreach ($images as $group) foreach ($group as $image) $flat[$image->getId()] = $image;
        return $flat;
    }

    /** @param list<Category> $categories @return array<string, list<Category>> */
    private function groupCategories(array $categories): array
    {
        $grouped = [];
        foreach ($categories as $category) foreach ($category->getProducts() as $product) $grouped[$product->getId()][] = $category;
        return $grouped;
    }

    /** @param array<string, list<Category>> $categories @return array<string, Category> */
    private function flattenCategories(array $categories): array
    {
        $flat = [];
        foreach ($categories as $group) foreach ($group as $category) $flat[$category->getId()] = $category;
        return $flat;
    }
}
