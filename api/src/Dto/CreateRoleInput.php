<?php

namespace App\Dto;

use OpenApi\Attributes as OA;
use Symfony\Component\Validator\Constraints as Assert;

#[OA\Schema(
    schema: 'CreateRoleInput',
    required: ['code', 'name', 'permissionIds'],
    properties: [
        new OA\Property(property: 'code', type: 'string', minLength: 2, maxLength: 80, pattern: '^[a-z][a-z0-9_.-]*$'),
        new OA\Property(property: 'name', type: 'string', maxLength: 120),
        new OA\Property(property: 'permissionIds', type: 'array', maxItems: 100, items: new OA\Items(type: 'string', format: 'uuid')),
    ],
)]
final readonly class CreateRoleInput
{
    /** @param list<string> $permissionIds */
    public function __construct(
        #[Assert\NotBlank(normalizer: 'trim')]
        #[Assert\Length(min: 2, max: 80)]
        #[Assert\Regex(pattern: '/^[a-z][a-z0-9_.-]+$/')]
        public string $code,
        #[Assert\NotBlank(normalizer: 'trim')]
        #[Assert\Length(max: 120)]
        public string $name,
        #[Assert\All([new Assert\Uuid()])]
        #[Assert\Count(max: 100)]
        public array $permissionIds,
    ) {
    }
}
