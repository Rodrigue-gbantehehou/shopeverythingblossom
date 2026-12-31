<?php

namespace App\Tests;

use App\Payment\FeexPayCatalog;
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

    #[DataProvider('countryPhones')]
    public function testPhoneOfEachCountry(string $country, string $input, ?string $expected): void
    {
        self::assertSame($expected, FeexPayCatalog::normalizePhone($country, $input));
    }

    public static function countryPhones(): iterable
    {
        yield ['TG', '90 00 00 00', '22890000000'];
        yield ['TG', '+228 90 00 00 00', '22890000000'];
        yield ['TG', '0190000000', null];
        yield ['CI', '07 00 00 00 00', '2250700000000'];
        yield ['CI', '00225 0700000000', '2250700000000'];
        yield ['CI', '7000000000', null];
        yield ['SN', '77 174 00 00', '221771740000'];
        yield ['SN', '+229 77 174 00 00', null];
        yield ['BF', '70-00-00-00', '22670000000'];
        yield ['CG', '06 600 00 00', '242066000000'];
        yield ['CG', '666000000', null];
        yield ['NG', '08030000000', null];
    }

    #[DataProvider('urls')]
    public function testOnlyFeexPayPagesAreTrusted(string $url, bool $trusted): void
    {
        self::assertSame($trusted, FeexPayProviderDefinition::isTrustedPaymentUrl($url));
    }

    public function testTheBankPageIsTrustedForPayWithBankOnly(): void
    {
        $url = 'https://checkout.korapay.com/pay-with-bank/KPY-1';
        self::assertTrue(FeexPayProviderDefinition::isTrustedPaymentUrl($url, ['checkout.korapay.com']));
        self::assertFalse(FeexPayProviderDefinition::isTrustedPaymentUrl($url));
        foreach (['https://korapay.com/x', 'https://evil.checkout.korapay.com/x', 'https://checkout.korapay.com.evil.example/x', 'http://checkout.korapay.com/x', 'https://a@checkout.korapay.com/x'] as $other) {
            self::assertFalse(FeexPayProviderDefinition::isTrustedPaymentUrl($other, ['checkout.korapay.com']), $other);
        }
    }

    /** @param int $rate hundredths of a naira for 1,000 F CFA */
    #[DataProvider('conversions')]
    public function testNairaAreRoundedUpToAWholeNaira(int $xof, int $rate, int $kobo): void
    {
        self::assertSame($kobo, \App\Service\NairaRateService::convert($xof, $rate));
    }

    public static function conversions(): iterable
    {
        yield 'exact' => [1000, 222_300, 222_300];
        yield 'rounded up' => [1000, 222_315, 222_400];
        yield 'one franc' => [1, 222_315, 300];
        yield 'large' => [2_000_000, 222_315, 444_630_000];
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
