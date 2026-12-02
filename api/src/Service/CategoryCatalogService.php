<?php

namespace App\Service;

use App\Entity\Category;
use App\Repository\CategoryRepository;
use App\Repository\CategoryTranslationRepository;

final class CategoryCatalogService
{
    public function __construct(
        private readonly CategoryRepository $categories,
        private readonly CategoryTranslationRepository $translations,
    ) {
    }

    /** @return array{items: list<array<string, mixed>>, total: int} */
    public function list(int $page, int $pageSize, string $locale): array
    {
        $categories = $this->categories->findActivePage($page, $pageSize);
        $ids = array_map(static fn (Category $category): string => $category->getId(), $categories);
        $translations = $this->translations->findForCategories($ids, array_values(array_unique([$locale, 'en'])));

        return [
            'items' => array_map(static function (Category $category) use ($translations, $locale): array {
                $key = $category->getId();
                $translation = $translations[$key . ':' . $locale] ?? $translations[$key . ':en'] ?? null;

                return [
                    'id' => $key,
                    'slug' => $category->getSlug(),
                    'imagePath' => $category->getImagePath(),
                    'name' => $translation?->getName(),
                    'description' => $translation?->getDescription(),
                    'contentLocale' => $translation?->getLocale(),
                    'parentId' => $category->getParent()?->getId(),
                ];
            }, $categories),
            'total' => $this->categories->countActive(),
        ];
    }
}
