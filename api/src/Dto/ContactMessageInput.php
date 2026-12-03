<?php

namespace App\Dto;

use OpenApi\Attributes as OA;
use Symfony\Component\Validator\Constraints as Assert;

#[OA\Schema(
    schema: 'ContactMessageInput',
    required: ['name', 'email', 'subject', 'message'],
    properties: [
        new OA\Property(property: 'name', type: 'string', minLength: 1, maxLength: 160),
        new OA\Property(property: 'email', type: 'string', format: 'email', maxLength: 190),
        new OA\Property(property: 'subject', type: 'string', minLength: 1, maxLength: 180),
        new OA\Property(property: 'message', type: 'string', minLength: 1, maxLength: 20000),
        new OA\Property(property: 'website', type: 'string', description: 'Spam honeypot; leave empty.'),
    ],
)]
final readonly class ContactMessageInput
{
    public function __construct(
        #[Assert\NotBlank(normalizer: 'trim')]
        #[Assert\Length(max: 160)]
        public string $name,
        #[Assert\NotBlank(normalizer: 'trim')]
        #[Assert\Email]
        #[Assert\Length(max: 190)]
        public string $email,
        #[Assert\NotBlank(normalizer: 'trim')]
        #[Assert\Length(max: 180)]
        public string $subject,
        #[Assert\NotBlank(normalizer: 'trim')]
        #[Assert\Length(max: 20000)]
        public string $message,
        public ?string $website = null,
    ) {
    }
}
