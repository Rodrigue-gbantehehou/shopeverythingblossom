<?php

namespace App\Dto;

use OpenApi\Attributes as OA;
use Symfony\Component\Validator\Constraints as Assert;

#[OA\Schema(
    schema: 'SubmitProductReviewInput',
    required: ['rating', 'content'],
    properties: [
        new OA\Property(property: 'rating', type: 'integer', minimum: 1, maximum: 5),
        new OA\Property(property: 'title', type: 'string', nullable: true, maxLength: 180),
        new OA\Property(property: 'content', type: 'string', maxLength: 5000),
    ],
)]
final readonly class SubmitProductReviewInput
{
    public function __construct(
        #[Assert\Range(min: 1, max: 5)]
        public int $rating,
        #[Assert\NotBlank]
        #[Assert\Length(max: 5000)]
        public string $content,
        #[Assert\Length(max: 180)]
        public ?string $title = null,
    ) {
    }
}
