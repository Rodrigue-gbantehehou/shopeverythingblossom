<?php

namespace App\Tests;

use App\Entity\Payment;
use App\Tests\Support\CheckoutTestCase;
use App\Tests\Support\FakeFeexPay;
use PHPUnit\Framework\Attributes\DataProvider;

/** Payments from the other countries of FeexPay. The cart is worth 4,000 F CFA. */
final class PayCountriesTest extends CheckoutTestCase
{
    public function testEveryCountryIsOpenWithItsOwnNetworks(): void
    {
        $this->openNigeria();
        $networks = [
            'BJ' => ['mtn', 'moov', 'celtiis_bj'], 'NG' => ['bank_transfer_ng', 'pay_with_bank_ng'], 'TG' => ['togocom_tg', 'moov_tg'],
            'CI' => ['mtn_ci', 'moov_ci', 'wave_ci', 'orange_ci', 'djamo_ci'], 'SN' => ['orange_sn', 'wave_sn', 'free_sn'],
            'BF' => ['moov_bf', 'orange_bf', 'wave_bf'], 'CG' => ['mtn_cg'],
        ];
        foreach ($networks as $country => $codes) self::assertSame($codes, array_column($this->payCountry($country)['networks'], 'code'), $country);
    }

    /** Answers documented by FeexPay for a network that is closed for the shop. */
    #[DataProvider('closedNetworkAnswers')]
    public function testANetworkRefusedForTheShopIsHiddenForAnHour(int $status, array $answer): void
    {
        FakeFeexPay::$nextPost = [$status, $answer];
        $intent = $this->pay('90000055', 'togocom_tg');
        self::assertSame(['failed', 'network_unavailable'], [$intent['paymentStatus'], $this->payment($intent)->getFailureCode()]);
        self::assertSame(['payment_failed', 10], [$this->order($intent)->getStatus(), $this->stock()]);
        self::assertStringStartsWith('FeexPay answered that this network is not available for the shop. HTTP ', $this->em()->getConnection()->fetchOne("SELECT note FROM order_status_history WHERE status = 'payment_failed'"));

        self::assertSame(['moov_tg'], array_column($this->payCountry('TG')['networks'], 'code'));
        self::assertSame('payment_method_unavailable', $this->refused('90000055', 'togocom_tg'));
        self::assertSame(['togocom_tg'], array_keys(static::getContainer()->get(\App\Service\CommerceSettingsService::class)->refusedNetworks('-24 hours')));
        // The cart is intact: another network works at once.
        self::assertSame('pending', $this->pay('99000055', 'moov_tg')['paymentStatus']);

        $this->em()->getConnection()->executeStatement("UPDATE payment SET created_at = ? WHERE channel = 'togocom_tg'", [(new \DateTimeImmutable('-61 minutes'))->format('Y-m-d H:i:s')]);
        self::assertSame(['togocom_tg', 'moov_tg'], array_column($this->payCountry('TG')['networks'], 'code'));
    }

    public static function closedNetworkAnswers(): iterable
    {
        yield 'not configured' => [404, ['message' => 'TOGOCOM TG channel not configured']];
        yield 'not supported' => [400, ['code' => 'NETWORK_UNAVAILABLE']];
        yield 'maintenance' => [503, ['code' => 'NETWORK_UNAVAILABLE']];
        yield 'blocked' => [403, ['code' => 'ACCESS_DENIED']];
    }

    #[DataProvider('otherRefusals')]
    public function testOtherRefusalsHideNothing(int $status, array $answer, string $expected): void
    {
        FakeFeexPay::$nextPost = [$status, $answer];
        $intent = $this->pay('90000055', 'togocom_tg');
        self::assertSame($expected, $this->payment($intent)->getStatus());
        self::assertSame(['togocom_tg', 'moov_tg'], array_column($this->payCountry('TG')['networks'], 'code'));
    }

    public static function otherRefusals(): iterable
    {
        yield 'shop not found' => [404, ['message' => 'Merchant or Shop not found'], 'failed'];
        yield 'wrong key' => [401, ['code' => 'UNAUTHORIZED'], 'failed'];
        yield 'server address' => [403, ['code' => 'IP_NOT_ALLOWED'], 'failed'];
        yield 'wrong number' => [400, ['code' => 'ERR_INVALID_PHONE_NUMBER'], 'failed'];
        yield 'provider error' => [502, [], 'pending'];
        yield 'too many requests' => [429, [], 'pending'];
        yield 'unknown outcome' => [422, [], 'pending'];
    }

    public function testACustomerFailureHidesNothing(): void
    {
        foreach (['LOW_BALANCE_OR_PAYEE_LIMIT_REACHED_OR_NOT_ALLOWED', 'REJECTED', 'TIMEOUT', 'NETWORK_UNAVAILABLE'] as $reason) {
            $intent = $this->pay('90000055', 'togocom_tg');
            FakeFeexPay::settle($this->reference($intent), 'FAILED', $reason);
            self::assertSame('failed', $this->poll($intent)['paymentStatus'], $reason);
            self::assertCount(2, $this->payCountry('TG')['networks'], $reason);
        }
    }

    /** Complete journey of every network in both languages: failure, success, e-mail and receipt. */
    #[DataProvider('everyNetwork')]
    public function testFailureThenSuccessWithEmailAndReceipt(string $channel, ?string $phone, string $locale): void
    {
        $this->openNigeria();
        $emails = [];
        static::getContainer()->get('event_dispatcher')->addListener(\Symfony\Component\Mailer\Event\SentMessageEvent::class, static function ($event) use (&$emails): void { $emails[] = $event->getMessage()->getOriginalMessage(); });
        $extra = match ($channel) {
            'orange_bf' => ['feexPay' => ['channel' => $channel, 'phone' => $phone, 'code' => '918273']],
            'pay_with_bank_ng' => ['feexPay' => ['channel' => $channel, 'bankCode' => '100004']],
            default => [],
        };
        $failed = $this->pay($phone, $channel, $extra);
        FakeFeexPay::settle($this->reference($failed), 'FAILED', 'REJECTED');
        $state = $this->poll($failed);
        self::assertSame(['failed', 'declined', 10], [$state['paymentStatus'], $state['failureCode'], $this->stock()]);
        self::assertSame([], $emails);

        $paid = $this->pay($phone, $channel, $extra);
        $this->em()->getConnection()->executeStatement('UPDATE customer_order SET locale = ?', [$locale]);
        FakeFeexPay::settle($this->reference($paid), 'SUCCESSFUL');
        self::assertSame('paid', $this->poll($paid)['paymentStatus']);
        self::assertSame(['processing', 8], [$this->order($paid)->getStatus(), $this->stock()]);
        self::assertCount(1, $emails);
        foreach ([(string) $emails[0]->getHtmlBody(), (string) $emails[0]->getTextBody()] as $body) self::assertStringContainsString(\App\Payment\FeexPayCatalog::label($channel, $locale), html_entity_decode($body, ENT_QUOTES));
        self::assertStringStartsWith('%PDF-', $emails[0]->getAttachments()[0]->getBody());
    }

    public static function everyNetwork(): iterable
    {
        $networks = [['mtn', '0166000055'], ['moov', '0195000055'], ['celtiis_bj', '0140000055'], ['bank_transfer_ng', null], ['pay_with_bank_ng', null], ['orange_bf', '70000055'],
            ...array_map(static fn (array $row): array => [$row[0], $row[1]], array_values([...iterator_to_array(self::phoneNetworks()), ...iterator_to_array(self::pageNetworks())]))];
        foreach ($networks as [$channel, $phone]) foreach (['fr', 'en'] as $locale) yield $channel.' '.$locale => [$channel, $phone, $locale];
    }

    private function openNigeria(): void
    {
        $em = $this->em();
        $em->getConnection()->executeStatement("DELETE FROM site_setting WHERE setting_key = 'payment.naira_rate'");
        $em->persist(new \App\Entity\SiteSetting('payment.naira_rate', ['rate' => 222315, 'date' => (new \DateTimeImmutable('-1 hour'))->format(DATE_ATOM)]));
        $em->flush();
    }

    public function testTheServerConfigurationOnlyClosesCountriesAndNetworks(): void
    {
        $this->boot(['FEEXPAY_DISABLED_COUNTRIES' => ' tg, NG', 'FEEXPAY_DISABLED_NETWORKS' => 'moov_ci, djamo_ci']);
        self::assertNull($this->payCountry('TG'));
        self::assertSame(['mtn_ci', 'wave_ci', 'orange_ci'], array_column($this->payCountry('CI')['networks'], 'code'));
        self::assertSame(['XAF', 4000, '242'], [$this->payCountry('CG')['currency'], $this->payCountry('CG')['amountMinor'], $this->payCountry('CG')['dialCode']]);
        self::assertSame('payment_method_unavailable', $this->refused('0700000055', 'moov_ci'));
    }

    #[DataProvider('phoneNetworks')]
    public function testApprovalOnThePhone(string $channel, string $phone, string $sent, string $currency): void
    {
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
        foreach (['https://pay.djamo.com/c/1', 'https://pay.wave.com.evil.example/c/1', 'http://pay.wave.com/c/1'] as $url) {
            FakeFeexPay::$paymentUrl = $url;
            $intent = $this->pay('770000055', 'wave_sn');
            self::assertSame(['failed', null], [$intent['paymentStatus'], $intent['redirectUrl'] ?? null], $url);
            self::assertSame(10, $this->stock());
        }
    }

    public function testOrangeBurkinaNeedsACodeThatIsNeverKept(): void
    {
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
        FakeFeexPay::$nextPost = [503, []];
        $intent = $this->pay('70000055', 'orange_bf', ['feexPay' => ['channel' => 'orange_bf', 'phone' => '70000055', 'code' => '918273']]);
        self::assertSame('pending', $this->poll($intent)['paymentStatus']);
        self::assertCount(1, FakeFeexPay::$requests);
    }

    public function testTheCurrencyOfTheCountryIsChecked(): void
    {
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
