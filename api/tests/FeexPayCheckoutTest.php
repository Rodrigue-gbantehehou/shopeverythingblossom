<?php

namespace App\Tests;

use App\Controller\Api\AdminOrderController;
use App\Entity\CartItem;
use App\Entity\CustomerOrder;
use App\Entity\Payment;
use App\Entity\Product;
use App\Entity\ProductTranslation;
use App\Entity\ShoppingCart;
use App\Entity\SiteSetting;
use App\Payment\FeexPayProviderDefinition;
use App\Service\ApiResponseFactory;
use App\Service\CommerceSettingsService;
use App\Service\FeexPayPaymentService;
use App\Tests\Support\FakeFeexPay;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\BrowserKit\Cookie;

final class FeexPayCheckoutTest extends WebTestCase
{
    private const SECRET = 'fxp_whsec_fake';
    private KernelBrowser $client;
    private string $productId;
    private string $cartId;

    protected function setUp(): void
    {
        $this->boot();
        $em = $this->em();
        $connection = $em->getConnection();
        self::assertStringEndsWith('_test', (string) $connection->getDatabase(), 'Tests must never run on another database.');
        $connection->executeStatement('SET FOREIGN_KEY_CHECKS=0');
        foreach (['payment_webhook_receipt', 'payment', 'order_status_history', 'order_address', 'order_item', 'customer_order', 'cart_item', 'shopping_cart', 'product_translation', 'product', 'site_setting'] as $table) {
            $connection->executeStatement('DELETE FROM '.$table);
        }
        $connection->executeStatement('SET FOREIGN_KEY_CHECKS=1');
        static::getContainer()->get('cache.rate_limiter')->clear();
        FakeFeexPay::reset();

        $em->persist(new SiteSetting('commerce.settings', ['checkoutEnabled' => true]));
        $product = (new Product('fictional-soap'))->setPriceMinor(2500)->setPromotionPriceMinor(2000)->setStockQuantity(10)->setActive(true);
        $product->addTranslation(new ProductTranslation('en', 'Fictional soap'));
        $em->persist($product);
        $this->productId = $product->getId();
        $this->cartId = $this->newCart($product, 'guest-token');
        $em->flush();
        $em->clear();
        $this->client->getCookieJar()->set(new Cookie('cart_token', 'guest-token'));
    }

    protected function tearDown(): void
    {
        parent::tearDown();
        foreach (['FEEXPAY_CARD_ENABLED' => 'true', 'FEEXPAY_ENV' => 'sandbox'] as $name => $value) $_SERVER[$name] = $_ENV[$name] = $value;
    }

    public function testSuccessfulMobileMoneyPayment(): void
    {
        $intent = $this->pay('0197000000');
        $request = FakeFeexPay::$requests[0];
        self::assertSame('https://sandbox-api.feexpay.me/api/transactions/public/requesttopay/mtn', $request['url']);
        self::assertSame($intent['paymentId'], $request['headers']['idempotency-key']);
        self::assertSame('shop_fake', $request['body']['shop']);
        self::assertSame(4000, $request['body']['amount'], 'Two promoted items, delivery excluded.');
        self::assertSame('2290197000000', $request['body']['phoneNumber']);
        self::assertSame($intent['orderId'], $request['body']['callback_info']);
        self::assertMatchesRegularExpression('/^[A-Za-z0-9 ]{1,40}$/', $request['body']['description']);
        self::assertStringNotContainsString('test_key_fake', (string) $this->client->getResponse()->getContent());

        self::assertSame('paid', $this->poll($intent)['paymentStatus']);
        self::assertSame('processing', $this->order($intent)->getStatus());
        self::assertSame(8, $this->stock());
        self::assertSame(0, $this->em()->find(ShoppingCart::class, $this->cartId)->getItems()->count());
    }

    public function testAmountSentByTheBrowserIsIgnored(): void
    {
        $this->pay('0197000005', extra: ['amount' => 100, 'total' => 100]);
        self::assertSame(4000, FakeFeexPay::$requests[0]['body']['amount']);
    }

    public function testInsufficientBalanceReleasesStockAndAllowsARetry(): void
    {
        $intent = $this->pay('0197000001');
        $status = $this->poll($intent);
        self::assertSame(['failed', 'insufficient_balance'], [$status['paymentStatus'], $status['failureCode']]);
        self::assertSame(10, $this->stock());

        $retry = $this->pay('0197000000');
        self::assertNotSame($intent['paymentId'], $retry['paymentId']);
        self::assertSame('paid', $this->poll($retry)['paymentStatus']);
    }

    public function testPendingThenSuccess(): void
    {
        $intent = $this->pay('0197000005');
        self::assertSame('pending', $this->poll($intent)['paymentStatus']);
        self::assertSame('pending', $this->order($intent)->getStatus());
        FakeFeexPay::settle($this->reference($intent), 'IN PENDING STATE');
        self::assertSame('pending', $this->poll($intent)['paymentStatus']);
        FakeFeexPay::settle($this->reference($intent), 'SUCCESSFUL');
        self::assertSame('paid', $this->poll($intent)['paymentStatus']);
    }

    public function testPendingThenDeclinedByTheCustomer(): void
    {
        $intent = $this->pay('0197000006');
        FakeFeexPay::settle($this->reference($intent), 'FAILED', 'Refus du client');
        self::assertSame('declined', $this->poll($intent)['failureCode']);
        self::assertSame(10, $this->stock());
    }

    public function testFailedWebhookClosesACancelledPaymentWithoutThePage(): void
    {
        $intent = $this->pay('0197000006');
        FakeFeexPay::settle($this->reference($intent), 'FAILED', 'COULD_NOT_PERFORM_TRANSACTION');
        $this->webhook($intent);
        self::assertResponseStatusCodeSame(204);
        self::assertSame('payment_failed', $this->order($intent)->getStatus());
        self::assertSame(10, $this->stock());
    }

    public function testAmountCurrencyAndOrderMustAllMatch(): void
    {
        $intent = $this->pay('0197000005');
        $reference = $this->reference($intent);
        $valid = FakeFeexPay::$transactions[$reference];
        foreach ([['amount' => 100], ['currency' => 'XAF'], ['currency' => null], ['callback_info' => '11111111-1111-4111-8111-111111111111'], ['status' => 'SOMETHING']] as $change) {
            FakeFeexPay::$transactions[$reference] = $change + ['status' => 'SUCCESSFUL'] + $valid;
            self::assertSame('pending', $this->poll($intent)['paymentStatus'], json_encode($change));
            $this->webhook($intent);
            self::assertResponseStatusCodeSame(400);
        }
        self::assertSame('pending', $this->order($intent)->getStatus());
    }

    public function testLostAnswerIsReplayedWithTheSameKeyAndBody(): void
    {
        FakeFeexPay::$nextPost = 'timeout';
        $intent = $this->pay('0197000005');
        self::assertSame('pending', $intent['paymentStatus']);
        self::assertSame('pending', $this->poll($intent)['paymentStatus']);
        $posts = array_values(array_filter(FakeFeexPay::$requests, static fn (array $r): bool => $r['method'] === 'POST'));
        self::assertCount(2, $posts);
        self::assertSame($posts[0]['headers']['idempotency-key'], $posts[1]['headers']['idempotency-key']);
        self::assertSame($posts[0]['body'], $posts[1]['body']);
        self::assertCount(1, FakeFeexPay::$transactions, 'The customer is charged once.');
        self::assertNotNull($this->reference($intent));
    }

    public function testRefusedRequestClosesTheAttempt(): void
    {
        FakeFeexPay::$nextPost = [400, ['code' => 'INVALID_PHONE_NUMBER']];
        $intent = $this->pay('0197000004');
        self::assertSame('failed', $intent['paymentStatus']);
        self::assertSame('invalid_number', $this->poll($intent)['failureCode']);
        self::assertSame(10, $this->stock());
    }

    public function testServerErrorStaysPendingThenFails(): void
    {
        FakeFeexPay::$nextPost = [503, ['message' => 'Internal Server Error']];
        $intent = $this->pay('0197000002');
        self::assertSame('pending', $intent['paymentStatus']);
        $this->em()->getConnection()->executeStatement('UPDATE payment SET created_at = ?', [date('Y-m-d H:i:s', time() - 90)]);
        FakeFeexPay::$nextPost = [503, ['message' => 'Internal Server Error']];
        self::assertSame('failed', $this->poll($intent)['paymentStatus']);
    }

    public function testExpiredAttemptReleasesStockAndLateSuccessIsNotLost(): void
    {
        $intent = $this->pay('0197000005');
        $this->em()->getConnection()->executeStatement('UPDATE payment SET expires_at = ?', [date('Y-m-d H:i:s', time() - 5)]);
        self::assertSame('expired', $this->poll($intent)['paymentStatus']);
        self::assertSame(10, $this->stock());

        FakeFeexPay::settle($this->reference($intent), 'SUCCESSFUL');
        $this->webhook($intent);
        self::assertResponseStatusCodeSame(204);
        self::assertSame('paid_stock_review', $this->order($intent)->getStatus());
    }

    /** What MTN did on the first real try: cancelled on the phone, still PENDING at FeexPay. */
    public function testCancelledButStillPendingCanBeRetried(): void
    {
        $first = $this->pay('0197000005');
        self::assertSame('checkout_payment_pending', $this->refused('0197000005', 'mtn'));
        $state = $this->abandon($first);
        self::assertSame(['pending', 'pending', 'abandoned'], [$state['orderStatus'], $state['paymentStatus'], $state['failureCode']]);
        self::assertSame(8, $this->stock(), 'A declaration alone releases nothing.');

        $second = $this->pay('0197000000');
        $this->poll($second);
        self::assertSame('processing', $this->order($second)->getStatus());
        self::assertSame('payment_expired', $this->order($first)->getStatus());
        self::assertSame(8, $this->stock());
    }

    public function testAbandonedAttemptIsStillSettledByFeexPay(): void
    {
        $first = $this->pay('0197000005');
        $this->abandon($first);
        FakeFeexPay::settle($this->reference($first), 'FAILED', 'COULD_NOT_PERFORM_TRANSACTION');
        self::assertSame('failed', $this->poll($first)['paymentStatus']);
        self::assertSame(10, $this->stock());

        // Cancelled according to the customer, but confirmed in the end: one paid order and an empty cart.
        $second = $this->pay('0197000005');
        $this->abandon($second);
        FakeFeexPay::settle($this->reference($second), 'SUCCESSFUL');
        $this->webhook($second);
        self::assertResponseStatusCodeSame(204);
        self::assertSame('processing', $this->order($second)->getStatus());
        self::assertSame(8, $this->stock());
        self::assertSame('cart_empty', $this->refused('0197000005', 'mtn'));
    }

    public function testRetryKeepsTheLastItemsForTheSameCustomer(): void
    {
        $this->em()->getConnection()->executeStatement('UPDATE product SET stock_quantity = 2');
        $first = $this->pay('0197000005');
        $this->abandon($first);
        self::assertSame(0, $this->stock());
        $this->client->request('GET', '/api/v1/cart/checkout-quote');
        self::assertTrue(json_decode((string) $this->client->getResponse()->getContent(), true)['data']['cart']['items'][0]['available']);
        $second = $this->pay('0197000000');
        self::assertSame('paid', $this->poll($second)['paymentStatus']);
        self::assertSame([0, 'payment_expired'], [$this->stock(), $this->order($first)->getStatus()]);
    }

    public function testAbandonReadsFeexPayFirst(): void
    {
        $paid = $this->pay('0197000005');
        FakeFeexPay::settle($this->reference($paid), 'SUCCESSFUL');
        self::assertSame('paid', $this->abandon($paid)['paymentStatus']);
        self::assertSame('processing', $this->order($paid)->getStatus());

        $this->abandon(['statusToken' => 'wrong'] + $paid);
        self::assertResponseStatusCodeSame(404);
    }

    public function testAbandonIsRefusedWhenFeexPayCannotBeRead(): void
    {
        $intent = $this->pay('0197000005');
        FakeFeexPay::$transactions = [];
        self::assertSame('pending', $this->abandon($intent)['paymentStatus']);
        self::assertSame(8, $this->stock());
    }

    public function testNewAttemptFindsThatTheOldOneWasPaid(): void
    {
        $first = $this->pay('0197000005');
        $this->abandon($first);
        FakeFeexPay::settle($this->reference($first), 'SUCCESSFUL');
        $this->em()->getConnection()->executeStatement('UPDATE payment SET last_checked_at = NULL');
        self::assertSame('previous_payment_confirmed', $this->refused('0197000005', 'mtn'));
        self::assertSame('processing', $this->order($first)->getStatus());
        self::assertCount(1, FakeFeexPay::$transactions, 'No second request was sent.');
        self::assertSame('cart_empty', $this->refused('0197000005', 'mtn'));
    }

    public function testSecondPaymentIsFlaggedForRefundWhicheverComesFirst(): void
    {
        $first = $this->pay('0197000005');
        $this->abandon($first);
        $second = $this->pay('0197000000');
        $this->poll($second);
        FakeFeexPay::settle($this->reference($first), 'SUCCESSFUL');
        $this->poll($first);
        self::assertSame(['paid_refund_due', 'processing'], [$this->order($first)->getStatus(), $this->order($second)->getStatus()]);
        self::assertSame(8, $this->stock());

        // Attempt dates are stored in seconds: age the first pair so that it does not overlap the second one.
        $this->em()->getConnection()->executeStatement('UPDATE payment SET created_at = ?', [date('Y-m-d H:i:s', time() - 300)]);
        // Other way round: the abandoned attempt is confirmed while the new one is still pending.
        $this->fillCart();
        $third = $this->pay('0197000005');
        $this->abandon($third);
        $fourth = $this->pay('0197000005');
        FakeFeexPay::settle($this->reference($third), 'SUCCESSFUL');
        $this->poll($third);
        FakeFeexPay::settle($this->reference($fourth), 'SUCCESSFUL');
        self::assertSame('paid_refund_due', $this->poll($fourth)['orderStatus']);
        self::assertSame('paid_stock_review', $this->order($third)->getStatus());
        // One order out of each pair keeps its stock: the late one was released when it was replaced.
        self::assertSame(8, $this->stock());
    }

    public function testBuyingAgainWithTheSameCartIsNotADuplicate(): void
    {
        $this->poll($this->pay('0197000000'));
        $this->fillCart();
        self::assertSame('processing', $this->poll($this->pay('0197000000'))['orderStatus']);
    }

    public function testWebhookIsVerifiedAndIdempotent(): void
    {
        $intent = $this->pay('0197000005');
        FakeFeexPay::settle($this->reference($intent), 'SUCCESSFUL');
        $this->webhook($intent, deliveryId: 'delivery-1');
        self::assertResponseStatusCodeSame(204);
        $history = $this->order($intent)->getStatusHistory()->count();
        foreach (['delivery-1', 'delivery-2'] as $delivery) {
            $this->webhook($intent, deliveryId: $delivery);
            self::assertResponseStatusCodeSame(204);
        }
        self::assertSame($history, $this->order($intent)->getStatusHistory()->count());
        self::assertSame(8, $this->stock());
    }

    public function testStatusPageAndWebhookDoNotApplyTheSamePaymentTwice(): void
    {
        $intent = $this->pay('0197000000');
        $this->poll($intent);
        $this->em()->getConnection()->executeStatement("UPDATE customer_order SET status = 'shipped'");
        $this->webhook($intent);
        self::assertResponseStatusCodeSame(204);
        self::assertSame('shipped', $this->order($intent)->getStatus());
    }

    /** The signed body announces a success, but FeexPay itself still says pending. */
    public function testWebhookContentAloneNeverConfirms(): void
    {
        $intent = $this->pay('0197000005');
        $this->webhook($intent);
        self::assertResponseStatusCodeSame(503);
        self::assertSame('pending', $this->order($intent)->getStatus());
    }

    #[DataProvider('invalidSignatures')]
    public function testInvalidSignaturesAreRefused(array $options): void
    {
        $intent = $this->pay('0197000005');
        FakeFeexPay::settle($this->reference($intent), 'SUCCESSFUL');
        $this->webhook($intent, ...$options);
        self::assertResponseStatusCodeSame(401);
        self::assertSame('pending', $this->order($intent)->getStatus());
    }

    public static function invalidSignatures(): iterable
    {
        yield 'wrong secret' => [['secret' => 'fxp_whsec_other']];
        yield 'too old' => [['timestamp' => time() - 301]];
        yield 'in the future' => [['timestamp' => time() + 400]];
        yield 'missing' => [['header' => '']];
        yield 'unknown version' => [['header' => 'v2=abc']];
        yield 'altered body' => [['suffix' => ' ']];
        yield 'altered delivery id' => [['sentDeliveryId' => 'another']];
    }

    public function testSecretRotationSendsTwoSignatures(): void
    {
        $intent = $this->pay('0197000005');
        FakeFeexPay::settle($this->reference($intent), 'SUCCESSFUL');
        $this->webhook($intent, prefix: 'v1='.str_repeat('0', 64).', ');
        self::assertResponseStatusCodeSame(204);
    }

    public function testCardPaymentUsesTheHostedPage(): void
    {
        $intent = $this->pay(null, 'card');
        $request = FakeFeexPay::$requests[0];
        self::assertSame('https://sandbox-api.feexpay.me/api/transactions/public/requesttopay/init', $request['url']);
        self::assertSame(['4000', 'XOF', 'Awa', 'Fictive Kone', 'awa@example.test', '2290166000000', 'Cotonou', '00229', 'BJ', $intent['orderId']], array_map(
            static fn (string $key): mixed => $request['body'][$key],
            ['amount', 'currency', 'first_name', 'last_name', 'email', 'phoneNumber', 'city', 'zip', 'country', 'callback_info'],
        ));
        self::assertSame('redirect', $intent['mode']);
        self::assertStringStartsWith('https://checkout.feexpay.me/', $intent['redirectUrl']);
        self::assertEqualsWithDelta(time() + 3600, strtotime($intent['expiresAt']), 5);

        // Coming back with ?status=SUCCESSFUL changes nothing while FeexPay reports PENDING.
        $status = $this->poll($intent, '?ref=x&status=SUCCESSFUL');
        self::assertSame(['pending', $intent['redirectUrl']], [$status['paymentStatus'], $status['redirectUrl']]);
        FakeFeexPay::settle($this->reference($intent), 'SUCCESSFUL');
        $this->webhook($intent);
        self::assertResponseStatusCodeSame(204);
        self::assertSame('processing', $this->order($intent)->getStatus());
    }

    public function testCardFailureReleasesStock(): void
    {
        $intent = $this->pay(null, 'card');
        FakeFeexPay::settle($this->reference($intent), 'FAILED', 'Fonds insuffisants sur le compte.');
        $status = $this->poll($intent);
        self::assertSame(['failed', 'insufficient_balance', null], [$status['paymentStatus'], $status['failureCode'], $status['redirectUrl']]);
        self::assertSame(10, $this->stock());
    }

    public function testUntrustedCardPageIsRefused(): void
    {
        FakeFeexPay::$paymentUrl = 'https://feexpay.me.evil.example/pay';
        $intent = $this->pay(null, 'card');
        self::assertSame(['failed', null], [$intent['paymentStatus'], $intent['redirectUrl']]);
    }

    public function testCardIsHiddenAndRefusedWhenDisabled(): void
    {
        $this->boot(['FEEXPAY_CARD_ENABLED' => 'false']);
        self::assertSame(['mtn', 'moov', 'celtiis_bj'], $this->availability()['payment']['methods'][0]['channels']);
        self::assertSame('payment_method_unavailable', $this->refused(null, 'card'));
        self::assertSame([], FakeFeexPay::$requests);
    }

    public function testOnlyFeexPayIsAccepted(): void
    {
        self::assertSame(['feexpay'], array_column($this->availability()['payment']['methods'], 'code'));
        foreach (['kkiapay' => 409, 'fedapay' => 409, 'flutterwave' => 422, 'unknown' => 422] as $provider => $expected) {
            $this->post($this->payload('0197000000', 'mtn'), $provider);
            self::assertResponseStatusCodeSame($expected, $provider);
        }
        self::assertSame(0, $this->em()->getRepository(CustomerOrder::class)->count([]));
        self::assertSame([], FakeFeexPay::$requests);
    }

    /** A browser may keep an old cart_token beside the current one and send it first. */
    public function testAnOldCartCookieDoesNotHideTheCurrentCart(): void
    {
        $this->client->getCookieJar()->clear();
        $this->client->getCookieJar()->set(new Cookie('cart_token', 'old-unknown-token'));
        $both = ['HTTP_COOKIE' => 'cart_token=old-unknown-token; other=1; cart_token=guest-token'];
        foreach (['/api/v1/cart', '/api/v1/cart/checkout-quote'] as $path) {
            $this->client->request('GET', $path, server: $both);
            self::assertResponseIsSuccessful();
            self::assertSame($this->cartId, json_decode((string) $this->client->getResponse()->getContent(), true)['data']['cart']['id'], $path);
        }
        $this->client->getCookieJar()->clear();
        $this->client->getCookieJar()->set(new Cookie('cart_token', 'old-unknown-token'));
        // Unknown tokens alone never open a cart, and are never adopted as the token of a new one.
        $this->client->request('GET', '/api/v1/cart', server: ['HTTP_COOKIE' => 'cart_token=old-unknown-token; cart_token=another-unknown']);
        self::assertNotSame($this->cartId, json_decode((string) $this->client->getResponse()->getContent(), true)['data']['cart']['id']);
        self::assertStringNotContainsString('unknown', (string) $this->client->getResponse()->headers->get('set-cookie'));
    }

    public function testInvalidNumberIsRefusedBeforeCreatingAnOrder(): void
    {
        self::assertSame('mobile_money_phone_invalid', $this->refused('97000000', 'moov'));
        self::assertSame(0, $this->em()->getRepository(CustomerOrder::class)->count([]));
    }

    public function testSandboxIsRefusedInProduction(): void
    {
        $service = static::getContainer()->get(CommerceSettingsService::class);
        self::assertSame('1', $service->credentialsForProvider('feexpay')['sandbox']);
        self::assertSame([], $this->settingsWith(['kernelEnvironment' => 'prod'])->credentialsForProvider('feexpay'));
    }

    public function testKeyAndEnvironmentMustAgree(): void
    {
        self::assertSame([], $this->settingsWith(['feexPayApiKey' => 'not_a_test_key'])->credentialsForProvider('feexpay'));
        self::assertSame([], $this->settingsWith(['feexPayEnvironment' => 'live'])->credentialsForProvider('feexpay'));
        self::assertSame([], $this->settingsWith(['feexPayEnvironment' => 'typo'])->credentialsForProvider('feexpay'));
        self::assertSame('0', $this->settingsWith(['feexPayEnvironment' => 'live', 'feexPayApiKey' => 'not_a_test_key'])->credentialsForProvider('feexpay')['sandbox']);
    }

    public function testStatusRequiresTheCheckoutToken(): void
    {
        $intent = $this->pay('0197000005');
        $this->poll(['statusToken' => 'wrong'] + $intent);
        self::assertResponseStatusCodeSame(404);
    }

    public function testAdminOrderDetailShowsPaymentsWithoutPrivatePaymentData(): void
    {
        $intent = $this->pay('0197000000');
        $this->poll($intent);
        $this->client->request('GET', '/api/v1/admin/orders/'.$intent['orderId']);
        self::assertResponseStatusCodeSame(401);

        $container = static::getContainer();
        $body = (string) $container->get(AdminOrderController::class)->show($intent['orderId'], $this->em(), $container->get(ApiResponseFactory::class))->getContent();
        $order = json_decode($body, true)['data'];
        self::assertSame('processing', $order['status']);
        self::assertCount(1, $order['payments']);
        self::assertSame(['id', 'provider', 'channel', 'reference', 'status', 'amountMinor', 'currency', 'createdAt'], array_keys($order['payments'][0]));
        self::assertSame(['feexpay', 'mtn', 'paid', 4000], [$order['payments'][0]['provider'], $order['payments'][0]['channel'], $order['payments'][0]['status'], $order['payments'][0]['amountMinor']]);
        self::assertNotEmpty($order['payments'][0]['reference']);
        self::assertStringNotContainsString('97000000', $body, 'The payer phone is not sent.');
    }

    public function testScheduledCheckRecoversAPaymentWithoutPageOrWebhook(): void
    {
        $intent = $this->pay('0197000005');
        FakeFeexPay::settle($this->reference($intent), 'SUCCESSFUL');
        $this->em()->getConnection()->executeStatement('UPDATE payment SET last_checked_at = NULL');
        static::getContainer()->get(FeexPayPaymentService::class)->reconcile();
        self::assertSame('processing', $this->order($intent)->getStatus());
    }

    private function settingsWith(array $values): CommerceSettingsService
    {
        $service = static::getContainer()->get(CommerceSettingsService::class);
        $arguments = [];
        foreach ((new \ReflectionClass($service))->getConstructor()->getParameters() as $parameter) {
            $name = $parameter->getName();
            $arguments[] = $values[$name] ?? (new \ReflectionProperty($service, $name))->getValue($service);
        }
        return new CommerceSettingsService(...$arguments);
    }

    private function boot(array $env = []): void
    {
        foreach ($env as $name => $value) $_SERVER[$name] = $_ENV[$name] = $value;
        static::ensureKernelShutdown();
        $this->client = static::createClient();
        $this->client->disableReboot();
        if (isset($this->cartId)) $this->client->getCookieJar()->set(new Cookie('cart_token', 'guest-token'));
    }

    private function em(): EntityManagerInterface
    {
        $em = static::getContainer()->get(EntityManagerInterface::class);
        $em->clear();
        return $em;
    }

    private function newCart(Product $product, string $token): string
    {
        $cart = new ShoppingCart(new \DateTimeImmutable('+1 day'), null, hash('sha256', $token));
        $cart->addItem(new CartItem($product, 2));
        static::getContainer()->get(EntityManagerInterface::class)->persist($cart);
        return $cart->getId();
    }

    private function payload(?string $phone, string $channel): array
    {
        return [
            'email' => 'awa@example.test',
            'address' => ['recipientName' => 'Awa Fictive Koné', 'phone' => '+229 01 66 00 00 00', 'countryCode' => 'BJ', 'city' => 'Cotonou', 'addressLine1' => 'Rue fictive'],
            'feexPay' => ['channel' => $channel, 'phone' => $phone],
        ];
    }

    private function post(array $payload, string $provider = 'feexpay'): array
    {
        $this->client->jsonRequest('POST', '/api/v1/checkout/payment-intent?lang=fr', ['provider' => $provider] + $payload, ['HTTP_IDEMPOTENCY_KEY' => 'browser-'.bin2hex(random_bytes(12))]);
        return json_decode((string) $this->client->getResponse()->getContent(), true);
    }

    private function pay(?string $phone, string $channel = 'mtn', array $extra = []): array
    {
        $body = $this->post($extra + $this->payload($phone, $channel));
        self::assertResponseIsSuccessful();
        return $body['data'];
    }

    private function refused(?string $phone, string $channel): string
    {
        $body = $this->post($this->payload($phone, $channel));
        self::assertGreaterThanOrEqual(400, $this->client->getResponse()->getStatusCode());
        return $body['errors'][0]['code'];
    }

    private function availability(): array
    {
        $this->client->request('GET', '/api/v1/checkout/availability');
        return json_decode((string) $this->client->getResponse()->getContent(), true)['data'];
    }

    private function poll(array $intent, string $query = ''): ?array
    {
        // Lifts the server-side call throttling so that each test step reads FeexPay again.
        $this->em()->getConnection()->executeStatement('UPDATE payment SET last_checked_at = NULL');
        $this->client->request('GET', sprintf('/api/v1/checkout/payment-status/%s/%s%s', $intent['orderId'], $intent['paymentId'], $query), server: ['HTTP_X_ORDER_ACCESS_TOKEN' => $intent['statusToken']]);
        return json_decode((string) $this->client->getResponse()->getContent(), true)['data'];
    }

    private function abandon(array $intent): ?array
    {
        $this->client->request('POST', sprintf('/api/v1/checkout/payment-status/%s/%s/abandon', $intent['orderId'], $intent['paymentId']), server: ['HTTP_X_ORDER_ACCESS_TOKEN' => $intent['statusToken']]);
        return json_decode((string) $this->client->getResponse()->getContent(), true)['data'];
    }

    private function fillCart(): void
    {
        $this->client->jsonRequest('POST', '/api/v1/cart/items', ['productId' => $this->productId, 'quantity' => 2]);
        self::assertResponseIsSuccessful();
    }

    private function webhook(array $intent, string $deliveryId = 'delivery-1', string $secret = self::SECRET, ?int $timestamp = null, ?string $header = null, string $suffix = '', ?string $sentDeliveryId = null, string $prefix = ''): void
    {
        $timestamp = (string) ($timestamp ?? time());
        $body = json_encode(['reference' => $this->reference($intent), 'status' => 'SUCCESSFUL', 'amount' => 4000, 'callback_info' => $intent['orderId']]);
        $this->client->request('POST', '/api/v1/payment-webhooks/feexpay', server: [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_X_FEEXPAY_TIMESTAMP' => $timestamp,
            'HTTP_X_FEEXPAY_DELIVERY_ID' => $sentDeliveryId ?? $deliveryId,
            'HTTP_X_FEEXPAY_EVENT' => 'transaction.successful',
            'HTTP_X_FEEXPAY_SIGNATURE' => $header ?? $prefix.'v1='.FeexPayProviderDefinition::signature($timestamp, $deliveryId, $body, $secret),
        ], content: $body.$suffix);
    }

    private function reference(array $intent): ?string
    {
        return $this->em()->find(Payment::class, $intent['paymentId'])->getProviderReference();
    }

    private function order(array $intent): CustomerOrder
    {
        return $this->em()->find(CustomerOrder::class, $intent['orderId']);
    }

    private function stock(): int
    {
        return $this->em()->find(Product::class, $this->productId)->getStockQuantity();
    }
}
