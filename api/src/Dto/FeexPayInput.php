<?php

namespace App\Dto;

use App\Payment\FeexPayProviderDefinition;
use OpenApi\Attributes as OA;
use Symfony\Component\Validator\Constraints as Assert;

/** The phone is the mobile money number to charge. It is not used for cards, and card data is never accepted here. */
#[OA\Schema(schema: 'FeexPayInput', required: ['channel'])]
final readonly class FeexPayInput
{
    public function __construct(
        #[Assert\Choice(choices: FeexPayProviderDefinition::CHANNELS)]
        public string $channel,
        #[Assert\Length(max: 40)]
        public ?string $phone = null,
    ) {
    }
}
