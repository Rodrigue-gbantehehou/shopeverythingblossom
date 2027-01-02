<?php

namespace App\Dto;

use OpenApi\Attributes as OA;
use Symfony\Component\Validator\Constraints as Assert;

#[OA\Schema(
    schema: 'SaveProductInput',
    required: ['slug', 'active', 'featured', 'categoryIds', 'translations', 'priceMinor', 'promotionPriceMinor', 'stockQuantity'],
    properties: [
        new OA\Property(property: 'slug', type: 'string', maxLength: 180, pattern: '^[a-z0-9]+(?:-[a-z0-9]+)*$'),
        new OA\Property(property: 'active', type: 'boolean'),
        new OA\Property(property: 'featured', type: 'boolean'),
        new OA\Property(property: 'brand', type: 'string', maxLength: 180, nullable: true),
        new OA\Property(property: 'barcode', type: 'string', maxLength: 32, nullable: true),
        new OA\Property(property: 'packageQuantity', type: 'string', maxLength: 80, nullable: true),
        new OA\Property(property: 'priceMinor', type: 'integer', nullable: true, minimum: 0, description: 'Sale price in XOF minor units; null means the product is not currently for sale.'),
        new OA\Property(property: 'promotionPriceMinor', type: 'integer', nullable: true, minimum: 0, description: 'Optional promotional unit price in XOF minor units.'),
        new OA\Property(property: 'priceNgnMinor', type: 'integer', nullable: true, minimum: 100, multipleOf: 100, description: 'Optional fixed unit price in kobo, whole naira only; null means converted at the daily rate.'),
        new OA\Property(property: 'priceGhsMinor', type: 'integer', nullable: true, minimum: 1, description: 'Optional fixed unit price in pesewas. Saved only: no payment from Ghana exists yet.'),
        new OA\Property(property: 'stockQuantity', type: 'integer', minimum: 0),
        new OA\Property(property: 'imagePath', type: 'string', nullable: true, maxLength: 255, pattern: '^/media/[a-f0-9]{32}\\.(jpg|png|webp)$', description: 'Optional path of an uploaded image from the managed media library.'),
        new OA\Property(property: 'removeImage', type: 'boolean', description: 'Remove the current managed image when true. Omit or use false to preserve it.'),
        new OA\Property(property: 'categoryIds', type: 'array', maxItems: 100, items: new OA\Items(type: 'string', format: 'uuid')),
        new OA\Property(property: 'translations', type: 'object', required: ['en'], properties: [
            new OA\Property(property: 'en', type: 'object', required: ['name'], properties: [
                new OA\Property(property: 'name', type: 'string', maxLength: 180),
                new OA\Property(property: 'description', type: 'string', nullable: true),
                new OA\Property(property: 'seoTitle', type: 'string', maxLength: 180, nullable: true),
                new OA\Property(property: 'seoDescription', type: 'string', maxLength: 320, nullable: true),
            ]),
            new OA\Property(property: 'fr', type: 'object', properties: [
                new OA\Property(property: 'name', type: 'string', maxLength: 180),
                new OA\Property(property: 'description', type: 'string', nullable: true),
                new OA\Property(property: 'seoTitle', type: 'string', maxLength: 180, nullable: true),
                new OA\Property(property: 'seoDescription', type: 'string', maxLength: 320, nullable: true),
            ]),
        ]),
    ],
)]
final readonly class SaveProductInput
{
    /** @param list<string> $categoryIds @param array<string, array<string, mixed>> $translations */
    public function __construct(
        #[Assert\NotBlank(normalizer: 'trim')]
        #[Assert\Length(max: 180)]
        #[Assert\Regex(pattern: '/^[a-z0-9]+(?:-[a-z0-9]+)*$/')]
        public string $slug,
        public bool $active,
        public bool $featured,
        #[Assert\All([new Assert\Uuid])]
        #[Assert\Count(max: 100)]
        public array $categoryIds,
        #[Assert\Type('array')]
        #[Assert\Count(min: 1, max: 2)]
        public array $translations,
        public ?string $imagePath = null,
        public bool $removeImage = false,
        #[Assert\Length(max: 180)]
        public ?string $brand = null,
        #[Assert\Length(max: 32)]
        public ?string $barcode = null,
        #[Assert\Length(max: 80)]
        public ?string $packageQuantity = null,
        #[Assert\PositiveOrZero]
        public ?int $priceMinor = null,
        #[Assert\PositiveOrZero]
        public ?int $promotionPriceMinor = null,
        #[Assert\PositiveOrZero]
        public int $stockQuantity = 0,
        #[Assert\Range(min: 100, max: 1_000_000_000)]
        #[Assert\DivisibleBy(100)]
        public ?int $priceNgnMinor = null,
        #[Assert\Range(min: 1, max: 1_000_000_000)]
        public ?int $priceGhsMinor = null,
    ) {
    }
}
