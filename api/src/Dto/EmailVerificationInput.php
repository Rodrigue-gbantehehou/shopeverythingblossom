<?php

namespace App\Dto;

use OpenApi\Attributes as OA;
use Symfony\Component\Validator\Constraints as Assert;

#[OA\Schema(
    schema: 'EmailVerificationInput',
    required: ['token'],
    properties: [new OA\Property(property: 'token', type: 'string', minLength: 64, maxLength: 64, pattern: '^[a-f0-9]{64}$')],
)]
final readonly class EmailVerificationInput
{
    public function __construct(
        #[Assert\NotBlank]
        #[Assert\Regex('/^[a-f0-9]{64}$/i')]
        public string $token,
    ) {
    }
}
