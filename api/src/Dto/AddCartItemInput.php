<?php

namespace App\Dto;

use OpenApi\Attributes as OA;
use Symfony\Component\Validator\Constraints as Assert;

#[OA\Schema(
    schema: 'AddCartItemInput',
    required: ['productId', 'quantity'],
    properties: [
        new OA\Property(property: 'productId', type: 'string', format: 'uuid'),
        new OA\Property(property: 'quantity', type: 'integer', minimum: 1),
    ],
)]
final readonly class AddCartItemInput
{
    public function __construct(
        #[Assert\NotBlank]
        #[Assert\Uuid]
        public string $productId,
        #[Assert\Positive]
        public int $quantity,
    ) {
    }
}
