<?php

namespace App\Dto;

use OpenApi\Attributes as OA;
use Symfony\Component\Validator\Constraints as Assert;

#[OA\Schema(
    schema: 'UpdateCartItemInput',
    required: ['quantity'],
    properties: [new OA\Property(property: 'quantity', type: 'integer', minimum: 1)],
)]
final readonly class UpdateCartItemInput
{
    public function __construct(
        #[Assert\Positive]
        public int $quantity,
    ) {
    }
}
