<?php

namespace App\Dto;

use OpenApi\Attributes as OA;
use Symfony\Component\Validator\Constraints as Assert;

#[OA\Schema(
    schema: 'AdjustInventoryInput',
    required: ['quantityDelta', 'reason'],
    properties: [
        new OA\Property(property: 'quantityDelta', type: 'integer', minimum: -1000000, maximum: 1000000),
        new OA\Property(property: 'reason', type: 'string', enum: ['restock', 'correction', 'damage', 'return']),
        new OA\Property(property: 'reference', type: 'string', maxLength: 190, nullable: true),
    ],
)]
final readonly class AdjustInventoryInput
{
    public function __construct(
        #[Assert\NotEqualTo(0)]
        #[Assert\Range(min: -1000000, max: 1000000)]
        public int $quantityDelta,
        #[Assert\Choice(choices: ['restock', 'correction', 'damage', 'return'])]
        public string $reason,
        #[Assert\Length(max: 190)]
        public ?string $reference,
    ) {
    }
}
