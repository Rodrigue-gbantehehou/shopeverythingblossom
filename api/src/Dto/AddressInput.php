<?php

namespace App\Dto;

use OpenApi\Attributes as OA;
use Symfony\Component\Validator\Constraints as Assert;

#[OA\Schema(
    schema: 'AddressInput',
    required: ['label', 'recipientName', 'phone', 'countryCode', 'city', 'addressLine1'],
    properties: [
        new OA\Property(property: 'label', type: 'string', maxLength: 80),
        new OA\Property(property: 'recipientName', type: 'string', maxLength: 160),
        new OA\Property(property: 'phone', type: 'string', maxLength: 40),
        new OA\Property(property: 'countryCode', type: 'string', minLength: 2, maxLength: 2),
        new OA\Property(property: 'city', type: 'string', maxLength: 120),
        new OA\Property(property: 'addressLine1', type: 'string', maxLength: 190),
        new OA\Property(property: 'region', type: 'string', nullable: true, maxLength: 120),
        new OA\Property(property: 'addressLine2', type: 'string', nullable: true, maxLength: 190),
        new OA\Property(property: 'postalCode', type: 'string', nullable: true, maxLength: 30),
        new OA\Property(property: 'defaultShipping', type: 'boolean', default: false),
        new OA\Property(property: 'defaultBilling', type: 'boolean', default: false),
    ],
)]
final readonly class AddressInput
{
    public function __construct(
        #[Assert\NotBlank(normalizer: 'trim')]
        #[Assert\Length(max: 80)]
        public string $label,
        #[Assert\NotBlank(normalizer: 'trim')]
        #[Assert\Length(max: 160)]
        public string $recipientName,
        #[Assert\NotBlank(normalizer: 'trim')]
        #[Assert\Length(min: 7, max: 40)]
        #[Assert\Regex(pattern: '/^[+0-9(). \-]+$/')]
        public string $phone,
        #[Assert\NotBlank(normalizer: 'trim')]
        #[Assert\Regex(pattern: '/^[A-Za-z]{2}$/')]
        public string $countryCode,
        #[Assert\NotBlank(normalizer: 'trim')]
        #[Assert\Length(max: 120)]
        public string $city,
        #[Assert\NotBlank(normalizer: 'trim')]
        #[Assert\Length(max: 190)]
        public string $addressLine1,
        #[Assert\Length(max: 120)]
        public ?string $region = null,
        #[Assert\Length(max: 190)]
        public ?string $addressLine2 = null,
        #[Assert\Length(max: 30)]
        public ?string $postalCode = null,
        public bool $defaultShipping = false,
        public bool $defaultBilling = false,
    ) {
    }
}
