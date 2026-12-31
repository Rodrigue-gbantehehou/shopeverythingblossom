<?php

namespace App\Tests;

use App\Payment\FeexPayProviderDefinition;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class FeexPayUnitTest extends TestCase
{
    /** Official example published in the FeexPay webhook documentation. */
    public function testSignatureMatchesTheDocumentedExample(): void
    {
        self::assertSame('eea4da5dab69a92b2daf07af713c0a474b7bcc1fdaf5b4bea38ff22b63300664', FeexPayProviderDefinition::signature(
            '1762790400', '9b2f6c1e-4d7a-4b8e-a1c3-5e6f7a8b9c0d',
            '{"reference":"1e636dff-6b81-499e-bf8b-64b4a07a02a8","status":"SUCCESSFUL","amount":250}',
            'fxp_whsec_test_9vQ2kXr7LmN4pT8wZ1yB6cD3fH5jK0sA',
        ));
    }

    #[DataProvider('phones')]
    public function testPhoneNormalization(string $input, ?string $expected): void
    {
        self::assertSame($expected, FeexPayProviderDefinition::normalizePhone($input));
    }

    public static function phones(): iterable
    {
        yield ['01 97 00 00 00', '2290197000000'];
        yield ['+229 01 97 00 00 00', '2290197000000'];
        yield ['002290197000000', '2290197000000'];
        yield ['97000000', null];
        yield ['22997000000', null];
        yield ['01970000001', null];
        yield ['01 97 00 00 0a', null];
        yield ['', null];
    }

    #[DataProvider('urls')]
    public function testOnlyFeexPayPagesAreTrusted(string $url, bool $trusted): void
    {
        self::assertSame($trusted, FeexPayProviderDefinition::isTrustedPaymentUrl($url));
    }

    public static function urls(): iterable
    {
        yield ['https://checkout.feexpay.me/checkout/card-details?ref=abc', true];
        yield ['https://sandbox-api.feexpay.me/api/card/sandbox/checkout/card-details?ref=abc', true];
        yield ['http://checkout.feexpay.me/pay', false];
        yield ['https://feexpay.me.evil.example/pay', false];
        yield ['https://evilfeexpay.me/pay', false];
        yield ['https://checkout.feexpay.me@evil.example/pay', false];
        yield ['https://user@checkout.feexpay.me/pay', false];
        yield ['javascript:alert(1)', false];
    }
}
