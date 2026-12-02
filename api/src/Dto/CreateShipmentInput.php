<?php

namespace App\Dto;

use OpenApi\Attributes as OA;
use Symfony\Component\Validator\Constraints as Assert;

#[OA\Schema(schema: 'CreateShipmentInput')]
final readonly class CreateShipmentInput
{
    public function __construct(
        #[Assert\NotBlank]
        #[Assert\Length(max: 80)]
        #[OA\Property(type: 'string', maxLength: 80)]
        public string $methodCode,
        #[Assert\PositiveOrZero]
        #[OA\Property(type: 'integer', minimum: 0)]
        public int $costMinor,
        #[Assert\Regex('/^[A-Z]{3}$/')]
        #[OA\Property(type: 'string', pattern: '^[A-Z]{3}$', example: 'XOF')]
        public string $currency,
    ) {
    }
}
