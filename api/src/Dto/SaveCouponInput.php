<?php

namespace App\Dto;

use OpenApi\Attributes as OA;
use Symfony\Component\Validator\Constraints as Assert;

#[OA\Schema(
    schema: 'SaveCouponInput',
    required: ['code', 'discountType', 'discountValue', 'active', 'translations'],
    properties: [
        new OA\Property(property: 'code', type: 'string', maxLength: 80),
        new OA\Property(property: 'discountType', type: 'string', enum: ['percent', 'fixed']),
        new OA\Property(property: 'discountValue', type: 'integer', minimum: 1),
        new OA\Property(property: 'currency', type: 'string', nullable: true, minLength: 3, maxLength: 3),
        new OA\Property(property: 'startsAt', type: 'string', format: 'date-time', nullable: true),
        new OA\Property(property: 'endsAt', type: 'string', format: 'date-time', nullable: true),
        new OA\Property(property: 'usageLimit', type: 'integer', minimum: 1, nullable: true),
        new OA\Property(property: 'active', type: 'boolean'),
        new OA\Property(property: 'translations', type: 'object', properties: [
            new OA\Property(property: 'en', type: 'object', required: ['label'], properties: [new OA\Property(property: 'label', type: 'string', maxLength: 180), new OA\Property(property: 'description', type: 'string', nullable: true)]),
            new OA\Property(property: 'fr', type: 'object', required: ['label'], properties: [new OA\Property(property: 'label', type: 'string', maxLength: 180), new OA\Property(property: 'description', type: 'string', nullable: true)]),
        ]),
    ],
)]
final readonly class SaveCouponInput
{
    /** @param array<string, array<string, mixed>> $translations */
    public function __construct(
        #[Assert\NotBlank(normalizer: 'trim')]
        #[Assert\Length(max: 80)]
        #[Assert\Regex(pattern: '/^[A-Za-z0-9][A-Za-z0-9_-]*$/')]
        public string $code,
        #[Assert\Choice(choices: ['percent', 'fixed'])]
        public string $discountType,
        #[Assert\Positive]
        public int $discountValue,
        #[Assert\Regex(pattern: '/^[A-Za-z]{3}$/')]
        public ?string $currency,
        public ?\DateTimeImmutable $startsAt,
        public ?\DateTimeImmutable $endsAt,
        #[Assert\Positive]
        public ?int $usageLimit,
        public bool $active,
        #[Assert\Type('array')]
        #[Assert\Count(min: 1, max: 2)]
        public array $translations,
    ) {
    }
}
