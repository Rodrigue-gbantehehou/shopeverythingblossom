<?php

namespace App\Dto;

use OpenApi\Attributes as OA;
use Symfony\Component\Validator\Constraints as Assert;

#[OA\Schema(
    schema: 'SaveProductVariantInput',
    required: ['sku', 'options', 'priceMinor', 'currency', 'active'],
    properties: [
        new OA\Property(property: 'sku', type: 'string', maxLength: 80),
        new OA\Property(property: 'options', type: 'object', additionalProperties: new OA\AdditionalProperties(type: 'string', nullable: true)),
        new OA\Property(property: 'priceMinor', type: 'integer', minimum: 0),
        new OA\Property(property: 'currency', type: 'string', minLength: 3, maxLength: 3, pattern: '^[A-Z]{3}$'),
        new OA\Property(property: 'active', type: 'boolean'),
        new OA\Property(property: 'allowBackorder', type: 'boolean', default: false),
    ],
)]
final readonly class SaveProductVariantInput
{
    /** @param array<string, scalar|null> $options */
    public function __construct(
        #[Assert\NotBlank(normalizer: 'trim')]
        #[Assert\Length(max: 80)]
        #[Assert\Regex(pattern: '/^[A-Za-z0-9][A-Za-z0-9._-]*$/')]
        public string $sku,
        #[Assert\Type('array')]
        #[Assert\Count(max: 20)]
        public array $options,
        #[Assert\PositiveOrZero]
        public int $priceMinor,
        #[Assert\Regex(pattern: '/^[A-Z]{3}$/')]
        public string $currency,
        public bool $active,
        public bool $allowBackorder = false,
    ) {
    }
}
