<?php

namespace App\Dto;

use OpenApi\Attributes as OA;
use Symfony\Component\Validator\Constraints as Assert;

#[OA\Schema(
    schema: 'NewsletterUnsubscribeInput',
    required: ['token'],
    properties: [new OA\Property(property: 'token', type: 'string', minLength: 1, maxLength: 256)],
)]
final readonly class NewsletterUnsubscribeInput
{
    public function __construct(
        #[Assert\NotBlank]
        #[Assert\Length(max: 256)]
        public string $token,
    ) {
    }
}
