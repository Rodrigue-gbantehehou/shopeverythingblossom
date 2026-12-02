<?php

namespace App\Dto;

use OpenApi\Attributes as OA;
use Symfony\Component\Validator\Constraints as Assert;

#[OA\Schema(schema: 'ApplyCartCouponInput', required: ['code'], properties: [new OA\Property(property: 'code', type: 'string', minLength: 1, maxLength: 80)])]
final readonly class ApplyCartCouponInput
{
    public function __construct(
        #[Assert\NotBlank]
        #[Assert\Length(max: 80)]
        public string $code,
    ) {
    }
}
