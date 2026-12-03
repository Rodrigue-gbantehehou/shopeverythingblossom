<?php

namespace App\Dto;

use OpenApi\Attributes as OA;
use Symfony\Component\Validator\Constraints as Assert;

#[OA\Schema(
    schema: 'SaveNewsletterCampaignInput',
    required: ['name', 'translations'],
    properties: [
        new OA\Property(property: 'name', type: 'string', maxLength: 120),
        new OA\Property(property: 'translations', type: 'object', required: ['en'], properties: [
            new OA\Property(property: 'en', type: 'object', required: ['subject', 'body'], properties: [new OA\Property(property: 'subject', type: 'string', maxLength: 180), new OA\Property(property: 'body', type: 'string', maxLength: 20000)]),
            new OA\Property(property: 'fr', type: 'object', required: ['subject', 'body'], properties: [new OA\Property(property: 'subject', type: 'string', maxLength: 180), new OA\Property(property: 'body', type: 'string', maxLength: 20000)]),
        ]),
    ],
)]
final readonly class SaveNewsletterCampaignInput
{
    /** @param array<string, array{subject?: string, body?: string}> $translations */
    public function __construct(
        #[Assert\NotBlank(normalizer: 'trim')]
        #[Assert\Length(max: 120)]
        public string $name,
        #[Assert\Type('array')]
        #[Assert\Count(min: 1, max: 2)]
        public array $translations,
    ) {
    }
}
