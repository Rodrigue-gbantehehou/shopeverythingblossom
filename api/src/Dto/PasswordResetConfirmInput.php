<?php

namespace App\Dto;

use OpenApi\Attributes as OA;
use Symfony\Component\Validator\Constraints as Assert;

#[OA\Schema(
    schema: 'PasswordResetConfirmInput',
    required: ['token', 'password'],
    properties: [
        new OA\Property(property: 'token', type: 'string', minLength: 64, maxLength: 64, pattern: '^[a-f0-9]{64}$'),
        new OA\Property(property: 'password', type: 'string', format: 'password', minLength: 8, maxLength: 4096),
    ],
)]
final readonly class PasswordResetConfirmInput
{
    public function __construct(
        #[Assert\NotBlank]
        #[Assert\Regex('/^[a-f0-9]{64}$/i')]
        public string $token,
        #[Assert\NotBlank]
        #[Assert\Length(min: 8, max: 4096)]
        public string $password,
    ) {
    }
}
