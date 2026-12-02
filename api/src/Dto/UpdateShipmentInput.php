<?php

namespace App\Dto;

use OpenApi\Attributes as OA;
use Symfony\Component\Validator\Constraints as Assert;

#[OA\Schema(schema: 'UpdateShipmentInput')]
final readonly class UpdateShipmentInput
{
    public function __construct(
        #[Assert\Choice(choices: ['pending', 'shipped', 'delivered'])]
        #[OA\Property(type: 'string', enum: ['pending', 'shipped', 'delivered'])]
        public string $status,
        #[Assert\Length(max: 120)]
        #[OA\Property(type: 'string', maxLength: 120, nullable: true)]
        public ?string $carrier = null,
        #[Assert\Length(max: 160)]
        #[OA\Property(type: 'string', maxLength: 160, nullable: true)]
        public ?string $trackingNumber = null,
    ) {
    }
}
