<?php

namespace App\Tests;

use App\Entity\Coupon;
use App\Entity\Product;
use App\Service\OrderCancellationService;
use App\Tests\Support\CheckoutTestCase;
use App\Tests\Support\FakeFeexPay;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\BrowserKit\Cookie;

/** A coupon of 10% on two articles of 2,500 F: 4,500 F instead of 5,000 F. */
final class CouponUsageTest extends CheckoutTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $em = $this->em();
        $em->persist((new Coupon('LAST', 'percent', 10))->setUsageLimit(1));
        $em->flush();
        $this->sql('UPDATE product SET promotion_price_minor = NULL');
    }

    public function testAPaidOrderKeepsItsUse(): void
    {
        $this->apply();
        $intent = $this->pay('0166000055');
        self::assertSame([1, 1], $this->uses());
        self::assertSame(['LAST', 4500], $this->cart(), 'The customer who took the last use keeps the discount on screen.');
        self::assertSame([5000, 500, 4500], [$this->order($intent)->getSubtotalMinor(), $this->order($intent)->getDiscountMinor(), $this->order($intent)->getTotalMinor()]);
        FakeFeexPay::settle($this->reference($intent), 'SUCCESSFUL');
        self::assertSame('paid', $this->poll($intent)['paymentStatus']);
        $this->poll($intent);
        self::assertSame([1, 1], $this->uses());

        $this->fillCart();
        self::assertSame([422, 'coupon_exhausted'], $this->apply());
    }

    public function testTheUseIsGivenBackOnceWhenThePaymentFailsOrExpires(): void
    {
        $this->apply();
        $failed = $this->pay('0166000001');
        self::assertSame([1, 1], $this->uses());
        self::assertSame('failed', $this->poll($failed)['paymentStatus']);
        $this->poll($failed);
        self::assertSame([0, 0], $this->uses());

        $expired = $this->pay('0166000055');
        self::assertSame([1, 1], $this->uses());
        $this->expire($expired);
        self::assertSame([0, 0], $this->uses());
        self::assertSame(['LAST', 4500], $this->cart());
    }

    public function testAnAbandonedRequestIsReplacedWithoutASecondUse(): void
    {
        $this->apply();
        $first = $this->pay('0166000055');
        $this->abandon($first);
        self::assertSame(['LAST', 4500], $this->cart());
        $second = $this->pay('0166000055');
        self::assertNotSame($first['orderId'], $second['orderId']);
        self::assertSame([1, 1], $this->uses());
        self::assertSame(4500, $this->order($second)->getTotalMinor());
    }

    public function testALatePaymentCountsAgainEvenAboveTheLimit(): void
    {
        $this->apply();
        $late = $this->pay('0166000055');
        $reference = $this->reference($late);
        $this->expire($late);
        $this->otherCustomer();
        $this->apply();
        self::assertNotSame($late['orderId'], $this->pay('0166000055')['orderId']);
        self::assertSame([1, 1], $this->uses());

        FakeFeexPay::settle($reference, 'SUCCESSFUL');
        $this->useCart('guest-token');
        self::assertSame('paid', $this->poll($late)['paymentStatus']);
        self::assertSame('paid_stock_review', $this->order($late)->getStatus());
        self::assertSame([2, 2], $this->uses());
    }

    public function testTheCustomerIsToldBeforePayingTheFullPrice(): void
    {
        $this->apply();
        $this->otherCustomer();
        $this->apply();
        $this->pay('0166000055');

        // The first customer still sees 4,500 F on an open page.
        $this->useCart('guest-token');
        foreach ([['expectedTotalMinor' => 4500], []] as $seen) {
            self::assertSame('coupon_exhausted', $this->post($seen + $this->payload('0166000055', 'mtn'))['errors'][0]['code']);
            self::assertResponseStatusCodeSame(409);
        }
        self::assertSame([1, 1, 8], [...$this->uses(), $this->stock()]);
        self::assertSame([null, 5000, 'LAST'], [...$this->cart(), $this->cartData()['exhaustedCoupon']]);

        $intent = $this->pay('0166000055', extra: ['expectedTotalMinor' => 5000]);
        self::assertSame([5000, 0], [$this->order($intent)->getTotalMinor(), $this->order($intent)->getDiscountMinor()]);
        self::assertSame([1, 1], $this->uses());
    }

    public function testAnotherPriceThanTheOneOnScreenIsRefused(): void
    {
        $this->sql('UPDATE product SET price_minor = 3000');
        self::assertSame('order_total_changed', $this->post(['expectedTotalMinor' => 5000] + $this->payload('0166000055', 'mtn'))['errors'][0]['code']);
        self::assertSame(10, $this->stock());
    }

    public function testArticlesOnPromotionUseNoCoupon(): void
    {
        $this->apply();
        $this->sql('UPDATE product SET promotion_price_minor = 2000');
        $this->pay('0166000055');
        self::assertSame([0, 0], $this->uses());
    }

    #[DataProvider('cancellations')]
    public function testACancelledOrderGivesTheUseBackOnlyBeforePayment(bool $paid, int $left): void
    {
        $this->apply();
        $intent = $this->pay($paid ? '0197000000' : '0166000055');
        if ($paid) self::assertSame('processing', $this->poll($intent)['orderStatus']);
        static::getContainer()->get(OrderCancellationService::class)->cancel($intent['orderId'], 'Fictional reason', $paid ? 'processing' : 'pending');
        self::assertSame([$left, $left, 10], [...$this->uses(), $this->stock()]);
    }

    public static function cancellations(): iterable
    {
        yield 'before payment' => [false, 0];
        yield 'after payment' => [true, 1];
    }

    public function testCustomersPayingTogetherShareTheLastUse(): void
    {
        $this->sql('UPDATE coupon SET usage_limit = 2');
        $em = $this->em();
        $tokens = [];
        for ($i = 0; $i < 5; $i++) $this->newCart($em->find(Product::class, $this->productId), $tokens[] = 'parallel-'.$i);
        $em->flush();
        $this->sql('UPDATE shopping_cart SET coupon_id = (SELECT id FROM coupon)');

        $script = sys_get_temp_dir().'/coupon-'.bin2hex(random_bytes(4)).'.php';
        file_put_contents($script, '<?php require '.var_export(dirname(__DIR__).'/vendor/autoload.php', true).'; (new Symfony\Component\Dotenv\Dotenv())->bootEnv('.var_export(dirname(__DIR__).'/.env', true).'); $k=new App\Kernel("test",true); $r=Symfony\Component\HttpFoundation\Request::create("/api/v1/checkout/payment-intent","POST",cookies:["cart_token"=>$argv[1]],server:["CONTENT_TYPE"=>"application/json","HTTP_IDEMPOTENCY_KEY"=>"browser-".bin2hex(random_bytes(12))],content:base64_decode($argv[2])); $a=$k->handle($r); $b=json_decode($a->getContent(),true); echo "|".$a->getStatusCode().($b["errors"][0]["code"]??"");');
        $body = base64_encode(json_encode(['provider' => 'feexpay', 'expectedTotalMinor' => 4500] + $this->payload('0166000055', 'mtn')));
        $processes = $pipes = $answers = [];
        foreach ($tokens as $i => $token) $processes[$i] = proc_open([PHP_BINARY, $script, $token, $body], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes[$i], dirname(__DIR__), ['MAILER_DSN' => 'null://null', 'APP_ENV' => 'test'] + array_filter($_SERVER, 'is_string'));
        foreach ($processes as $i => $process) {
            $answers[] = substr((string) strrchr(stream_get_contents($pipes[$i][1]), '|'), 1);
            stream_get_contents($pipes[$i][2]);
            proc_close($process);
        }
        unlink($script);
        sort($answers);
        self::assertSame(['200', '200', '409coupon_exhausted', '409coupon_exhausted', '409coupon_exhausted'], $answers);
        self::assertSame([2, 2, 6], [...$this->uses(), $this->stock()]);
    }

    /** @return array{int, ?string} */
    private function apply(): array
    {
        $this->client->jsonRequest('POST', '/api/v1/cart/coupon', ['code' => 'last']);

        return [$this->client->getResponse()->getStatusCode(), json_decode((string) $this->client->getResponse()->getContent(), true)['errors'][0]['code'] ?? null];
    }

    private function cartData(): array
    {
        $this->client->request('GET', '/api/v1/cart');

        return json_decode((string) $this->client->getResponse()->getContent(), true)['data']['cart'];
    }

    /** @return array{?string, int} */
    private function cart(): array
    {
        $cart = $this->cartData();

        return [$cart['coupon']['code'] ?? null, $cart['totalsByCurrency'][0]['totalMinor']];
    }

    /** @return array{int, int} counter of the coupon, and orders that hold a use */
    private function uses(): array
    {
        $connection = $this->em()->getConnection();

        return [(int) $connection->fetchOne('SELECT usage_count FROM coupon'), (int) $connection->fetchOne('SELECT COUNT(*) FROM coupon_redemption WHERE released_at IS NULL')];
    }

    private function otherCustomer(): void
    {
        $em = $this->em();
        $this->newCart($em->find(Product::class, $this->productId), 'other-token');
        $em->flush();
        $this->useCart('other-token');
    }

    private function useCart(string $token): void
    {
        // The cookie sent back by the shop would win over this one.
        $this->client->getCookieJar()->clear();
        $this->client->getCookieJar()->set(new Cookie('cart_token', $token));
    }

    private function expire(array $intent): void
    {
        $this->em()->getConnection()->executeStatement('UPDATE payment SET expires_at = ? WHERE id = ?', [date('Y-m-d H:i:s', time() - 1), $intent['paymentId']]);
        self::assertSame('expired', $this->poll($intent)['paymentStatus']);
    }

    private function sql(string $statement): void
    {
        $this->em()->getConnection()->executeStatement($statement);
    }
}
