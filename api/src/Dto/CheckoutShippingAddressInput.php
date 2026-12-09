<?php

namespace App\Dto;

use OpenApi\Attributes as OA;
use Symfony\Component\Validator\Constraints as Assert;

#[OA\Schema(schema: 'CheckoutShippingAddressInput', required: ['recipientName', 'phone', 'countryCode', 'city', 'addressLine1'])]
final readonly class CheckoutShippingAddressInput
{
    public function __construct(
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
    ) {
    }
}
