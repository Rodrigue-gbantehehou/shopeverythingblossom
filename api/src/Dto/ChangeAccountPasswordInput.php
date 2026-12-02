<?php

namespace App\Dto;

use OpenApi\Attributes as OA;
use Symfony\Component\Validator\Constraints as Assert;

#[OA\Schema(
    schema: 'ChangeAccountPasswordInput',
    required: ['currentPassword', 'newPassword'],
    properties: [
        new OA\Property(property: 'currentPassword', type: 'string', format: 'password', minLength: 1, maxLength: 4096),
        new OA\Property(property: 'newPassword', type: 'string', format: 'password', minLength: 8, maxLength: 4096),
    ],
)]
final readonly class ChangeAccountPasswordInput
{
    public function __construct(
        #[Assert\NotBlank]
        #[Assert\Length(max: 4096)]
        public string $currentPassword,
        #[Assert\NotBlank]
        #[Assert\Length(min: 8, max: 4096)]
        public string $newPassword,
    ) {
    }
}
