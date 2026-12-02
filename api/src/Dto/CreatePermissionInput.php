<?php

namespace App\Dto;

use OpenApi\Attributes as OA;
use Symfony\Component\Validator\Constraints as Assert;

#[OA\Schema(
    schema: 'CreatePermissionInput',
    required: ['module', 'action', 'label'],
    properties: [
        new OA\Property(property: 'module', type: 'string', maxLength: 80, pattern: '^[a-z][a-z0-9_-]*$'),
        new OA\Property(property: 'action', type: 'string', maxLength: 80, pattern: '^[a-z][a-z0-9_-]*$'),
        new OA\Property(property: 'label', type: 'string', maxLength: 160),
    ],
)]
final readonly class CreatePermissionInput
{
    public function __construct(
        #[Assert\NotBlank(normalizer: 'trim')]
        #[Assert\Length(max: 80)]
        #[Assert\Regex(pattern: '/^[a-z][a-z0-9_-]*$/')]
        public string $module,
        #[Assert\NotBlank(normalizer: 'trim')]
        #[Assert\Length(max: 80)]
        #[Assert\Regex(pattern: '/^[a-z][a-z0-9_-]*$/')]
        public string $action,
        #[Assert\NotBlank(normalizer: 'trim')]
        #[Assert\Length(max: 160)]
        public string $label,
    ) {
    }
}
