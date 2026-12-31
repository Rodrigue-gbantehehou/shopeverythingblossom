<?php

namespace App\Dto;

use App\Payment\FeexPayCatalog;
use OpenApi\Attributes as OA;
use Symfony\Component\Validator\Constraints as Assert;

/** The phone is the mobile money number to charge. It is not used for cards or Nigerian banks, and card data is never accepted here. */
#[OA\Schema(schema: 'FeexPayInput', required: ['channel'])]
final readonly class FeexPayInput
{
    public function __construct(
        #[Assert\Choice(callback: [FeexPayCatalog::class, 'channels'])]
        public string $channel,
        #[Assert\Length(max: 40)]
        public ?string $phone = null,
        #[Assert\Length(max: 20)]
        public ?string $bankCode = null,
        /** One-time code of Orange Burkina Faso. Never stored or logged. */
        #[Assert\Length(max: 12)]
        #[\SensitiveParameter]
        public ?string $code = null,
    ) {
    }
}
