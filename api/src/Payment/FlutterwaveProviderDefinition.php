<?php

namespace App\Payment;

use Symfony\Component\DependencyInjection\Attribute\AutoconfigureTag;

#[AutoconfigureTag('app.payment_provider')]
final class FlutterwaveProviderDefinition extends ProviderDefinition
{
    public function code(): string { return 'flutterwave'; }
    public function label(): string { return 'Flutterwave'; }
}
