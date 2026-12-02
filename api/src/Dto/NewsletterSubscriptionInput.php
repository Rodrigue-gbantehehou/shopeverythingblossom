<?php

namespace App\Dto;

use OpenApi\Attributes as OA;
use Symfony\Component\Validator\Constraints as Assert;

#[OA\Schema(
    schema: 'NewsletterSubscriptionInput',
    required: ['email', 'consent'],
    properties: [
        new OA\Property(property: 'email', type: 'string', format: 'email', maxLength: 190),
        new OA\Property(property: 'consent', type: 'boolean', enum: [true]),
    ],
)]
final readonly class NewsletterSubscriptionInput
{
    public function __construct(
        #[Assert\NotBlank(normalizer: 'trim')]
        #[Assert\Email]
        #[Assert\Length(max: 190)]
        public string $email,
        #[Assert\IsTrue(message: 'Consent is required to subscribe.')]
        public bool $consent,
    ) {
    }
}
