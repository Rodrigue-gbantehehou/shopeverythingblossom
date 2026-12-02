<?php

namespace App\Dto;

use OpenApi\Attributes as OA;
use Symfony\Component\Validator\Constraints as Assert;

#[OA\Schema(
    schema: 'SaveSalesMarketInput',
    required: ['countryCode', 'currency', 'active'],
    properties: [
        new OA\Property(property: 'countryCode', type: 'string', minLength: 2, maxLength: 2, pattern: '^[A-Z]{2}$'),
        new OA\Property(property: 'currency', type: 'string', minLength: 3, maxLength: 3, pattern: '^[A-Z]{3}$'),
        new OA\Property(property: 'active', type: 'boolean'),
    ],
)]
final readonly class SaveSalesMarketInput
{
    public function __construct(
        #[Assert\Regex(pattern: '/^[A-Z]{2}$/')]
        public string $countryCode,
        #[Assert\Regex(pattern: '/^[A-Z]{3}$/')]
        public string $currency,
        public bool $active,
    ) {
    }
}
