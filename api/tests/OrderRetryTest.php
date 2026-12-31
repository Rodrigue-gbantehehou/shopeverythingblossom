<?php

namespace App\Tests;

use App\Entity\Payment;
use App\Entity\ShoppingCart;
use App\Entity\User;
use App\Tests\Support\CheckoutTestCase;
use App\Tests\Support\FakeFeexPay;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

/** A signed-in customer pays an unpaid order again from the order history, for 24 hours. */
final class OrderRetryTest extends CheckoutTestCase
{
    /** @var array<string, string> */
    private array $auth = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->em()->getConnection()->executeStatement("DELETE FROM user_account WHERE email LIKE '%@example.test'");
        static::getContainer()->get('cache.app')->clear();
        $this->auth = $this->signIn('awa@example.test');
        // The guest cart becomes the cart of the account.
        $this->call('GET', '/api/v1/cart');
    }

    public function testAFailedOrderIsPaidAgainWithTheSameNumber(): void
    {
        $first = $this->failedOrder();
        [$line] = $this->history();
        self::assertSame(['payment_failed', 'failed', true], [$line['status'], $line['payment']['state'], $line['payment']['canRetry']]);

        $quote = $this->quote($first)[1];
        self::assertSame([4000, 4000, true], [$quote['order']['totalMinor'], $quote['cart']['totalsByCurrency'][0]['totalMinor'], $quote['checkout']['available']]);
        self::assertContains('BJ', array_column($quote['checkout']['payCountries'], 'code'));

        // Another country and another network than the first time.
        [$status, $second] = $this->retry($first, ['channel' => 'togocom_tg', 'phone' => '90000055']);
        self::assertSame([200, $first['orderNumber'], 'pending'], [$status, $second['orderNumber'], $second['paymentStatus']]);
        self::assertNotSame($first['paymentId'], $second['paymentId']);
        self::assertSame(8, $this->stock());
        self::assertSame(['verifying', false], [$this->history()[0]['payment']['state'], $this->history()[0]['payment']['canRetry']]);
        self::assertSame([409, 'checkout_payment_pending'], $this->retry($first));

        FakeFeexPay::settle($this->reference($second), 'SUCCESSFUL');
        self::assertSame('paid', $this->poll($second)['paymentStatus']);
        self::assertSame(['processing', 8], [$this->order($first)->getStatus(), $this->stock()]);
        self::assertCount(0, $this->em()->find(ShoppingCart::class, $this->cartId)->getItems(), 'The same articles must not wait in the cart.');
        self::assertSame([1, null], [count($this->history()), $this->history()[0]['payment']]);
        self::assertSame([409, 'previous_payment_confirmed'], $this->retry($first));
    }

    public function testManyAttemptsMakeOneLineAndTheAdminKeepsThemAll(): void
    {
        $order = $this->failedOrder();
        foreach (['mtn', 'moov'] as $channel) self::assertSame('failed', $this->poll($this->retry($order, ['channel' => $channel, 'phone' => '0166000001'])[1])['paymentStatus']);
        // A last try from the cart makes another order for the same articles.
        $this->age($order, '-5 minutes');
        $last = $this->failedOrder();
        self::assertSame([$last['orderNumber']], array_column($this->history(), 'orderNumber'));
        self::assertSame([404, 'order_not_found'], $this->retry($order));
        $connection = $this->em()->getConnection();
        self::assertSame([2, 4], [(int) $connection->fetchOne('SELECT COUNT(*) FROM customer_order'), (int) $connection->fetchOne('SELECT COUNT(*) FROM payment')]);
        self::assertSame(10, $this->stock());
    }

    public function testTheOrderLeavesTheHistoryAfterADay(): void
    {
        $order = $this->failedOrder();
        $this->age($order, '-23 hours -59 minutes');
        self::assertCount(1, $this->history());
        $this->age($order, '-24 hours -1 minute');
        self::assertSame([], $this->history());
        self::assertSame([404, 'order_not_found'], $this->retry($order));
        self::assertSame(404, $this->quote($order)[0]);
        self::assertSame('payment_failed', $this->order($order)->getStatus());
        self::assertCount(1, FakeFeexPay::$keys);

        // A paid order stays for good.
        $this->em()->getConnection()->executeStatement("UPDATE customer_order SET status = 'processing'");
        self::assertCount(1, $this->history());
    }

    public function testAnotherCustomerCannotSeeOrPayTheOrder(): void
    {
        $order = $this->failedOrder();
        $owner = $this->auth;
        $this->auth = $this->signIn('other@example.test');
        self::assertSame([], $this->history());
        self::assertSame(404, $this->quote($order)[0]);
        self::assertSame([404, 'order_not_found'], $this->retry($order));
        $this->auth = [];
        self::assertSame(401, $this->quote($order)[0]);
        $this->auth = $owner;
        self::assertSame(200, $this->quote($order)[0]);
        self::assertCount(1, FakeFeexPay::$keys);
    }

    #[DataProvider('closedStatuses')]
    public function testAClosedOrderCannotBePaidAgain(string $status): void
    {
        $order = $this->failedOrder();
        $this->em()->getConnection()->executeStatement('UPDATE customer_order SET status = ?', [$status]);
        self::assertSame([409, 'order_not_payable'], $this->retry($order));
        self::assertNull($this->history()[0]['payment']);
    }

    public static function closedStatuses(): iterable
    {
        yield 'cancelled' => ['cancelled'];
        yield 'refunded' => ['refunded'];
    }

    public function testAnOrderPaidMeanwhileIsNotChargedAgain(): void
    {
        $order = $this->order1Expired();
        FakeFeexPay::settle($this->reference($order), 'SUCCESSFUL');
        self::assertSame([409, 'previous_payment_confirmed'], $this->retry($order));
        self::assertCount(1, FakeFeexPay::$keys);
        self::assertSame('paid_stock_review', $this->order($order)->getStatus());
    }

    public function testNothingIsChargedWhileThePreviousAttemptCannotBeRead(): void
    {
        $order = $this->order1Expired();
        $saved = FakeFeexPay::$transactions;
        FakeFeexPay::$transactions = [];
        self::assertSame([409, 'previous_payment_unreadable'], $this->retry($order));
        FakeFeexPay::$transactions = $saved;
        self::assertSame(200, $this->retry($order)[0]);
        self::assertCount(2, FakeFeexPay::$keys);
    }

    public function testANewPriceMustBeConfirmed(): void
    {
        $order = $this->failedOrder();
        $this->product('promotion_price_minor = NULL');
        self::assertSame([409, 'order_total_changed'], $this->retry($order));
        self::assertSame([4000, 10], [$this->order($order)->getTotalMinor(), $this->stock()]);

        $quote = $this->quote($order)[1];
        self::assertSame([4000, 5000], [$quote['order']['totalMinor'], $quote['cart']['totalsByCurrency'][0]['totalMinor']]);
        $second = $this->retry($order, total: 5000)[1];
        self::assertSame(5000, FakeFeexPay::$transactions[$this->reference($second)]['amount']);
        $saved = $this->order($order);
        self::assertSame([5000, 0, 5000, 2500], [$saved->getSubtotalMinor(), $saved->getDiscountMinor(), $saved->getTotalMinor(), $saved->getItems()->first()->getUnitPriceMinor()]);

        // The first attempt succeeds after all, at the price of that time: the money is recorded and the store checks it.
        $this->em()->getConnection()->executeStatement("UPDATE payment SET status = 'expired' WHERE id = ?", [$order['paymentId']]);
        FakeFeexPay::settle($this->reference($order), 'SUCCESSFUL');
        self::assertSame('paid', $this->poll($order)['paymentStatus']);
        self::assertSame('paid_stock_review', $this->order($order)->getStatus());
    }

    public function testMissingStockIsRefusedWithoutAnyRequest(): void
    {
        $order = $this->failedOrder();
        $this->product('stock_quantity = 1');
        self::assertFalse($this->quote($order)[1]['checkout']['available']);
        self::assertSame([409, 'insufficient_stock'], $this->retry($order));
        $this->product('stock_quantity = 10, active = 0');
        self::assertSame([409, 'cart_item_unavailable'], $this->retry($order));
        self::assertCount(1, FakeFeexPay::$keys);
        self::assertSame(10, $this->stock());
    }

    /** Both attempts are paid, in either order: the order is shipped once and one payment is to be refunded. */
    #[DataProvider('bothOrders')]
    public function testTwoPaidAttemptsKeepTheOrderAndFlagTheRefund(bool $oldFirst): void
    {
        $old = $this->order1Expired();
        $new = $this->retry($old)[1];
        self::assertSame(8, $this->stock());
        [$one, $two] = $oldFirst ? [$old, $new] : [$new, $old];

        FakeFeexPay::settle($this->reference($one), 'SUCCESSFUL');
        self::assertSame('paid', $this->poll($one)['paymentStatus']);
        self::assertSame(['processing', 8], [$this->order($old)->getStatus(), $this->stock()], 'The stock held by the last attempt is used.');
        if ($oldFirst) self::assertSame('paid', $this->poll($two)['paymentStatus'], 'The customer is not left in front of the second request.');

        FakeFeexPay::settle($this->reference($two), 'SUCCESSFUL');
        $this->poll($two);
        $this->poll($two);
        self::assertSame(['paid', 'refund_due'], [$this->payment($two)->getStatus(), $this->payment($two)->getFailureCode()]);
        self::assertSame(['paid', null], [$this->payment($one)->getStatus(), $this->payment($one)->getFailureCode()]);
        self::assertSame(['paid_stock_review', 8], [$this->order($old)->getStatus(), $this->stock()]);
        self::assertSame(1, (int) $this->em()->getConnection()->fetchOne("SELECT COUNT(*) FROM order_status_history WHERE note LIKE 'Second payment received for this order%'"));
    }

    public static function bothOrders(): iterable
    {
        yield 'old attempt first' => [true];
        yield 'new attempt first' => [false];
    }

    public function testTheEndOfTheOtherAttemptDoesNotReopenAPaidOrder(): void
    {
        $old = $this->order1Expired();
        $new = $this->retry($old)[1];
        FakeFeexPay::settle($this->reference($old), 'SUCCESSFUL');
        $this->poll($old);
        FakeFeexPay::settle($this->reference($new), 'FAILED', 'DECLINED');
        $this->poll($new);
        self::assertSame(['failed', 'processing', 8], [$this->payment($new)->getStatus(), $this->order($old)->getStatus(), $this->stock()]);
    }

    public function testTheCartIsLockedWhileTheOrderIsPaidAgain(): void
    {
        $order = $this->failedOrder();
        $second = $this->retry($order)[1];
        $body = $this->fromCart('0166000055');
        self::assertSame('checkout_payment_pending', $body['errors'][0]['code']);
        FakeFeexPay::settle($this->reference($second), 'FAILED', 'DECLINED');
        self::assertSame('failed', $this->poll($second)['paymentStatus']);
        self::assertSame(10, $this->stock());
        self::assertNull($this->em()->find(ShoppingCart::class, $this->cartId)->getActiveCheckoutOrderId());
    }

    public function testACancelledRetryCanBeReplacedAtOnce(): void
    {
        $order = $this->failedOrder();
        $second = $this->retry($order)[1];
        self::assertSame('abandoned', $this->abandon($second)['failureCode']);
        self::assertSame([200, true], [$this->quote($order)[0], $this->quote($order)[1]['checkout']['available']]);
        self::assertSame(200, $this->retry($order)[0]);
        self::assertSame(['pending', 8], [$this->order($order)->getStatus(), $this->stock()]);
    }

    public function testTheSameRequestIsNotSentTwice(): void
    {
        $order = $this->failedOrder();
        $first = $this->retry($order, key: 'browser-key-0000000001')[1];
        $again = $this->retry($order, key: 'browser-key-0000000001');
        self::assertSame([200, $first['paymentId']], [$again[0], $again[1]['paymentId']]);
        self::assertCount(2, FakeFeexPay::$keys);
        self::assertSame(8, $this->stock());
    }

    public function testNigeriaUsesTheRateOfTheDay(): void
    {
        $order = $this->failedOrder();
        // Opening the cart already looked for a rate, without finding one.
        $this->em()->getConnection()->executeStatement("DELETE FROM site_setting WHERE setting_key LIKE 'payment.%'");
        FakeFeexPay::$rate = 2.5;
        $country = array_column($this->quote($order)[1]['checkout']['payCountries'], null, 'code')['NG'];
        self::assertSame(1_000_000, $country['amountMinor']);
        $second = $this->retry($order, ['channel' => 'bank_transfer_ng'])[1];
        self::assertSame(['NGN', 1_000_000], [$this->payment($second)->getCurrency(), $this->payment($second)->getAmountMinor()]);
        FakeFeexPay::settle($this->reference($second), 'SUCCESSFUL');
        self::assertSame('paid', $this->poll($second)['paymentStatus']);
    }

    /** Two attempts whose answers were both lost: a success still marks the order as paid. */
    public function testASuccessIsKeptWhenSeveralAttemptsHaveNoReference(): void
    {
        $order = $this->failedOrder();
        $second = $this->retry($order)[1];
        $reference = $this->reference($second);
        $this->em()->getConnection()->executeStatement('UPDATE payment SET provider_reference = NULL');
        FakeFeexPay::settle($reference, 'SUCCESSFUL');
        $this->webhook(['orderId' => $order['orderId'], 'paymentId' => $second['paymentId'], 'reference' => $reference]);
        self::assertResponseIsSuccessful();
        self::assertSame(['paid', 'processing'], [$this->payment($second)->getStatus(), $this->order($order)->getStatus()]);
    }

    public function testARetryTakesTheCouponUseAgainOnlyOnce(): void
    {
        $this->product('promotion_price_minor = NULL');
        $em = $this->em();
        $em->persist((new \App\Entity\Coupon('LAST', 'percent', 10))->setUsageLimit(1));
        $em->flush();
        self::assertSame(200, $this->call('POST', '/api/v1/cart/coupon', ['code' => 'LAST'])[0]);
        $uses = fn (): array => array_map(intval(...), $this->em()->getConnection()->fetchNumeric('SELECT usage_count, (SELECT COUNT(*) FROM coupon_redemption), (SELECT COUNT(*) FROM coupon_redemption WHERE released_at IS NULL) FROM coupon'));

        $order = $this->failedOrder();
        self::assertSame([0, 1, 0], $uses());
        for ($i = 0; $i < 2; $i++) {
            [$status, $try] = $this->retry($order, ['channel' => 'mtn', 'phone' => '0166000001'], 4500);
            self::assertSame([200, [1, 1, 1]], [$status, $uses()]);
            self::assertSame('failed', $this->poll($try)['paymentStatus']);
            self::assertSame([0, 1, 0], $uses());
        }

        // Another order took the last use meanwhile: the full price must be confirmed.
        $this->em()->getConnection()->executeStatement('UPDATE coupon SET usage_count = 1');
        self::assertSame([409, 'coupon_exhausted'], $this->retry($order, total: 4500));
        $cart = $this->quote($order)[1]['cart'];
        self::assertSame(['LAST', null, 5000], [$cart['exhaustedCoupon'], $cart['coupon'], $cart['totalsByCurrency'][0]['totalMinor']]);
        [$status, $last] = $this->retry($order, total: 5000);
        self::assertSame([200, [1, 0, 0]], [$status, $uses()]);
        FakeFeexPay::settle($this->reference($last), 'SUCCESSFUL');
        self::assertSame('paid', $this->poll($last)['paymentStatus']);
        self::assertSame([1, 0, 0], $uses());
    }

    private function signIn(string $email): array
    {
        $em = $this->em();
        $user = (new User($email))->setEmailVerifiedAt(new \DateTimeImmutable());
        $user->setPassword(static::getContainer()->get(UserPasswordHasherInterface::class)->hashPassword($user, 'fictive-password-1'));
        $em->persist($user);
        $em->flush();
        $this->client->jsonRequest('POST', '/api/v1/auth/login', ['email' => $email, 'password' => 'fictive-password-1']);
        self::assertResponseIsSuccessful();

        return ['HTTP_AUTHORIZATION' => 'Bearer '.json_decode((string) $this->client->getResponse()->getContent(), true)['data']['accessToken']];
    }

    /** @return array{int, array<string, mixed>} */
    private function call(string $method, string $path, array $body = [], array $headers = []): array
    {
        $this->client->jsonRequest($method, $path, $body, $this->auth + $headers);

        return [$this->client->getResponse()->getStatusCode(), json_decode((string) $this->client->getResponse()->getContent(), true)];
    }

    private function fromCart(string $phone): array
    {
        return $this->call('POST', '/api/v1/checkout/payment-intent?lang=fr', ['provider' => 'feexpay'] + $this->payload($phone, 'mtn'), ['HTTP_IDEMPOTENCY_KEY' => 'browser-'.bin2hex(random_bytes(12))])[1];
    }

    private function failedOrder(): array
    {
        $intent = $this->fromCart('0166000001')['data'];
        self::assertSame('failed', $this->poll($intent)['paymentStatus']);

        return $intent;
    }

    private function order1Expired(): array
    {
        $intent = $this->fromCart('0166000055')['data'];
        $this->em()->getConnection()->executeStatement('UPDATE payment SET expires_at = ?, created_at = ?', [gmdate('Y-m-d H:i:s', time() - 1), gmdate('Y-m-d H:i:s', time() - 900)]);
        self::assertSame('expired', $this->poll($intent)['paymentStatus']);

        return $intent;
    }

    private function history(): array
    {
        [$status, $body] = $this->call('GET', '/api/v1/account/orders');
        self::assertSame(200, $status);
        self::assertSame(count($body['data']), $body['meta']['pagination']['totalItems']);

        return $body['data'];
    }

    /** @return array{int, array<string, mixed>|null} */
    private function quote(array $intent): array
    {
        [$status, $body] = $this->call('GET', '/api/v1/account/orders/'.$intent['orderId'].'/payment?lang=fr');

        return [$status, $body['data'] ?? null];
    }

    /** @return array{int, mixed} payment data, or the error code */
    private function retry(array $intent, array $method = ['channel' => 'mtn', 'phone' => '0166000055'], int $total = 4000, ?string $key = null): array
    {
        [$status, $body] = $this->call('POST', '/api/v1/account/orders/'.$intent['orderId'].'/payment?lang=fr', ['feexPay' => $method, 'expectedTotalMinor' => $total], ['HTTP_IDEMPOTENCY_KEY' => $key ?? 'browser-'.bin2hex(random_bytes(12))]);

        return [$status, $status === 200 ? $body['data'] : $body['errors'][0]['code']];
    }

    private function age(array $intent, string $age): void
    {
        $this->em()->getConnection()->executeStatement('UPDATE customer_order SET created_at = ? WHERE id = ?', [(new \DateTimeImmutable($age))->format('Y-m-d H:i:s'), $intent['orderId']]);
    }

    private function product(string $change): void
    {
        $this->em()->getConnection()->executeStatement('UPDATE product SET '.$change);
    }

    private function payment(array $intent): Payment
    {
        return $this->em()->find(Payment::class, $intent['paymentId']);
    }

    protected function reference(array $intent): ?string
    {
        return $intent['reference'] ?? parent::reference($intent);
    }
}
