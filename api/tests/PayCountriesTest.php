<?php

namespace App\Tests;

use App\Entity\Payment;
use App\Tests\Support\CheckoutTestCase;
use App\Tests\Support\FakeFeexPay;
use PHPUnit\Framework\Attributes\DataProvider;

/** Payments from the other countries of FeexPay. The cart is worth 4,000 F CFA. */
final class PayCountriesTest extends CheckoutTestCase
{
    private const ALL = 'BJ,NG,TG,CI,SN,BF,CG';

    public function testOnlyBeninIsOpenByDefault(): void
    {
        foreach (['NG', 'TG', 'CI', 'SN', 'BF', 'CG'] as $code) self::assertNull($this->payCountry($code), $code);
        self::assertSame(['mtn', 'moov', 'celtiis_bj'], array_column($this->payCountry('BJ')['networks'], 'code'));
        self::assertSame('payment_method_unavailable', $this->refused('90000055', 'togocom_tg'));
        self::assertSame([], FakeFeexPay::$requests);
        self::assertSame(10, $this->stock());
    }

    public function testCountriesAndNetworksAreOpenedByTheServerConfiguration(): void
    {
        $this->boot(['FEEXPAY_COUNTRIES' => ' bj, CI ,CG', 'FEEXPAY_DISABLED_NETWORKS' => 'moov_ci, djamo_ci']);
        self::assertNull($this->payCountry('TG'));
        self::assertSame(['mtn_ci', 'wave_ci', 'orange_ci'], array_column($this->payCountry('CI')['networks'], 'code'));
        self::assertSame(['XAF', 4000, '242'], [$this->payCountry('CG')['currency'], $this->payCountry('CG')['amountMinor'], $this->payCountry('CG')['dialCode']]);
        self::assertSame('payment_method_unavailable', $this->refused('0700000055', 'moov_ci'));
    }

    #[DataProvider('phoneNetworks')]
    public function testApprovalOnThePhone(string $channel, string $phone, string $sent, string $currency): void
    {
        $this->boot(['FEEXPAY_COUNTRIES' => self::ALL]);
        $intent = $this->pay($phone, $channel);
        $request = $this->lastPost();
        self::assertStringEndsWith('/requesttopay/'.$channel, $request['url']);
        self::assertSame([4000, $sent], [$request['body']['amount'], $request['body']['phoneNumber']]);
        self::assertArrayNotHasKey('otp', $request['body']);
        self::assertSame(['pending', 'phone', null], [$this->poll($intent)['paymentStatus'], $this->poll($intent)['flow'], $this->poll($intent)['redirectUrl']]);

        FakeFeexPay::settle($this->reference($intent), 'SUCCESSFUL');
        $this->webhook($intent);
        self::assertResponseStatusCodeSame(204);
        $payment = $this->payment($intent);
        self::assertSame(['paid', 4000, $currency], [$payment->getStatus(), $payment->getAmountMinor(), $payment->getCurrency()]);
        self::assertSame(['processing', 4000, 'XOF'], [$this->order($intent)->getStatus(), $this->order($intent)->getTotalMinor(), $this->order($intent)->getCurrency()]);
    }

    public static function phoneNetworks(): iterable
    {
        yield 'Togocom' => ['togocom_tg', '90 00 00 55', '22890000055', 'XOF'];
        yield 'Moov Togo' => ['moov_tg', '+228 99 00 00 55', '22899000055', 'XOF'];
        yield 'MTN CI' => ['mtn_ci', '05 00 00 00 55', '2250500000055', 'XOF'];
        yield 'Free Senegal' => ['free_sn', '76 000 00 55', '221760000055', 'XOF'];
        yield 'Moov Burkina' => ['moov_bf', '70 00 00 55', '22670000055', 'XOF'];
        yield 'MTN Congo' => ['mtn_cg', '06 600 00 55', '242066000055', 'XAF'];
    }

    #[DataProvider('pageNetworks')]
    public function testPaymentPage(string $channel, string $phone, string $host, array $urls): void
    {
        $this->boot(['FEEXPAY_COUNTRIES' => self::ALL]);
        $intent = $this->pay($phone, $channel);
        self::assertSame($host, parse_url((string) $intent['redirectUrl'], PHP_URL_HOST));
        $body = $this->lastPost()['body'];
        foreach (['return_url', 'cancel_url'] as $field) {
            self::assertSame(in_array($field, $urls, true), isset($body[$field]), $field);
            if (isset($body[$field])) self::assertStringEndsWith('/fr/checkout', $body[$field]);
        }

        // Coming back to the shop proves nothing.
        self::assertSame('pending', $this->poll($intent, '?status=SUCCESSFUL')['paymentStatus']);
        self::assertSame('pending', $this->order($intent)->getStatus());
        FakeFeexPay::settle($this->reference($intent), 'SUCCESSFUL');
        self::assertSame('paid', $this->poll($intent)['paymentStatus']);
    }

    public static function pageNetworks(): iterable
    {
        yield 'Moov CI' => ['moov_ci', '0100000055', 'pay.moov.com', ['return_url']];
        yield 'Wave CI' => ['wave_ci', '0700000055', 'pay.wave.com', ['return_url', 'cancel_url']];
        yield 'Orange CI' => ['orange_ci', '0700000055', 'mpayment.orange-money.com', ['return_url']];
        yield 'Djamo CI' => ['djamo_ci', '0700000055', 'pay.djamo.com', ['return_url', 'cancel_url']];
        yield 'Orange Senegal' => ['orange_sn', '770000055', 'sugu.orange-sonatel.com', ['return_url', 'cancel_url']];
        yield 'Wave Senegal' => ['wave_sn', '770000055', 'pay.wave.com', ['return_url', 'cancel_url']];
        yield 'Wave Burkina' => ['wave_bf', '70000055', 'pay.wave.com', []];
    }

    public function testAPageOfAnotherNetworkIsRefused(): void
    {
        $this->boot(['FEEXPAY_COUNTRIES' => self::ALL]);
        foreach (['https://pay.djamo.com/c/1', 'https://pay.wave.com.evil.example/c/1', 'http://pay.wave.com/c/1'] as $url) {
            FakeFeexPay::$paymentUrl = $url;
            $intent = $this->pay('770000055', 'wave_sn');
            self::assertSame(['failed', null], [$intent['paymentStatus'], $intent['redirectUrl'] ?? null], $url);
            self::assertSame(10, $this->stock());
        }
    }

    public function testOrangeBurkinaNeedsACodeThatIsNeverKept(): void
    {
        $this->boot(['FEEXPAY_COUNTRIES' => self::ALL]);
        self::assertSame('#144*4*6*4000#', array_column($this->payCountry('BF')['networks'], null, 'code')['orange_bf']['ussd']);
        self::assertSame('payment_code_invalid', $this->refused('70000055', 'orange_bf'));
        self::assertSame([], FakeFeexPay::$requests);

        $intent = $this->pay('70000055', 'orange_bf', ['feexPay' => ['channel' => 'orange_bf', 'phone' => '70000055', 'code' => '918273']]);
        self::assertSame('918273', $this->lastPost()['body']['otp']);
        self::assertSame('code', $this->poll($intent)['flow']);
        self::assertStringNotContainsString('918273', json_encode($this->em()->getConnection()->fetchAllAssociative('SELECT * FROM payment')).json_encode($this->em()->getConnection()->fetchAllAssociative('SELECT * FROM order_status_history')));
        FakeFeexPay::settle($this->reference($intent), 'FAILED', 'INVALID_OTP');
        self::assertSame(['failed', 'code_invalid'], [$this->poll($intent)['paymentStatus'], $this->poll($intent)['failureCode']]);
        self::assertSame(10, $this->stock());
    }

    public function testALostAnswerNeverSendsTheRequestWithoutItsCode(): void
    {
        $this->boot(['FEEXPAY_COUNTRIES' => self::ALL]);
        FakeFeexPay::$nextPost = [503, []];
        $intent = $this->pay('70000055', 'orange_bf', ['feexPay' => ['channel' => 'orange_bf', 'phone' => '70000055', 'code' => '918273']]);
        self::assertSame('pending', $this->poll($intent)['paymentStatus']);
        self::assertCount(1, FakeFeexPay::$requests);
    }

    public function testTheCurrencyOfTheCountryIsChecked(): void
    {
        $this->boot(['FEEXPAY_COUNTRIES' => self::ALL]);
        foreach ([['mtn_cg', '066000055', 'XOF'], ['mtn_ci', '0500000055', 'XAF']] as [$channel, $phone, $wrong]) {
            $intent = $this->pay($phone, $channel);
            FakeFeexPay::$transactions[$this->reference($intent)]['currency'] = $wrong;
            FakeFeexPay::settle($this->reference($intent), 'SUCCESSFUL');
            self::assertNotSame('paid', $this->poll($intent)['paymentStatus'], $channel);
            self::assertNotSame('processing', $this->order($intent)->getStatus());
            $this->em()->getConnection()->executeStatement('UPDATE shopping_cart SET active_checkout_order_id = NULL');
        }
    }

    public function testNumbersOfAnotherCountryAreRefused(): void
    {
        $this->boot(['FEEXPAY_COUNTRIES' => self::ALL]);
        self::assertSame('mobile_money_phone_invalid', $this->refused('+229 01 66 00 00 55', 'togocom_tg'));
        self::assertSame('mobile_money_phone_invalid', $this->refused('90000055', 'mtn_ci'));
        self::assertSame([], FakeFeexPay::$requests);
    }

    private function lastPost(): array
    {
        $posts = array_values(array_filter(FakeFeexPay::$requests, static fn (array $request): bool => $request['method'] === 'POST'));

        return end($posts);
    }

    private function payment(array $intent): Payment
    {
        return $this->em()->find(Payment::class, $intent['paymentId']);
    }
}
