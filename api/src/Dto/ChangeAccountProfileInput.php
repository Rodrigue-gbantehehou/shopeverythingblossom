<?php

namespace App\Dto;

use OpenApi\Attributes as OA;
use Symfony\Component\Validator\Constraints as Assert;

#[OA\Schema(
    schema: 'ChangeAccountProfileInput',
    required: ['email', 'currentPassword'],
    properties: [
        new OA\Property(property: 'email', type: 'string', format: 'email', maxLength: 190),
        new OA\Property(property: 'currentPassword', type: 'string', format: 'password', minLength: 1, maxLength: 4096),
    ],
)]
final readonly class ChangeAccountProfileInput
{
    public function __construct(
        #[Assert\NotBlank]
        #[Assert\Email]
        #[Assert\Length(max: 190)]
        public string $email,
        #[Assert\NotBlank]
        #[Assert\Length(max: 4096)]
        public string $currentPassword,
    ) {
    }
}
