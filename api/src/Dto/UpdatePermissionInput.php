<?php

namespace App\Dto;

use OpenApi\Attributes as OA;
use Symfony\Component\Validator\Constraints as Assert;

#[OA\Schema(
    schema: 'UpdatePermissionInput',
    required: ['label', 'active'],
    properties: [
        new OA\Property(property: 'label', type: 'string', maxLength: 160),
        new OA\Property(property: 'active', type: 'boolean'),
    ],
)]
final readonly class UpdatePermissionInput
{
    public function __construct(
        #[Assert\NotBlank(normalizer: 'trim')]
        #[Assert\Length(max: 160)]
        public string $label,
        public bool $active,
    ) {
    }
}
