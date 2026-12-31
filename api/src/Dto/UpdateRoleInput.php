<?php

namespace App\Dto;

use OpenApi\Attributes as OA;
use Symfony\Component\Validator\Constraints as Assert;

#[OA\Schema(
    schema: 'UpdateRoleInput',
    required: ['name', 'active', 'access', 'version'],
    properties: [
        new OA\Property(property: 'name', type: 'string', maxLength: 120),
        new OA\Property(property: 'active', type: 'boolean'),
        new OA\Property(property: 'access', type: 'object', description: 'Level per section; sections left out are unchanged', additionalProperties: new OA\AdditionalProperties(type: 'string', enum: ['none', 'view', 'manage'])),
        new OA\Property(property: 'version', type: 'string', description: 'Version of the role that was read before editing'),
    ],
)]
final readonly class UpdateRoleInput
{
    /** @param array<string, string> $access */
    public function __construct(
        #[Assert\NotBlank(normalizer: 'trim')]
        #[Assert\Length(max: 120)]
        public string $name,
        public bool $active,
        #[Assert\Count(max: 50)]
        public array $access,
        public string $version,
    ) {
    }
}
