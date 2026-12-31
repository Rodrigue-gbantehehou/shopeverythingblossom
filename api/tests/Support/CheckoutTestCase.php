<?php

namespace App\Tests\Support;

use App\Entity\CartItem;
use App\Entity\CustomerOrder;
use App\Entity\Payment;
use App\Entity\Product;
use App\Entity\ProductTranslation;
use App\Entity\ShoppingCart;
use App\Entity\SiteSetting;
use App\Payment\FeexPayProviderDefinition;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\BrowserKit\Cookie;

/** A shop with one product, one guest cart and a simulated FeexPay. */
abstract class CheckoutTestCase extends WebTestCase
{
    protected const SECRET = 'fxp_whsec_fake';
    protected KernelBrowser $client;
    protected string $productId;
    protected string $cartId;

    protected function setUp(): void
    {
        $this->boot();
        $em = $this->em();
        $connection = $em->getConnection();
        self::assertStringEndsWith('_test', (string) $connection->getDatabase(), 'Tests must never run on another database.');
        $connection->executeStatement('SET FOREIGN_KEY_CHECKS=0');
        foreach (['coupon_redemption', 'coupon_translation', 'coupon', 'order_refund', 'order_notification', 'shipment', 'product_review', 'contact_message', 'payment_webhook_receipt', 'payment', 'order_status_history', 'order_address', 'order_item', 'customer_order', 'cart_item', 'shopping_cart', 'product_translation', 'product', 'site_setting'] as $table) {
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
        foreach (['FEEXPAY_CARD_ENABLED' => 'true', 'FEEXPAY_ENV' => 'sandbox', 'FEEXPAY_DISABLED_COUNTRIES' => '', 'FEEXPAY_DISABLED_NETWORKS' => '', 'APP_FRONTEND_URL' => 'http://localhost:3000'] as $name => $value) $_SERVER[$name] = $_ENV[$name] = $value;
    }

    protected function boot(array $env = []): void
    {
        foreach ($env as $name => $value) $_SERVER[$name] = $_ENV[$name] = $value;
        static::ensureKernelShutdown();
        $this->client = static::createClient();
        $this->client->disableReboot();
        if (isset($this->cartId)) $this->client->getCookieJar()->set(new Cookie('cart_token', 'guest-token'));
    }

    protected function em(): EntityManagerInterface
    {
        $em = static::getContainer()->get(EntityManagerInterface::class);
        $em->clear();
        return $em;
    }

    protected function newCart(Product $product, string $token): string
    {
        $cart = new ShoppingCart(new \DateTimeImmutable('+1 day'), null, hash('sha256', $token));
        $cart->addItem(new CartItem($product, 2));
        static::getContainer()->get(EntityManagerInterface::class)->persist($cart);
        return $cart->getId();
    }

    protected function payload(?string $phone, string $channel): array
    {
        return [
            'email' => 'awa@example.test',
            'address' => ['recipientName' => 'Awa Fictive Koné', 'phone' => '+229 01 66 00 00 00', 'countryCode' => 'BJ', 'city' => 'Cotonou', 'addressLine1' => 'Rue fictive'],
            'feexPay' => ['channel' => $channel, 'phone' => $phone],
        ];
    }

    protected function post(array $payload, string $provider = 'feexpay'): array
    {
        $this->client->jsonRequest('POST', '/api/v1/checkout/payment-intent?lang=fr', ['provider' => $provider] + $payload, ['HTTP_IDEMPOTENCY_KEY' => 'browser-'.bin2hex(random_bytes(12))]);
        return json_decode((string) $this->client->getResponse()->getContent(), true);
    }

    protected function pay(?string $phone, string $channel = 'mtn', array $extra = []): array
    {
        $body = $this->post($extra + $this->payload($phone, $channel));
        self::assertResponseIsSuccessful();
        return $body['data'];
    }

    protected function refused(?string $phone, string $channel): string
    {
        $body = $this->post($this->payload($phone, $channel));
        self::assertGreaterThanOrEqual(400, $this->client->getResponse()->getStatusCode());
        return $body['errors'][0]['code'];
    }

    /** Country as offered on the payment page, or null when it is hidden. */
    protected function payCountry(string $code): ?array
    {
        $this->client->request('GET', '/api/v1/cart/checkout-quote?lang=fr');
        $countries = json_decode((string) $this->client->getResponse()->getContent(), true)['data']['checkout']['payCountries'];

        return array_column($countries, null, 'code')[$code] ?? null;
    }

    protected function availability(): array
    {
        $this->client->request('GET', '/api/v1/checkout/availability');
        return json_decode((string) $this->client->getResponse()->getContent(), true)['data'];
    }

    protected function poll(array $intent, string $query = ''): ?array
    {
        // Lifts the server-side call throttling so that each test step reads FeexPay again.
        $this->em()->getConnection()->executeStatement('UPDATE payment SET last_checked_at = NULL');
        $this->client->request('GET', sprintf('/api/v1/checkout/payment-status/%s/%s%s', $intent['orderId'], $intent['paymentId'], $query), server: ['HTTP_X_ORDER_ACCESS_TOKEN' => $intent['statusToken']]);
        return json_decode((string) $this->client->getResponse()->getContent(), true)['data'];
    }

    protected function abandon(array $intent): ?array
    {
        $this->client->request('POST', sprintf('/api/v1/checkout/payment-status/%s/%s/abandon', $intent['orderId'], $intent['paymentId']), server: ['HTTP_X_ORDER_ACCESS_TOKEN' => $intent['statusToken']]);
        return json_decode((string) $this->client->getResponse()->getContent(), true)['data'];
    }

    protected function fillCart(): void
    {
        $this->client->jsonRequest('POST', '/api/v1/cart/items', ['productId' => $this->productId, 'quantity' => 2]);
        self::assertResponseIsSuccessful();
    }

    protected function webhook(array $intent, string $deliveryId = 'delivery-1', string $secret = self::SECRET, ?int $timestamp = null, ?string $header = null, string $suffix = '', ?string $sentDeliveryId = null, string $prefix = ''): void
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

    protected function reference(array $intent): ?string
    {
        return $this->em()->find(Payment::class, $intent['paymentId'])->getProviderReference();
    }

    protected function order(array $intent): CustomerOrder
    {
        return $this->em()->find(CustomerOrder::class, $intent['orderId']);
    }

    protected function stock(): int
    {
        return $this->em()->find(Product::class, $this->productId)->getStockQuantity();
    }
}
