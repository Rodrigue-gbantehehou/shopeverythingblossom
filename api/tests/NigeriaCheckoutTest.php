<?php

namespace App\Tests;

use App\Entity\Payment;
use App\Entity\SiteSetting;
use App\Service\NairaRateService;
use App\Service\PaymentReservationService;
use App\Tests\Support\CheckoutTestCase;
use App\Tests\Support\FakeFeexPay;

/** Payments from Nigeria. The cart is worth 4,000 F CFA, that is 8,893 naira (8,892.6 rounded up). */
final class NigeriaCheckoutTest extends CheckoutTestCase
{
    private const RATE = 222_315;
    private const NAIRA = 8893;

    protected function setUp(): void
    {
        parent::setUp();
        $this->boot(['FEEXPAY_DISABLED_COUNTRIES' => '']);
        static::getContainer()->get('cache.app')->clear();
        $this->rate(self::RATE);
    }

    public function testNothingIsOfferedWithoutARecentRate(): void
    {
        self::assertSame(self::NAIRA * 100, $this->payCountry('NG')['amountMinor']);
        self::assertSame(['bank_transfer_ng', 'pay_with_bank_ng'], array_column($this->payCountry('NG')['networks'], 'code'));

        foreach (['-71 hours' => true, '-73 hours' => false] as $age => $offered) {
            $this->rate(self::RATE, $age);
            $country = $this->payCountry('NG');
            self::assertSame([!$offered, $offered ? self::NAIRA * 100 : null, $offered ? 2 : 0], [$country['unavailable'], $country['amountMinor'], count($country['networks'])], $age);
        }
        self::assertSame('payment_method_unavailable', $this->refused(null, 'bank_transfer_ng'));
        $this->client->request('GET', '/api/v1/checkout/nigeria-banks');
        self::assertResponseStatusCodeSame(409);
        self::assertSame([], FakeFeexPay::$requests);
        self::assertSame(10, $this->stock());
        // Benin does not depend on the rate.
        $this->pay('01 66 00 00 55');
    }

    public function testTheRateIsReadOnceADayAndSendsNothingAboutTheShop(): void
    {
        $this->rate(null);
        FakeFeexPay::$rate = 2.223145;
        self::assertTrue($this->rates()->refreshIfDue());
        self::assertSame(222_315, $this->rates()->current()['rate']);
        self::assertFalse($this->rates()->refreshIfDue());
        self::assertSame([['method' => 'GET', 'sent' => '']], FakeFeexPay::$rateRequests);
    }

    public function testThePaymentPageReadsTheRateWithoutAnyScheduledTask(): void
    {
        $this->rate(null);
        FakeFeexPay::$rate = 2.223145;
        self::assertSame([false, self::NAIRA * 100], [$this->payCountry('NG')['unavailable'], $this->payCountry('NG')['amountMinor']]);
        self::assertCount(1, FakeFeexPay::$rateRequests);
        self::assertSame('pending', $this->pay(null, 'bank_transfer_ng')['paymentStatus']);

        // A rate older than a day is replaced, and one that is still usable survives an outage.
        $this->rate(200_000, '-25 hours');
        self::assertSame('2223.15', $this->payCountry('NG')['rate']['ngnPerThousandXof']);
        FakeFeexPay::$rate = null;
        $this->rate(self::RATE, '-25 hours');
        self::assertFalse($this->payCountry('NG')['unavailable']);
    }

    public function testAnUnreachableSourceIsAskedAgainAfterFiveMinutes(): void
    {
        $this->rate(null);
        self::assertTrue($this->payCountry('NG')['unavailable']);
        FakeFeexPay::$rate = 2.223145;
        self::assertTrue($this->payCountry('NG')['unavailable']);
        self::assertCount(1, FakeFeexPay::$rateRequests);
        $em = $this->em();
        $em->getRepository(SiteSetting::class)->findOneBy(['key' => 'payment.naira_rate'])->setValue(['attemptedAt' => (new \DateTimeImmutable('-6 minutes'))->format(DATE_ATOM)]);
        $em->flush();
        self::assertFalse($this->payCountry('NG')['unavailable']);
    }

    public function testAFailedSourceKeepsTheLastRateAndWaitsAnHour(): void
    {
        $this->rate(self::RATE, '-30 hours');
        self::assertFalse($this->rates()->refreshIfDue());
        self::assertFalse($this->rates()->refreshIfDue());
        self::assertCount(1, FakeFeexPay::$rateRequests);
        self::assertSame(self::RATE, $this->rates()->current()['rate']);
    }

    public function testImpossibleRatesAreRefused(): void
    {
        foreach ([0.0, -2.2, 5000.0, 2.223145 * 1.16, 2.223145 * 0.84] as $value) {
            $this->rate(self::RATE, '-30 hours');
            FakeFeexPay::$rate = $value;
            self::assertFalse($this->rates()->refreshIfDue(), (string) $value);
            self::assertSame(self::RATE, $this->rates()->current()['rate']);
        }
        $this->rate(self::RATE, '-30 hours');
        FakeFeexPay::$rate = 2.223145 * 1.14;
        self::assertTrue($this->rates()->refreshIfDue());

        // An old answer is not made young again by reading it.
        $this->rate(null);
        FakeFeexPay::$rateTime = time() - 80 * 3600;
        self::assertFalse($this->rates()->refreshIfDue());
        self::assertNull($this->rates()->current());
        // After three days without a rate, the new level is accepted.
        $this->rate(self::RATE, '-80 hours');
        FakeFeexPay::$rateTime = null;
        FakeFeexPay::$rate = 3.0;
        self::assertTrue($this->rates()->refreshIfDue());
    }

    public function testBankTransferShowsTheAccountAndIsPaidInNaira(): void
    {
        $intent = $this->pay(null, 'bank_transfer_ng');
        $request = $this->lastPost();
        self::assertStringEndsWith('/requesttopay/bank_transfer_ng', $request['url']);
        self::assertSame(self::NAIRA, $request['body']['amount']);
        self::assertArrayNotHasKey('phoneNumber', $request['body']);
        self::assertSame($intent['orderId'], $request['body']['callback_info']);

        $state = $this->poll($intent);
        self::assertSame('pending', $state['paymentStatus']);
        self::assertSame(['Wema Bank', '1494901612', 'FEE-CHKOUT', self::NAIRA * 100, 'NGN'], array_slice(array_values($state['bankTransfer']), 0, 5));
        self::assertEqualsWithDelta(time() + 1800, strtotime($state['bankTransfer']['deadline']), 5);
        // The stock is kept ten minutes longer than the deadline shown.
        self::assertEqualsWithDelta(time() + 2400, $this->payment($intent)->getExpiresAt()->getTimestamp(), 5);
        self::assertSame(8, $this->stock());

        // A later rate does not change an attempt that has started.
        $this->rate(250_000);
        FakeFeexPay::settle($this->reference($intent), 'SUCCESSFUL');
        $this->webhook($intent);
        self::assertResponseStatusCodeSame(204);
        $payment = $this->payment($intent);
        self::assertSame(['paid', self::NAIRA * 100, 'NGN', self::RATE], [$payment->getStatus(), $payment->getAmountMinor(), $payment->getCurrency(), $payment->getExchangeRate()]);
        self::assertNotNull($payment->getExchangeRateDate());
        $order = $this->order($intent);
        self::assertSame(['processing', 4000, 'XOF'], [$order->getStatus(), $order->getTotalMinor(), $order->getCurrency()]);
        self::assertNull($this->poll($intent)['bankTransfer']);
    }

    public function testFeesAddedByFeexPayAreShownAndAccepted(): void
    {
        FakeFeexPay::$amountExpected = 9000;
        $intent = $this->pay(null, 'bank_transfer_ng');
        self::assertSame(900_000, $this->poll($intent)['bankTransfer']['amountMinor']);
        $reference = $this->reference($intent);
        FakeFeexPay::$transactions[$reference]['amount'] = 9000;
        FakeFeexPay::settle($reference, 'SUCCESSFUL');
        self::assertSame('paid', $this->poll($intent)['paymentStatus']);
    }

    public function testAnAccountThatCannotBeTrustedIsNeverShown(): void
    {
        foreach ([1, 20_000] as $expected) {
            FakeFeexPay::$amountExpected = $expected;
            $intent = $this->pay(null, 'bank_transfer_ng');
            self::assertSame('failed', $intent['paymentStatus']);
            self::assertSame(10, $this->stock());
        }
    }

    /** @return iterable<string, array{array<string, mixed>}> */
    public static function wrongPayments(): iterable
    {
        yield 'F CFA amount in F CFA' => [['amount' => 4000, 'currency' => 'XOF']];
        yield 'naira amount in F CFA' => [['amount' => self::NAIRA, 'currency' => 'XOF']];
        yield 'F CFA amount in naira' => [['amount' => 4000, 'currency' => 'NGN']];
        yield 'one naira short' => [['amount' => self::NAIRA - 1, 'currency' => 'NGN']];
        yield 'no currency' => [['currency' => null]];
        yield 'other order' => [['callback_info' => '00000000-0000-4000-8000-000000000000']];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('wrongPayments')]
    public function testAWrongPaymentNeverValidatesTheOrder(array $changes): void
    {
        $intent = $this->pay(null, 'bank_transfer_ng');
        $reference = $this->reference($intent);
        FakeFeexPay::$transactions[$reference] = $changes + FakeFeexPay::$transactions[$reference];
        FakeFeexPay::settle($reference, 'SUCCESSFUL');
        for ($i = 0; $i < 2; $i++) self::assertSame('pending', $this->poll($intent)['paymentStatus']);
        $this->webhook($intent);
        self::assertResponseStatusCodeSame(400);
        self::assertSame('pending', $this->order($intent)->getStatus());
        $notes = array_filter($this->order($intent)->getStatusHistory()->toArray(), static fn ($entry): bool => str_starts_with((string) $entry->getNote(), 'FeexPay reports'));
        self::assertCount(isset($changes['amount']) ? 1 : 0, $notes);
    }

    public function testANairaPaymentNeverValidatesABeninOrder(): void
    {
        $intent = $this->pay('01 66 00 00 55');
        $reference = $this->reference($intent);
        FakeFeexPay::$transactions[$reference]['currency'] = 'NGN';
        FakeFeexPay::settle($reference, 'SUCCESSFUL');
        self::assertSame('pending', $this->poll($intent)['paymentStatus']);
    }

    public function testAFailureWithoutCurrencyClosesTheAttempt(): void
    {
        $intent = $this->pay(null, 'bank_transfer_ng');
        $reference = $this->reference($intent);
        FakeFeexPay::$transactions[$reference]['currency'] = null;
        FakeFeexPay::settle($reference, 'FAILED');
        self::assertSame('failed', $this->poll($intent)['paymentStatus']);
        self::assertSame(10, $this->stock());
    }

    public function testPayWithBankRedirectsToTheChosenBank(): void
    {
        $this->client->request('GET', '/api/v1/checkout/nigeria-banks');
        self::assertSame([['code' => '100004', 'name' => 'Opay'], ['code' => '100033', 'name' => 'PalmPay']], json_decode($this->client->getResponse()->getContent(), true)['data']);

        $intent = $this->payWithBank('100004');
        self::assertSame('redirect', $intent['mode']);
        self::assertStringStartsWith('https://checkout.korapay.com/', $intent['redirectUrl']);
        $body = $this->lastPost()['body'];
        self::assertSame(['100004', self::NAIRA], [$body['bank_code'], $body['amount']]);
        // The shop runs on localhost here, an address that the bank refuses: FeexPay then uses its own page.
        self::assertArrayNotHasKey('redirect_url', $body);

        // Coming back from the bank proves nothing.
        self::assertSame('pending', $this->poll($intent, '?status=SUCCESSFUL')['paymentStatus']);
        // The bank page added a fee: FeexPay reports more than the requested amount.
        $reference = $this->reference($intent);
        FakeFeexPay::$transactions[$reference]['amount'] = 9000;
        FakeFeexPay::settle($reference, 'SUCCESSFUL');
        self::assertSame('paid', $this->poll($intent)['paymentStatus']);
        self::assertSame(900_000, $this->payment($intent)->getChargedMinor());
    }

    public function testThePublicShopAddressIsSentToTheBank(): void
    {
        $this->boot(['APP_FRONTEND_URL' => 'https://shop.example.com']);
        self::assertSame('redirect', $this->payWithBank('100004')['mode']);
        self::assertSame('https://shop.example.com/fr/checkout', $this->lastPost()['body']['redirect_url']);
    }

    /** HTTP 400 seen on 2026-12-31 for three valid banks. Its text was not kept, so this one is made up. */
    public function testARefusedRequestKeepsTheReasonTheCartAndTheMethod(): void
    {
        FakeFeexPay::$nextPost = [400, ['code' => 'BAD_REQUEST', 'message' => 'redirect_url http://localhost:3000/fr/checkout is invalid for awa@example.test 2348012345678']];
        $intent = $this->payWithBank('100004');
        self::assertSame(['failed', 'not_started'], [$intent['paymentStatus'], $this->payment($intent)->getFailureCode()]);
        $notes = array_map(static fn ($entry): string => (string) $entry->getNote(), $this->order($intent)->getStatusHistory()->toArray());
        self::assertStringContainsString('HTTP 400 BAD_REQUEST - redirect_url [url] is invalid for [email] [number]', implode("\n", $notes));
        self::assertSame(10, $this->stock());
        self::assertSame(['bank_transfer_ng', 'pay_with_bank_ng'], array_column($this->payCountry('NG')['networks'], 'code'));
        self::assertSame('redirect', $this->payWithBank('100004')['mode'], 'The cart is kept and the customer can try again.');
    }

    public function testAnUnknownBankOrPageIsRefused(): void
    {
        $body = $this->post(['feexPay' => ['channel' => 'pay_with_bank_ng', 'bankCode' => '999']] + $this->payload(null, 'pay_with_bank_ng'));
        self::assertSame('bank_invalid', $body['errors'][0]['code']);
        FakeFeexPay::$paymentUrl = 'https://evil.example/pay';
        self::assertSame('failed', $this->payWithBank('100004')['paymentStatus']);

        FakeFeexPay::$banksDown = true;
        static::getContainer()->get('cache.app')->clear();
        $this->client->request('GET', '/api/v1/checkout/nigeria-banks');
        self::assertResponseStatusCodeSame(503);
    }

    public function testSmallAmountsHideTheMethodThatRefusesThem(): void
    {
        $this->em()->getConnection()->executeStatement('UPDATE product SET price_minor = 30, promotion_price_minor = NULL');
        self::assertSame(['bank_transfer_ng'], array_column($this->payCountry('NG')['networks'], 'code'));
        self::assertSame('payment_amount_out_of_range', $this->post(['feexPay' => ['channel' => 'pay_with_bank_ng', 'bankCode' => '100004']] + $this->payload(null, 'pay_with_bank_ng'))['errors'][0]['code']);
    }

    public function testALateTransferIsKeptAndASecondOneIsToRefund(): void
    {
        $first = $this->pay(null, 'bank_transfer_ng');
        $this->em()->getConnection()->executeStatement("UPDATE payment SET expires_at = '2020-01-01 00:00:00'");
        static::getContainer()->get(PaymentReservationService::class)->expireDue();
        self::assertSame(10, $this->stock());
        $second = $this->pay(null, 'bank_transfer_ng');
        FakeFeexPay::settle($this->reference($second), 'SUCCESSFUL');
        self::assertSame('processing', $this->poll($second)['orderStatus']);
        FakeFeexPay::settle($this->reference($first), 'SUCCESSFUL');
        $state = $this->poll($first);
        self::assertSame(['paid', 'paid_refund_due'], [$state['paymentStatus'], $state['orderStatus']]);
        self::assertSame(8, $this->stock());
    }

    public function testEmailsAndReceiptShowTheNairaPaid(): void
    {
        $emails = [];
        static::getContainer()->get('event_dispatcher')->addListener(\Symfony\Component\Mailer\Event\SentMessageEvent::class, static function ($event) use (&$emails): void { $emails[] = $event->getMessage()->getOriginalMessage(); });
        FakeFeexPay::$amountExpected = 9000;
        $intent = $this->pay(null, 'bank_transfer_ng');
        FakeFeexPay::$transactions[$this->reference($intent)]['amount'] = 9000;
        FakeFeexPay::settle($this->reference($intent), 'SUCCESSFUL');
        $this->poll($intent);
        self::assertCount(1, $emails);
        foreach ([(string) $emails[0]->getHtmlBody(), (string) $emails[0]->getTextBody()] as $body) {
            foreach (["4\u{A0}000\u{A0}F CFA", "9\u{A0}000\u{A0}NGN", "1\u{A0}000\u{A0}F CFA = 2\u{A0}223,15\u{A0}NGN", "107\u{A0}NGN", 'Virement bancaire (Nigeria)'] as $expected) self::assertStringContainsString($expected, $body);
        }
        self::assertStringNotContainsString('Réduction', (string) $emails[0]->getTextBody(), 'The promotion is already in the price of each line.');
        self::assertStringStartsWith('%PDF-', $emails[0]->getAttachments()[0]->getBody());
    }

    public function testOpayUsesTheDocumentedCodeWhateverTheBankRouteSays(): void
    {
        FakeFeexPay::$opayCode = '305';
        static::getContainer()->get('cache.app')->clear();

        $this->payWithBank('100004');
        self::assertSame('100004', $this->lastPost()['body']['bank_code']);
        static::getContainer()->get('cache.app')->clear();
    }

    private function payWithBank(string $code): array
    {
        return $this->pay(null, 'pay_with_bank_ng', ['feexPay' => ['channel' => 'pay_with_bank_ng', 'bankCode' => $code]]);
    }

    private function lastPost(): array
    {
        return array_values(array_filter(FakeFeexPay::$requests, static fn (array $request): bool => $request['method'] === 'POST'))[0];
    }

    private function payment(array $intent): Payment
    {
        return $this->em()->find(Payment::class, $intent['paymentId']);
    }

    private function rates(): NairaRateService
    {
        $this->em();

        return static::getContainer()->get(NairaRateService::class);
    }

    private function rate(?int $rate, string $age = '-1 hour'): void
    {
        $em = $this->em();
        $em->getConnection()->executeStatement("DELETE FROM site_setting WHERE setting_key = 'payment.naira_rate'");
        if ($rate === null) return;
        $em->persist(new SiteSetting('payment.naira_rate', ['rate' => $rate, 'date' => (new \DateTimeImmutable($age))->format(DATE_ATOM)]));
        $em->flush();
    }
}
