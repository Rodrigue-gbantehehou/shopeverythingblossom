<?php

namespace App\Dto;

use OpenApi\Attributes as OA;
use Symfony\Component\Validator\Constraints as Assert;

#[OA\Schema(schema: 'CreatePaymentIntentInput', required: ['provider'])]
final readonly class CreatePaymentIntentInput
{
    public function __construct(
        #[Assert\Choice(choices: ['kkiapay', 'fedapay', 'feexpay'])]
        public string $provider,
        #[Assert\Uuid]
        public ?string $addressId = null,
        #[Assert\Valid]
        public ?CheckoutShippingAddressInput $address = null,
        #[Assert\Email]
        #[Assert\Length(max: 190)]
        public ?string $email = null,
        #[Assert\Valid]
        public ?FeexPayInput $feexPay = null,
        /** The total shown to the customer. It is never used as a price: a different total must be confirmed first. */
        #[Assert\Positive]
        public ?int $expectedTotalMinor = null,
    ) {
    }
}
