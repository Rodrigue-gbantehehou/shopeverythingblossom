<?php

namespace App\Dto;

use OpenApi\Attributes as OA;
use Symfony\Component\Validator\Constraints as Assert;

#[OA\Schema(
    schema: 'UpdateCategoryInput',
    required: ['slug', 'active', 'parentId', 'translations'],
    properties: [
        new OA\Property(property: 'slug', type: 'string', maxLength: 180, pattern: '^[a-z0-9]+(?:-[a-z0-9]+)*$'),
        new OA\Property(property: 'active', type: 'boolean'),
        new OA\Property(property: 'imagePath', type: 'string', nullable: true, maxLength: 255, pattern: '^/media/[a-f0-9]{32}\\.(jpg|png|webp)$'),
        new OA\Property(property: 'parentId', type: 'string', format: 'uuid', nullable: true),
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
final readonly class UpdateCategoryInput
{
    /** @param array<string, array<string, mixed>> $translations */
    public function __construct(
        #[Assert\NotBlank(normalizer: 'trim')]
        #[Assert\Length(max: 180)]
        #[Assert\Regex(pattern: '/^[a-z0-9]+(?:-[a-z0-9]+)*$/')]
        public string $slug,
        public bool $active,
        #[Assert\Uuid]
        public ?string $parentId,
        #[Assert\Type('array')]
        #[Assert\Count(min: 1, max: 2)]
        public array $translations,
        #[Assert\Length(max: 255)]
        #[Assert\Regex(pattern: '#^/media/[a-f0-9]{32}\.(?:jpg|png|webp)$#D')]
        public ?string $imagePath = null,
    ) {
    }
}
