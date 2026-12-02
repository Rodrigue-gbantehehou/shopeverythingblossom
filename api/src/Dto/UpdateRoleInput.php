<?php

namespace App\Dto;

use OpenApi\Attributes as OA;
use Symfony\Component\Validator\Constraints as Assert;

#[OA\Schema(
    schema: 'UpdateRoleInput',
    required: ['name', 'active', 'permissionIds'],
    properties: [
        new OA\Property(property: 'name', type: 'string', maxLength: 120),
        new OA\Property(property: 'active', type: 'boolean'),
        new OA\Property(property: 'permissionIds', type: 'array', maxItems: 100, items: new OA\Items(type: 'string', format: 'uuid')),
    ],
)]
final readonly class UpdateRoleInput
{
    /** @param list<string> $permissionIds */
    public function __construct(
        #[Assert\NotBlank(normalizer: 'trim')]
        #[Assert\Length(max: 120)]
        public string $name,
        public bool $active,
        #[Assert\All([new Assert\Uuid()])]
        #[Assert\Count(max: 100)]
        public array $permissionIds,
    ) {
    }
}
