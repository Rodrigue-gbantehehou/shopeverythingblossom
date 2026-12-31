<?php

namespace App\Dto;

use OpenApi\Attributes as OA;
use Symfony\Component\Validator\Constraints as Assert;

#[OA\Schema(schema: 'AddRoleMemberInput', required: ['email'], properties: [new OA\Property(property: 'email', type: 'string', format: 'email')])]
final readonly class AddRoleMemberInput
{
    public function __construct(
        #[Assert\NotBlank(normalizer: 'trim')]
        #[Assert\Email(normalizer: 'trim')]
        #[Assert\Length(max: 190)]
        public string $email,
    ) {
    }
}
