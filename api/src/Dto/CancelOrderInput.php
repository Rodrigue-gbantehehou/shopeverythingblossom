<?php

namespace App\Dto;

use OpenApi\Attributes as OA;
use Symfony\Component\Validator\Constraints as Assert;

#[OA\Schema(schema: 'CancelOrderInput')]
final readonly class CancelOrderInput
{
    public function __construct(
        #[Assert\NotBlank(normalizer: 'trim')]
        #[Assert\Length(max: 300)]
        #[OA\Property(description: 'Kept for the store, never shown to the customer', type: 'string', maxLength: 300)]
        public string $reason,
        #[Assert\NotBlank]
        #[Assert\Length(max: 40)]
        #[OA\Property(description: 'Status that the administrator had on screen: refused if the order changed meanwhile', type: 'string', maxLength: 40)]
        public string $expectedStatus,
    ) {
    }
}
