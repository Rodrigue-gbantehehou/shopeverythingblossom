<?php

namespace App\Tests;

use App\Command\SetCountryPricesCommand;
use App\Entity\CartItem;
use App\Entity\Coupon;
use App\Entity\Payment;
use App\Entity\Product;
use App\Entity\ProductTranslation;
use App\Entity\ShoppingCart;
use App\Entity\SiteSetting;
use App\Tests\Support\CheckoutTestCase;
use App\Tests\Support\FakeFeexPay;
use Symfony\Component\Console\Tester\CommandTester;

/** Fixed naira prices. The cart holds two soaps of 2,500 F CFA, on promotion at 2,000. */
final class FixedCountryPricesTest extends CheckoutTestCase
{
    private const RATE = 222_315;

    protected function setUp(): void
    {
        parent::setUp();
        static::getContainer()->get('cache.app')->clear();
        $em = $this->em();
        $em->persist(new SiteSetting('payment.naira_rate', ['rate' => self::RATE, 'date' => (new \DateTimeImmutable('-1 hour'))->format(DATE_ATOM)]));
        $em->flush();
    }

    public function testTheFixedPriceIsShownSentAndPaid(): void
    {
        $this->soap(static fn (Product $soap) => $soap->setPriceNgnMinor(590_000)->setPriceGhsMinor(4_900));
        $nigeria = $this->payCountry('NG');
        self::assertSame([1_180_000, null], [$nigeria['amountMinor'], $nigeria['rate']]);
        // The countries in F CFA keep the base price.
        foreach (['BJ', 'TG', 'CI'] as $country) self::assertSame(4000, $this->payCountry($country)['amountMinor']);

        $intent = $this->pay(null, 'bank_transfer_ng');
        $posts = array_values(array_filter(FakeFeexPay::$requests, static fn (array $request): bool => str_ends_with($request['url'], '/requesttopay/bank_transfer_ng')));
        self::assertCount(1, $posts);
        self::assertSame(11_800, $posts[0]['body']['amount']);
        self::assertSame(1_180_000, $this->poll($intent)['bankTransfer']['amountMinor']);

        // A later change of price does not touch the attempt.
        $this->soap(static fn (Product $soap) => $soap->setPriceNgnMinor(700_000));
        FakeFeexPay::settle($this->reference($intent), 'SUCCESSFUL');
        self::assertSame('paid', $this->poll($intent)['paymentStatus']);
        $payment = $this->em()->find(Payment::class, $intent['paymentId']);
        self::assertSame([1_180_000, 'NGN', null, 4000], [$payment->getAmountMinor(), $payment->getCurrency(), $payment->getExchangeRate(), $payment->getOrderTotalMinor()]);
        self::assertSame(['processing', 4000], [$this->order($intent)->getStatus(), $this->order($intent)->getTotalMinor()]);
    }

    public function testWithoutAFixedPriceTheAmountIsConverted(): void
    {
        $this->soap(static fn (Product $soap) => $soap->setPriceGhsMinor(4_900));
        $nigeria = $this->payCountry('NG');
        self::assertSame(889_300, $nigeria['amountMinor']);
        self::assertSame('2223.15', $nigeria['rate']['ngnPerThousandXof']);
    }

    public function testBothKindsOfPricesAddUpInOneCart(): void
    {
        $this->soap(static fn (Product $soap) => $soap->setPriceNgnMinor(590_000));
        $em = $this->em();
        $oil = (new Product('fictional-oil'))->setPriceMinor(1000)->setStockQuantity(5)->setActive(true);
        $oil->addTranslation(new ProductTranslation('en', 'Fictional oil'));
        $em->persist($oil);
        $em->find(ShoppingCart::class, $this->cartId)->addItem(new CartItem($oil, 1));
        $em->flush();
        $nigeria = $this->payCountry('NG');
        // 11,800 naira and 1,000 F CFA at the rate: 2,223.15 rounded up.
        self::assertSame(1_402_400, $nigeria['amountMinor']);
        self::assertNotNull($nigeria['rate']);
    }

    public function testACouponTakesOffTheSameShare(): void
    {
        $this->soap(static fn (Product $soap) => $soap->setPromotionPriceMinor(null)->setPriceNgnMinor(590_000));
        $em = $this->em();
        $em->persist(new Coupon('TEN', 'percent', 10));
        $em->flush();
        $this->client->jsonRequest('POST', '/api/v1/cart/coupon', ['code' => 'TEN']);
        self::assertResponseIsSuccessful();
        self::assertSame(1_062_000, $this->payCountry('NG')['amountMinor']);
        self::assertSame(4500, $this->payCountry('BJ')['amountMinor']);
    }

    public function testTheCommandShowsThenFillsOnlyTheEmptyPrices(): void
    {
        $em = $this->em();
        $em->persist((new Product('btc-papaye-royale-body-oil-250ml-feb88c8b'))->setPriceMinor(5000)->setPriceNgnMinor(1_200_000));
        $em->persist((new Product('btc-papaye-royale-body-oil-120ml-e079878e'))->setPriceMinor(2500));
        $em->flush();
        $prices = fn (string $slug): array => [($p = $this->em()->getRepository(Product::class)->findOneBy(['slug' => $slug]))->getPriceMinor(), $p->getPriceNgnMinor(), $p->getPriceGhsMinor()];
        $run = function (array $options): void { $this->em(); (new CommandTester(static::getContainer()->get(SetCountryPricesCommand::class)))->execute($options); };

        $run([]);
        self::assertSame([2500, null, null], $prices('btc-papaye-royale-body-oil-120ml-e079878e'));
        $run(['--apply' => true]);
        self::assertSame([2500, 590_000, 4_900], $prices('btc-papaye-royale-body-oil-120ml-e079878e'));
        self::assertSame([5000, 1_200_000, 9_800], $prices('btc-papaye-royale-body-oil-250ml-feb88c8b'));
    }

    private function soap(callable $change): void
    {
        $em = $this->em();
        $change($em->find(Product::class, $this->productId));
        $em->flush();
    }
}
