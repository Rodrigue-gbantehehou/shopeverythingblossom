<?php

namespace App\Dto;

use OpenApi\Attributes as OA;
use Symfony\Component\Validator\Constraints as Assert;

/** The total is the one shown to the customer. It is never used as a price: a different total must be confirmed first. */
#[OA\Schema(schema: 'RetryOrderPaymentInput', required: ['feexPay', 'expectedTotalMinor'])]
final readonly class RetryOrderPaymentInput
{
    public function __construct(
        #[Assert\Valid]
        public FeexPayInput $feexPay,
        #[Assert\Positive]
        public int $expectedTotalMinor,
    ) {
    }
}
