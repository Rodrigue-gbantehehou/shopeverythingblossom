<?php

namespace App\Dto;

use OpenApi\Attributes as OA;
use Symfony\Component\Validator\Constraints as Assert;

#[OA\Schema(
    schema: 'SaveMarketPriceInput',
    required: ['amountMinor'],
    properties: [new OA\Property(property: 'amountMinor', type: 'integer', minimum: 0)],
)]
final readonly class SaveMarketPriceInput
{
    public function __construct(
        #[Assert\PositiveOrZero]
        public int $amountMinor,
    ) {
    }
}
