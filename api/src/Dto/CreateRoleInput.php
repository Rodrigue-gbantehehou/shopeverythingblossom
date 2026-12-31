<?php

namespace App\Dto;

use OpenApi\Attributes as OA;
use Symfony\Component\Validator\Constraints as Assert;

#[OA\Schema(
    schema: 'CreateRoleInput',
    required: ['name', 'access'],
    properties: [
        new OA\Property(property: 'name', type: 'string', maxLength: 120),
        new OA\Property(property: 'access', type: 'object', description: 'Level per section', additionalProperties: new OA\AdditionalProperties(type: 'string', enum: ['none', 'view', 'manage'])),
    ],
)]
final readonly class CreateRoleInput
{
    /** @param array<string, string> $access */
    public function __construct(
        #[Assert\NotBlank(normalizer: 'trim')]
        #[Assert\Length(max: 120)]
        public string $name,
        #[Assert\Count(max: 50)]
        public array $access,
    ) {
    }
}
