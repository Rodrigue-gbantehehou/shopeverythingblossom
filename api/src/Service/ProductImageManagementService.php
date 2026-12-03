<?php

namespace App\Service;

use App\Entity\Product;
use App\Entity\ProductImage;
use App\Entity\ProductImageTranslation;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

final class ProductImageManagementService
{
    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        #[Autowire('%kernel.project_dir%')]
        private readonly string $projectDir,
    ) {
    }

    /** @return list<array<string, mixed>>|null */
    public function list(string $productId): ?array
    {
        $product = $this->entityManager->find(Product::class, $productId);
        if (!$product instanceof Product) {
            return null;
        }

        $images = $product->getImages()->toArray();
        usort($images, static fn (ProductImage $a, ProductImage $b): int => [$a->getPosition(), $a->getId()] <=> [$b->getPosition(), $b->getId()]);

        return array_map($this->serialize(...), $images);
    }

    /** @param array<string, mixed> $payload @return array<string, mixed>|null */
    public function create(string $productId, array $payload): ?array
    {
        $product = $this->entityManager->find(Product::class, $productId);
        if (!$product instanceof Product) {
            return null;
        }
        if (!$this->valid($payload) || !$this->validPath($payload['path'])) {
            throw new \InvalidArgumentException('Image payload or local media reference is invalid.');
        }

        $image = new ProductImage($payload['path'], $payload['position'], $payload['cover']);
        $this->apply($image, $payload);
        $this->ensureSingleCover($product, $image);
        $product->addImage($image);
        $this->entityManager->persist($image);
        $this->entityManager->flush();

        return $this->serialize($image);
    }

    /** @param array<string, mixed> $payload @return array<string, mixed>|null */
    public function update(string $id, array $payload): ?array
    {
        $image = $this->entityManager->find(ProductImage::class, $id);
        if (!$image instanceof ProductImage) {
            return null;
        }
        if (!$this->valid($payload) || !$this->validPath($payload['path'])) {
            throw new \InvalidArgumentException('Image payload or local media reference is invalid.');
        }

        $this->apply($image, $payload);
        $this->ensureSingleCover($image->getProduct(), $image);
        $this->entityManager->flush();

        return $this->serialize($image);
    }

    public function delete(string $id): bool
    {
        $image = $this->entityManager->find(ProductImage::class, $id);
        if (!$image instanceof ProductImage) {
            return false;
        }
        $image->getProduct()->removeImage($image);
        $this->entityManager->remove($image);
        $this->entityManager->flush();

        return true;
    }

    /** @param array<string, mixed> $payload */
    private function valid(array $payload): bool
    {
        if (!is_string($payload['path'] ?? null) || !is_int($payload['position'] ?? null) || $payload['position'] < 0 || !is_bool($payload['cover'] ?? null)) {
            return false;
        }
        foreach (['sourceAttribution' => 255, 'sourceUrl' => 500, 'license' => 80, 'licenseUrl' => 500] as $key => $max) {
            if (isset($payload[$key]) && (!is_string($payload[$key]) || mb_strlen($payload[$key]) > $max)) {
                return false;
            }
        }
        foreach (['sourceUrl', 'licenseUrl'] as $key) {
            if (isset($payload[$key]) && (!filter_var($payload[$key], FILTER_VALIDATE_URL) || !in_array(strtolower((string) parse_url($payload[$key], PHP_URL_SCHEME)), ['http', 'https'], true))) {
                return false;
            }
        }
        if (!is_array($payload['translations'] ?? null) || !isset($payload['translations']['en']) || array_diff(array_keys($payload['translations']), ['en', 'fr']) !== []) {
            return false;
        }
        foreach ($payload['translations'] as $translation) {
            if (!is_array($translation) || !is_string($translation['altText'] ?? null) || trim($translation['altText']) === '' || mb_strlen($translation['altText']) > 250 || array_diff(array_keys($translation), ['altText']) !== []) {
                return false;
            }
        }

        return true;
    }

    private function validPath(string $path): bool
    {
        return preg_match('#^/media/[a-f0-9]{32}\.(?:jpg|png|webp)$#', $path) === 1
            && is_file($this->projectDir . '/public' . $path);
    }

    private function ensureSingleCover(Product $product, ProductImage $selected): void
    {
        if (!$selected->isCover()) {
            return;
        }
        foreach ($product->getImages() as $image) {
            if ($image !== $selected && $image->isCover()) {
                $image->setCover(false);
            }
        }
    }

    /** @param array<string, mixed> $payload */
    private function apply(ProductImage $image, array $payload): void
    {
        $image->setPath($payload['path'])
            ->setPosition($payload['position'])
            ->setCover($payload['cover'])
            ->setSourceAttribution($payload['sourceAttribution'] ?? null)
            ->setSourceUrl($payload['sourceUrl'] ?? null)
            ->setLicense($payload['license'] ?? null)
            ->setLicenseUrl($payload['licenseUrl'] ?? null);

        $existing = [];
        foreach ($image->getTranslations() as $translation) {
            $existing[$translation->getLocale()] = $translation;
        }
        foreach ($existing as $locale => $translation) {
            if (!isset($payload['translations'][$locale])) {
                $image->getTranslations()->removeElement($translation);
            }
        }
        foreach ($payload['translations'] as $locale => $fields) {
            $translation = $existing[$locale] ?? new ProductImageTranslation($locale, trim($fields['altText']));
            $translation->setAltText(trim($fields['altText']));
            $image->addTranslation($translation);
        }
    }

    /** @return array<string, mixed> */
    private function serialize(ProductImage $image): array
    {
        $translations = [];
        foreach ($image->getTranslations() as $translation) {
            $translations[$translation->getLocale()] = ['altText' => $translation->getAltText()];
        }
        ksort($translations);

        return [
            'id' => $image->getId(),
            'productId' => $image->getProduct()->getId(),
            'path' => $image->getPath(),
            'position' => $image->getPosition(),
            'cover' => $image->isCover(),
            'sourceAttribution' => $image->getSourceAttribution(),
            'sourceUrl' => $image->getSourceUrl(),
            'license' => $image->getLicense(),
            'licenseUrl' => $image->getLicenseUrl(),
            'translations' => $translations,
        ];
    }
}
