<?php

namespace App\Service;

use App\Dto\CreateCategoryInput;
use App\Dto\UpdateCategoryInput;
use App\Entity\Category;
use App\Entity\CategoryTranslation;
use App\Exception\CatalogManagementException;
use App\Repository\CategoryRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

final class CategoryManagementService
{
    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly CategoryRepository $categories,
        #[Autowire('%kernel.project_dir%')] private readonly string $projectDir,
    ) {
    }

    /** @return array{items: list<array<string, mixed>>, total: int} */
    public function list(int $page, int $pageSize): array
    {
        return [
            'items' => array_map($this->serialize(...), $this->categories->findAdminPage($page, $pageSize)),
            'total' => $this->categories->countAll(),
        ];
    }

    /** @return array<string, mixed>|null */
    public function get(string $id): ?array
    {
        $category = $this->categories->findWithTranslations($id);
        return $category === null ? null : $this->serialize($category);
    }

    /** @return array<string, mixed> */
    public function create(CreateCategoryInput $input): array
    {
        if ($this->categories->findBySlug($input->slug) !== null) {
            throw new CatalogManagementException('category_slug_already_exists', 'This category slug already exists.', 409);
        }

        $category = new Category($input->slug);
        $category->setActive($input->active);
        $category->setImagePath($this->resolveImagePath($input->imagePath));
        $category->setParent($this->resolveParent($input->parentId));
        $this->applyTranslations($category, $input->translations);
        $this->entityManager->persist($category);
        $this->entityManager->flush();

        return $this->serialize($category);
    }

    /** @return array<string, mixed>|null */
    public function update(string $id, UpdateCategoryInput $input): ?array
    {
        $category = $this->categories->findWithTranslations($id);
        if ($category === null) {
            return null;
        }
        $existingSlug = $this->categories->findBySlug($input->slug);
        if ($existingSlug !== null && $existingSlug->getId() !== $category->getId()) {
            throw new CatalogManagementException('category_slug_already_exists', 'This category slug already exists.', 409);
        }

        $parent = $this->resolveParent($input->parentId);
        if ($parent !== null && $this->isDescendant($parent, $category)) {
            throw new CatalogManagementException('category_parent_cycle', 'A category cannot be nested under itself or one of its descendants.');
        }

        $category->setSlug($input->slug);
        $category->setActive($input->active);
        $category->setImagePath($this->resolveImagePath($input->imagePath));
        $category->setParent($parent);
        $this->applyTranslations($category, $input->translations);
        $this->entityManager->flush();

        return $this->serialize($category);
    }

    private function resolveParent(?string $parentId): ?Category
    {
        if ($parentId === null) {
            return null;
        }

        $parent = $this->categories->find(strtolower($parentId));
        if ($parent === null) {
            throw new CatalogManagementException('category_parent_not_found', 'The selected parent category does not exist.');
        }

        return $parent;
    }

    private function isDescendant(Category $candidate, Category $category): bool
    {
        $current = $candidate;
        while ($current !== null) {
            if ($current->getId() === $category->getId()) {
                return true;
            }
            $current = $current->getParent();
        }

        return false;
    }

    private function resolveImagePath(?string $imagePath): ?string
    {
        if ($imagePath === null || $imagePath === '') {
            return null;
        }

        if (!preg_match('#^/media/[a-f0-9]{32}\.(?:jpg|png|webp)$#D', $imagePath)
            || !is_file($this->projectDir . '/public' . $imagePath)) {
            throw new CatalogManagementException('invalid_category_image', 'The selected category image is unavailable.', 422, 'imagePath');
        }

        return $imagePath;
    }

    /** @param array<string, array<string, mixed>> $payload */
    private function applyTranslations(Category $category, array $payload): void
    {
        if (!array_key_exists('en', $payload)) {
            throw new CatalogManagementException('english_translation_required', 'An English category translation is required.', 422, 'translations.en');
        }

        foreach ($payload as $locale => $fields) {
            if (!in_array($locale, ['en', 'fr'], true) || !is_array($fields)) {
                throw new CatalogManagementException('invalid_category_translation', 'Translations must use the supported en or fr locales.', 422, 'translations');
            }
            $name = $fields['name'] ?? null;
            if (!is_string($name) || trim($name) === '' || iconv_strlen(trim($name), 'UTF-8') > 180) {
                throw new CatalogManagementException('invalid_category_translation', 'Each translation requires a name of at most 180 characters.', 422, sprintf('translations.%s.name', $locale));
            }
            foreach (['description' => null, 'seoTitle' => 180, 'seoDescription' => 320] as $field => $maxLength) {
                if (!array_key_exists($field, $fields) || $fields[$field] === null) {
                    continue;
                }
                if (!is_string($fields[$field]) || ($maxLength !== null && iconv_strlen($fields[$field], 'UTF-8') > $maxLength)) {
                    throw new CatalogManagementException('invalid_category_translation', sprintf('The translation field "%s" is invalid.', $field), 422, sprintf('translations.%s.%s', $locale, $field));
                }
            }
            $allowedFields = ['name', 'description', 'seoTitle', 'seoDescription'];
            if (array_diff(array_keys($fields), $allowedFields) !== []) {
                throw new CatalogManagementException('invalid_category_translation', 'A translation contains unsupported fields.', 422, sprintf('translations.%s', $locale));
            }
        }

        $byLocale = [];
        foreach ($category->getTranslations() as $translation) {
            $byLocale[$translation->getLocale()] = $translation;
        }
        foreach ($byLocale as $locale => $translation) {
            if (!array_key_exists($locale, $payload)) {
                $category->removeTranslation($translation);
            }
        }

        foreach ($payload as $locale => $fields) {
            $translation = $byLocale[$locale] ?? null;
            if ($translation === null) {
                $translation = new CategoryTranslation($locale, trim($fields['name']));
                $category->addTranslation($translation);
            } else {
                $translation->setName(trim($fields['name']));
            }
            $translation->setDescription($fields['description'] ?? null);
            $translation->setSeoTitle($fields['seoTitle'] ?? null);
            $translation->setSeoDescription($fields['seoDescription'] ?? null);
        }
    }

    /** @return array<string, mixed> */
    private function serialize(Category $category): array
    {
        $translations = [];
        foreach ($category->getTranslations() as $translation) {
            $translations[$translation->getLocale()] = [
                'name' => $translation->getName(),
                'description' => $translation->getDescription(),
                'seoTitle' => $translation->getSeoTitle(),
                'seoDescription' => $translation->getSeoDescription(),
            ];
        }
        ksort($translations);

        return [
            'id' => $category->getId(),
            'slug' => $category->getSlug(),
            'imagePath' => $category->getImagePath(),
            'active' => $category->isActive(),
            'parentId' => $category->getParent()?->getId(),
            'translations' => $translations,
        ];
    }
}
