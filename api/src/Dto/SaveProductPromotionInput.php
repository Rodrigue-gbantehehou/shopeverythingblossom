<?php

namespace App\Dto;

use OpenApi\Attributes as OA;
use Symfony\Component\Validator\Constraints as Assert;

#[OA\Schema(
    schema: 'SaveProductPromotionInput',
    required: ['variantId', 'discountType', 'discountValue', 'startsAt', 'endsAt', 'active'],
    properties: [
        new OA\Property(property: 'variantId', type: 'string', format: 'uuid'),
        new OA\Property(property: 'discountType', type: 'string', enum: ['percent', 'fixed']),
        new OA\Property(property: 'discountValue', type: 'integer', minimum: 1),
        new OA\Property(property: 'currency', type: 'string', nullable: true, minLength: 3, maxLength: 3),
        new OA\Property(property: 'startsAt', type: 'string', format: 'date-time', example: '2026-12-03T09:00:00+01:00'),
        new OA\Property(property: 'endsAt', type: 'string', format: 'date-time', example: '2026-12-04T09:00:00+01:00'),
        new OA\Property(property: 'active', type: 'boolean'),
    ],
)]
final readonly class SaveProductPromotionInput
{
    public function __construct(
        #[Assert\Regex(pattern: '/^[0-9a-fA-F]{8}-(?:[0-9a-fA-F]{4}-){3}[0-9a-fA-F]{12}$/')]
        public string $variantId,
        #[Assert\Choice(choices: ['percent', 'fixed'])]
        public string $discountType,
        #[Assert\Positive]
        public int $discountValue,
        #[Assert\Regex(pattern: '/^[A-Za-z]{3}$/')]
        public ?string $currency,
        #[Assert\Regex(pattern: '/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}(?:\.\d+)?(?:Z|[+-]\d{2}:\d{2})$/')]
        public string $startsAt,
        #[Assert\Regex(pattern: '/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}(?:\.\d+)?(?:Z|[+-]\d{2}:\d{2})$/')]
        public string $endsAt,
        public bool $active,
    ) {
    }
}
