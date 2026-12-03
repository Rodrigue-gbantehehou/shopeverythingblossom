<?php

namespace App\Service;

use App\Entity\Product;
use App\Entity\ProductImage;
use App\Entity\ProductVariant;
use App\Entity\Category;
use App\Entity\SalesMarket;
use App\Entity\ProductVariantMarketPrice;
use App\Repository\CategoryRepository;
use App\Repository\CategoryTranslationRepository;
use App\Repository\ProductImageRepository;
use App\Repository\ProductImageTranslationRepository;
use App\Repository\ProductRepository;
use App\Repository\ProductTranslationRepository;
use App\Repository\ProductVariantRepository;
use App\Repository\ProductVariantMarketPriceRepository;

final class ProductCatalogService
{
    public function __construct(
        private readonly ProductRepository $products,
        private readonly ProductTranslationRepository $translations,
        private readonly ProductVariantRepository $variants,
        private readonly ProductImageRepository $images,
        private readonly ProductImageTranslationRepository $imageTranslations,
        private readonly CategoryRepository $categories,
        private readonly CategoryTranslationRepository $categoryTranslations,
        private readonly ProductVariantMarketPriceRepository $marketPrices,
        private readonly ProductPromotionPricingService $promotionPricing,
    ) {
    }

    /** @return array{items: list<array<string, mixed>>, total: int} */
    /** @param array{q?: string, category?: string, brand?: string, inStock?: bool} $filters */
    public function list(int $page, int $pageSize, string $locale, ?SalesMarket $market = null, array $filters = []): array
    {
        $products = $this->products->findActivePage($page, $pageSize, $locale, $filters, $market?->getId());
        $ids = array_map(static fn (Product $product): string => $product->getId(), $products);
        $translations = $this->translations->findForProducts($ids, array_values(array_unique([$locale, 'en'])));
        $variants = $this->groupVariants($this->variants->findActiveForProducts($ids));
        $pricesByVariant = $market === null ? [] : $this->indexPrices($this->marketPrices->findForVariantsAndMarket(array_map(static fn (\App\Entity\ProductVariant $variant): string => $variant->getId(), array_merge(...array_values($variants ?: [[]]))), $market));
        if ($market !== null) {
            $variants = $this->filterVariantsByMarketPrice($variants, $pricesByVariant);
        }
        $promotionByVariant = $this->promotionPricing->findActive(array_merge([], ...array_values($variants)));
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

        return [
            'items' => array_map(fn (Product $product): array => $this->serialize($product, $translations, $variants, $images, $imageTranslations, $categories, $categoryTranslations, $locale, $market, $pricesByVariant, $promotionByVariant), $products),
            'total' => $this->products->countActive($filters, $locale, $market?->getId()),
        ];
    }

    /** @return list<string> */
    public function brands(): array
    {
        return $this->products->findActiveBrands();
    }

    /** @return array<string, mixed>|null */
    public function get(string $id, string $locale, ?SalesMarket $market = null): ?array
    {
        $product = $this->products->findActiveById($id);
        if ($product === null) {
            return null;
        }

        $translations = $this->translations->findForProducts([$id], array_values(array_unique([$locale, 'en'])));
        $variants = $this->groupVariants($this->variants->findActiveForProducts([$id]));
        $allVariants = $variants[$id] ?? [];
        $pricesByVariant = $market === null ? [] : $this->indexPrices($this->marketPrices->findForVariantsAndMarket(array_map(static fn (\App\Entity\ProductVariant $variant): string => $variant->getId(), $allVariants), $market));
        if ($market !== null) {
            $variants = $this->filterVariantsByMarketPrice($variants, $pricesByVariant);
        }
        $promotionByVariant = $this->promotionPricing->findActive($variants[$id] ?? []);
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

        return $this->serialize($product, $translations, $variants, $images, $imageTranslations, $categories, $categoryTranslations, $locale, $market, $pricesByVariant, $promotionByVariant);
    }

    /** @param array<string, \App\Entity\ProductTranslation> $translations
     * @param array<string, list<ProductVariant>> $variants
     * @param array<string, list<ProductImage>> $images
     * @param array<string, \App\Entity\ProductImageTranslation> $imageTranslations
     * @param array<string, list<Category>> $categories
     * @param array<string, \App\Entity\CategoryTranslation> $categoryTranslations
     * @return array<string, mixed>
     */
    private function serialize(Product $product, array $translations, array $variants, array $images, array $imageTranslations, array $categories, array $categoryTranslations, string $locale, ?SalesMarket $market = null, array $pricesByVariant = [], array $promotionByVariant = []): array
    {
        $productKey = (string) $product->getId();
        $translation = $translations[$productKey . ':' . $locale]
            ?? $translations[$productKey . ':en']
            ?? null;
        $productVariants = $variants[$productKey] ?? [];
        $productImages = $images[$productKey] ?? [];
        $pricesFrom = [];
        foreach ($productVariants as $variant) {
            $price = $pricesByVariant[$variant->getId()] ?? null;
            $regularAmount = $price?->getAmountMinor() ?? $variant->getPriceMinor();
            $currency = $market?->getCurrency() ?? $variant->getCurrency();
            $priced = $this->promotionPricing->apply($promotionByVariant[$variant->getId()] ?? null, $regularAmount, $currency);
            if (!isset($pricesFrom[$currency]) || $priced['amountMinor'] < $pricesFrom[$currency]['amountMinor']) {
                $pricesFrom[$currency] = ['amountMinor' => $priced['amountMinor'], 'regularAmountMinor' => $regularAmount, 'currency' => $currency, 'promotion' => $priced['promotion']];
            }
        }

        return [
            'id' => $productKey,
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
            'name' => $translation?->getName(),
            'description' => $translation?->getDescription(),
            'contentLocale' => $translation?->getLocale(),
            'pricesFrom' => $pricesFrom,
            'categories' => array_map(function (Category $category) use ($locale, $categoryTranslations): array {
                $translation = $categoryTranslations[$category->getId() . ':' . $locale]
                    ?? $categoryTranslations[$category->getId() . ':en']
                    ?? null;
                return [
                    'id' => $category->getId(),
                    'slug' => $category->getSlug(),
                    'name' => $translation?->getName(),
                    'contentLocale' => $translation?->getLocale(),
                ];
            }, $categories[(string) $product->getId()] ?? []),
            'inStock' => $this->hasAvailableStock($productVariants),
            'variants' => array_map(function (ProductVariant $variant) use ($pricesByVariant, $market, $promotionByVariant): array {
                $regularAmount = ($pricesByVariant[$variant->getId()] ?? null)?->getAmountMinor() ?? $variant->getPriceMinor();
                $currency = $market?->getCurrency() ?? $variant->getCurrency();
                $priced = $this->promotionPricing->apply($promotionByVariant[$variant->getId()] ?? null, $regularAmount, $currency);
                return [
                'id' => $variant->getId(),
                'sku' => $variant->getSku(),
                'options' => $variant->getOptions(),
                'price' => ['amountMinor' => $priced['amountMinor'], 'currency' => $currency],
                'regularPrice' => ['amountMinor' => $regularAmount, 'currency' => $currency],
                'promotion' => $priced['promotion'],
                'available' => ($variant->getInventory()?->getAvailable() ?? 0) > 0,
                'allowBackorder' => $variant->isBackorderAllowed(),
            ]; }, $productVariants),
            'images' => array_map(function (ProductImage $image) use ($locale, $imageTranslations): array {
                $imageTranslation = $imageTranslations[$image->getId() . ':' . $locale]
                    ?? $imageTranslations[$image->getId() . ':en']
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
            }, $productImages),
            'featured' => $product->isFeatured(),
        ];
    }

    /** @param list<ProductVariantMarketPrice> $prices @return array<string, ProductVariantMarketPrice> */
    private function indexPrices(array $prices): array
    {
        $indexed = [];
        foreach ($prices as $price) { $indexed[$price->getVariant()->getId()] = $price; }
        return $indexed;
    }

    /** @param array<string, list<ProductVariant>> $variants @param array<string, ProductVariantMarketPrice> $prices @return array<string, list<ProductVariant>> */
    private function filterVariantsByMarketPrice(array $variants, array $prices): array
    {
        foreach ($variants as $productId => $productVariants) {
            $variants[$productId] = array_values(array_filter($productVariants, static fn (ProductVariant $variant): bool => isset($prices[$variant->getId()])));
        }
        return $variants;
    }

    /** @param list<ProductVariant> $variants */
    private function hasAvailableStock(array $variants): bool
    {
        foreach ($variants as $variant) {
            if (($variant->getInventory()?->getAvailable() ?? 0) > 0) {
                return true;
            }
        }
        return false;
    }

    /** @param list<ProductVariant> $variants @return array<string, list<ProductVariant>> */
    private function groupVariants(array $variants): array
    {
        $grouped = [];
        foreach ($variants as $variant) {
            $grouped[$variant->getProduct()->getId()][] = $variant;
        }
        return $grouped;
    }

    /** @param list<ProductImage> $images @return array<string, list<ProductImage>> */
    private function groupImages(array $images): array
    {
        $grouped = [];
        foreach ($images as $image) {
            $grouped[$image->getProduct()->getId()][] = $image;
        }
        return $grouped;
    }

    /** @param array<string, list<ProductImage>> $images @return array<string, ProductImage> */
    private function flattenImages(array $images): array
    {
        $flattened = [];
        foreach ($images as $productImages) {
            foreach ($productImages as $image) {
                $flattened[$image->getId()] = $image;
            }
        }
        return $flattened;
    }

    /** @param list<Category> $categories @return array<string, list<Category>> */
    private function groupCategories(array $categories): array
    {
        $grouped = [];
        foreach ($categories as $category) {
            foreach ($category->getProducts() as $product) {
                $grouped[$product->getId()][] = $category;
            }
        }
        return $grouped;
    }

    /** @param array<string, list<Category>> $categories @return array<string, Category> */
    private function flattenCategories(array $categories): array
    {
        $flattened = [];
        foreach ($categories as $productCategories) {
            foreach ($productCategories as $category) {
                $flattened[$category->getId()] = $category;
            }
        }
        return $flattened;
    }
}
