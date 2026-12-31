<?php

namespace App\Dto;

use App\Entity\OrderRefund;
use OpenApi\Attributes as OA;
use Symfony\Component\Validator\Constraints as Assert;

#[OA\Schema(schema: 'RecordRefundInput')]
final readonly class RecordRefundInput
{
    public function __construct(
        #[Assert\Uuid]
        #[OA\Property(description: 'Payment that was given back', type: 'string', format: 'uuid')]
        public string $paymentId,
        #[Assert\Positive]
        #[OA\Property(description: 'In the smallest unit of the currency of the payment', type: 'integer', minimum: 1)]
        public int $amountMinor,
        #[Assert\Date]
        #[OA\Property(type: 'string', format: 'date')]
        public string $refundedOn,
        #[Assert\Choice(choices: OrderRefund::METHODS)]
        #[OA\Property(type: 'string', enum: OrderRefund::METHODS)]
        public string $method,
        #[Assert\Length(max: 120)]
        #[OA\Property(description: 'Required unless the money was given in cash', type: 'string', maxLength: 120, nullable: true)]
        public ?string $reference = null,
    ) {
    }

    #[Assert\IsTrue(message: 'The reference is required unless the money was given in cash.')]
    public function isReferenceGiven(): bool
    {
        return $this->method === 'cash' || trim((string) $this->reference) !== '';
    }
}
