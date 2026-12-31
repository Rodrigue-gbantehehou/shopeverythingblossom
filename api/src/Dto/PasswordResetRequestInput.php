<?php

namespace App\Dto;

use OpenApi\Attributes as OA;
use Symfony\Component\Validator\Constraints as Assert;

#[OA\Schema(
    schema: 'PasswordResetRequestInput',
    required: ['email'],
    properties: [new OA\Property(property: 'email', type: 'string', format: 'email', maxLength: 190)],
)]
final readonly class PasswordResetRequestInput
{
    public function __construct(
        #[Assert\NotBlank(normalizer: 'trim')]
        #[Assert\Email(normalizer: 'trim')]
        #[Assert\Length(max: 190)]
        public string $email,
    ) {
    }
}
