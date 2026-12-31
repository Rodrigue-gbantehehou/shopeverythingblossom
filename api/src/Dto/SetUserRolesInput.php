<?php

namespace App\Dto;

use OpenApi\Attributes as OA;
use Symfony\Component\Validator\Constraints as Assert;

#[OA\Schema(
    schema: 'SetUserRolesInput',
    required: ['roleIds', 'version'],
    properties: [
        new OA\Property(property: 'roleIds', type: 'array', maxItems: 100, items: new OA\Items(type: 'string', format: 'uuid')),
        new OA\Property(property: 'version', type: 'string', description: 'Version of the account that was read before editing'),
    ],
)]
final readonly class SetUserRolesInput
{
    /** @param list<string> $roleIds */
    public function __construct(
        #[Assert\All([new Assert\Uuid()])]
        #[Assert\Count(max: 100)]
        public array $roleIds,
        public string $version,
    ) {
    }
}
