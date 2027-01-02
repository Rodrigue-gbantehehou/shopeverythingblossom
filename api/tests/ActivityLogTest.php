<?php

namespace App\Tests;

use App\Activity\ActivityChainKeeper;
use App\Activity\ActivityFields;
use App\Activity\DeviceName;
use App\Entity\Category;
use App\Entity\ContactMessage;
use App\Entity\CustomerOrder;
use App\Entity\Permission;
use App\Entity\Product;
use App\Entity\ProductReview;
use App\Entity\Role;
use App\Entity\User;
use App\Security\AccessAreas;
use App\Tests\Support\CheckoutTestCase;
use App\Tests\Support\FakeFeexPay;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Component\Console\Tester\ApplicationTester;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

/** Who did what: complete, honest and readable, without any secret. */
final class ActivityLogTest extends CheckoutTestCase
{
    private const PASSWORD = 'Fictional-pass-42';
    private const PHONE = 'Mozilla/5.0 (Linux; Android 10; K) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/131.0.0.0 Mobile Safari/537.36';
    private string $token;
    /** @var list<string> */
    private array $files = [];

    protected function setUp(): void
    {
        parent::setUp();
        $connection = $this->em()->getConnection();
        $connection->executeStatement('UPDATE user_account SET active = 0');
        foreach (['refresh_token', 'campaign_banner_translation', 'campaign_banner', 'coupon_translation', 'coupon', 'product_image_translation', 'product_image'] as $table) $connection->executeStatement("DELETE FROM $table");
        static::getContainer()->get('cache.app')->clear();
        [, $this->token] = $this->person('owner@example.test', true);
        $this->emptyLog();
    }

    protected function tearDown(): void
    {
        foreach ($this->files as $file) if (is_file($file)) unlink($file);
        parent::tearDown();
    }

    /** Adding an entity or a field without deciding whether it is logged fails here. */
    public function testEveryStoredFieldHasADecision(): void
    {
        foreach ($this->em()->getMetadataFactory()->getAllMetadata() as $metadata) {
            $class = $metadata->getName();
            if (in_array($class, ActivityFields::IGNORED, true)) continue;
            self::assertArrayHasKey($class, ActivityFields::ENTITIES, "$class: log it or list it in ActivityFields::IGNORED.");
            [, , $logged, $left] = ActivityFields::ENTITIES[$class];
            self::assertEqualsCanonicalizing([...$metadata->getFieldNames(), ...$metadata->getAssociationNames()], [...array_keys($logged), ...$left], "$class: each field must be logged or left out on purpose.");
        }
    }

    /** Adding a write route to the administration without a line in the log, or without a case below, fails here. */
    public function testEveryAdministrationWriteLeavesALine(): void
    {
        $cases = $this->writeCases();
        $routes = [];
        foreach (static::getContainer()->get('router')->getRouteCollection() as $route) {
            if (!str_starts_with($route->getPath(), '/api/v1/admin')) continue;
            foreach ($route->getMethods() === [] ? ['ANY'] : array_diff($route->getMethods(), ['GET', 'HEAD', 'OPTIONS']) as $method) $routes[] = $method.' '.substr($route->getPath(), 13);
        }
        self::assertGreaterThan(30, count($routes));
        self::assertEqualsCanonicalizing($routes, array_keys($cases), 'Each write route of the administration needs a case in this test.');

        foreach ($cases as $route => $case) {
            $request = $case();
            if ($request !== null) {
                $this->emptyLog();
                $this->admin(strstr($route, ' ', true), ...$request);
            }
            self::assertTrue($this->client->getResponse()->isSuccessful(), $route.' '.$this->client->getResponse()->getContent());
            $lines = $this->lines();
            self::assertNotSame([], $lines, "$route saved something without a line in the activity log.");
            self::assertSame(['admin', 'team', 'owner@example.test'], [$lines[0]['source'], $lines[0]['actor_type'], $lines[0]['actor_email']], $route);
            self::assertSame('127.0.0.1', $lines[0]['ip'], $route);
        }
    }

    /** @return array<string, \Closure(): (array{0: string, 1?: array<string, mixed>}|null)> prepares, then gives the path and the body */
    private function writeCases(): array
    {
        $text = static fn (string $word): array => ['en' => ['title' => $word, 'body' => $word, 'question' => $word, 'answer' => $word, 'heading' => $word, 'name' => $word, 'label' => $word, 'subject' => $word, 'altText' => $word, 'callToActionLabel' => $word, 'callToActionReference' => 'shop']];
        $name = static fn (string $prefix): string => $prefix.bin2hex(random_bytes(4));
        $new = fn (string $path, array $body): string => $this->admin('POST', $path, $body)['data']['id'] ?? self::fail($path.' '.$this->client->getResponse()->getContent());
        $product = fn (array $extra = []): array => $extra + ['slug' => $name('product-'), 'active' => true, 'featured' => false, 'categoryIds' => [], 'translations' => ['en' => ['name' => 'Fictional balm']], 'priceMinor' => 5000, 'stockQuantity' => 4];
        $category = fn (array $extra = []): array => $extra + ['slug' => $name('category-'), 'active' => true, 'parentId' => null, 'icon' => 'sparkles', 'translations' => ['en' => ['name' => 'Fictional shelf']]];
        $coupon = fn (array $extra = []): array => $extra + ['code' => strtoupper($name('C')), 'discountType' => 'percent', 'discountValue' => 10, 'currency' => null, 'startsAt' => null, 'endsAt' => null, 'usageLimit' => null, 'active' => true, 'translations' => ['en' => ['label' => 'Fictional offer']]];
        $campaign = fn (string $title): array => ['name' => $title, 'translations' => ['en' => ['subject' => $title, 'body' => $title], 'fr' => ['subject' => $title, 'body' => $title]]];
        $image = fn (): array => ['path' => '/media/'.$this->mediaFile(), 'position' => 0, 'cover' => true, 'translations' => ['en' => ['altText' => 'Fictional photo']]];
        $role = fn (): array => $this->admin('POST', '/roles', ['name' => $name('Role '), 'access' => ['orders' => 'view']])['data'];

        return [
            'POST /products' => fn (): array => ['/products', $product()],
            'PUT /products/{id}' => fn (): array => ['/products/'.$new('/products', $product()), $product(['priceMinor' => 4500])],
            'PATCH /products/{id}/stock' => fn (): array => ['/products/'.$this->productId.'/stock', ['stockQuantity' => 3]],
            'POST /products/{productId}/images' => fn (): array => ['/products/'.$this->productId.'/images', $image()],
            'PUT /product-images/{id}' => fn (): array => ['/product-images/'.$new('/products/'.$this->productId.'/images', $image()), ['position' => 3] + $image()],
            'DELETE /product-images/{id}' => fn (): array => ['/product-images/'.$new('/products/'.$this->productId.'/images', $image())],
            'POST /categories' => fn (): array => ['/categories', $category()],
            'PUT /categories/{id}' => fn (): array => ['/categories/'.$new('/categories', $category()), $category(['active' => false])],
            'POST /orders/{orderId}/shipments' => fn (): array => ['/orders/'.$this->paidOrder().'/shipments', ['methodCode' => 'home', 'costMinor' => 1000, 'currency' => 'XOF']],
            'POST /orders/{id}/cancellation' => fn (): array => ['/orders/'.$this->paidOrder().'/cancellation', ['reason' => 'Fictional reason', 'expectedStatus' => 'processing']],
            'POST /orders/{id}/refunds' => function (): array {
                $intent = $this->pay('0197000000');
                $this->poll($intent);
                $this->admin('POST', '/orders/'.$intent['orderId'].'/cancellation', ['reason' => 'Fictional reason', 'expectedStatus' => 'processing']);

                return ['/orders/'.$intent['orderId'].'/refunds', ['paymentId' => $intent['paymentId'], 'amountMinor' => 4000, 'refundedOn' => date('Y-m-d'), 'method' => 'cash']];
            },
            'PUT /shipments/{id}' => fn (): array => ['/shipments/'.$new('/orders/'.$this->paidOrder().'/shipments', ['methodCode' => 'home', 'costMinor' => 1000, 'currency' => 'XOF']), ['status' => 'shipped', 'carrier' => 'Fictional carrier']],
            'PUT /customers/{id}' => fn (): array => ['/customers/'.$this->person($name('buyer').'@example.test')[0], ['active' => false]],
            'PUT /contact-messages/{id}' => function (): array {
                $message = new ContactMessage('Awa', 'awa@example.test', 'Fictional question', 'Private words', 'fr');
                $this->save($message);

                return ['/contact-messages/'.$message->getId(), ['status' => 'read']];
            },
            'PUT /reviews/{id}' => function (): array {
                $em = $this->em();
                $review = new ProductReview($em->find(Product::class, $this->productId), 5, 'en', 'Private words');
                $em->persist($review);
                $em->flush();

                return ['/reviews/'.$review->getId(), ['status' => 'approved']];
            },
            'POST /pages' => fn (): array => ['/pages', ['key' => $name('page-'), 'published' => false, 'translations' => $text('First')]],
            'PUT /pages/{id}' => fn (): array => ['/pages/'.$new('/pages', ['key' => $name('page-'), 'translations' => $text('First')]), ['published' => true, 'translations' => $text('Second')]],
            'POST /faqs' => fn (): array => ['/faqs', ['position' => 1, 'published' => false, 'translations' => $text('First')]],
            'PUT /faqs/{id}' => fn (): array => ['/faqs/'.$new('/faqs', ['position' => 1, 'translations' => $text('First')]), ['position' => 1, 'published' => false, 'translations' => $text('Second')]],
            'POST /banners' => fn (): array => ['/banners', ['kind' => 'message', 'position' => 0, 'active' => false, 'translations' => $text('First')]],
            'PUT /banners/{id}' => fn (): array => ['/banners/'.$new('/banners', ['kind' => 'message', 'position' => 0, 'active' => false, 'translations' => $text('First')]), ['kind' => 'message', 'position' => 2, 'active' => false, 'translations' => $text('Second')]],
            'DELETE /banners/{id}' => fn (): array => ['/banners/'.$new('/banners', ['kind' => 'message', 'position' => 0, 'active' => false, 'translations' => $text('First')])],
            'POST /media' => function (): null {
                $path = tempnam(sys_get_temp_dir(), 'media');
                file_put_contents($path, self::png());
                $this->emptyLog();
                $this->client->request('POST', '/api/v1/admin/media', files: ['file' => new UploadedFile($path, 'photo.png', 'image/png', null, true)], server: ['HTTP_AUTHORIZATION' => 'Bearer '.$this->token]);
                $this->files[] = self::mediaFolder().'/'.basename((string) (json_decode((string) $this->client->getResponse()->getContent(), true)['data']['path'] ?? 'none'));

                return null;
            },
            'DELETE /media/{name}' => fn (): array => ['/media/'.$this->mediaFile()],
            'POST /coupons' => fn (): array => ['/coupons', $coupon()],
            'PUT /coupons/{id}' => fn (): array => ['/coupons/'.$new('/coupons', $coupon()), $coupon(['discountValue' => 20])],
            'POST /newsletter/campaigns' => fn (): array => ['/newsletter/campaigns', $campaign('First')],
            'PUT /newsletter/campaigns/{id}' => fn (): array => ['/newsletter/campaigns/'.$new('/newsletter/campaigns', $campaign('First')), $campaign('Second')],
            'PUT /commerce-settings' => fn (): array => ['/commerce-settings', ['checkoutEnabled' => false]],
            'PUT /order-alerts' => fn (): array => ['/order-alerts', ['enabled' => true, 'recipients' => ['stock@example.test'], 'locale' => 'fr']],
            'POST /order-alerts/test' => fn (): array => ['/order-alerts/test'],
            'POST /roles' => fn (): array => ['/roles', ['name' => $name('Role '), 'access' => ['orders' => 'view']]],
            'PUT /roles/{id}' => function () use ($role): array {
                $created = $role();

                return ['/roles/'.$created['id'], ['name' => $created['name'], 'active' => true, 'access' => ['orders' => 'manage'], 'version' => $created['version']]];
            },
            'POST /roles/{id}/members' => function () use ($role, $name): array {
                $email = $name('member').'@example.test';
                $this->person($email);

                return ['/roles/'.$role()['id'].'/members', ['email' => $email]];
            },
            'DELETE /roles/{id}/members/{userId}' => function () use ($role, $name): array {
                $id = $role()['id'];
                $email = $name('member').'@example.test';
                [$userId] = $this->person($email);
                $this->admin('POST', "/roles/$id/members", ['email' => $email]);

                return ["/roles/$id/members/$userId"];
            },
            'PUT /users/{id}/roles' => function () use ($role, $name): array {
                $id = $role()['id'];
                $email = $name('member').'@example.test';
                [$userId] = $this->person($email);
                $member = $this->admin('GET', '/users/lookup?email='.rawurlencode($email))['data'];

                return ["/users/$userId/roles", ['roleIds' => [$id], 'version' => $member['version'] ?? null]];
            },
            'DELETE /activity/sessions/{id}' => function (): array {
                $this->person('second@example.test', true);
                $this->login('second@example.test');

                return ['/activity/sessions/'.$this->em()->getConnection()->fetchOne('SELECT t.family_id FROM refresh_token t JOIN user_account u ON u.id = t.user_id WHERE u.email = ? AND t.revoked_at IS NULL', ['second@example.test'])];
            },
        ];
    }

    public function testAPriceChangeSaysWhoWhatBeforeAndAfter(): void
    {
        $body = ['slug' => 'fictional-soap', 'active' => true, 'featured' => false, 'categoryIds' => [], 'translations' => ['en' => ['name' => 'Fictional soap']], 'priceMinor' => 2500, 'promotionPriceMinor' => 2000, 'stockQuantity' => 10];
        $this->admin('PUT', '/products/'.$this->productId, $body);
        $this->emptyLog();
        $body['priceMinor'] = 2300;
        $this->admin('PUT', '/products/'.$this->productId, $body);
        self::assertResponseIsSuccessful();
        [$line] = $this->lines();
        self::assertSame(['catalog', 'updated', 'product', $this->productId, 'Fictional soap', 'Everything'], [$line['category'], $line['action'], $line['object_type'], $line['object_id'], $line['object_label'], $line['actor_roles']]);
        self::assertSame([['field' => 'priceMinor', 'kind' => 'money', 'before' => 2500, 'after' => 2300, 'currency' => 'XOF']], $line['changes']);

        // Saving again without a change is not an event.
        $this->emptyLog();
        $this->admin('PUT', '/products/'.$this->productId, $body);
        self::assertResponseIsSuccessful();
        self::assertSame([], $this->lines());
    }

    public function testCountryPricesAreCheckedSavedAndLoggedInTheirCurrency(): void
    {
        $body = ['slug' => 'fictional-soap', 'active' => true, 'featured' => false, 'categoryIds' => [], 'translations' => ['en' => ['name' => 'Fictional soap']], 'priceMinor' => 2500, 'promotionPriceMinor' => 2000, 'stockQuantity' => 10];
        $this->admin('PUT', '/products/'.$this->productId, $body);
        $this->emptyLog();
        // FeexPay only takes whole naira.
        $this->admin('PUT', '/products/'.$this->productId, $body + ['priceNgnMinor' => 590_050]);
        self::assertResponseStatusCodeSame(422);
        $this->admin('PUT', '/products/'.$this->productId, $body + ['priceNgnMinor' => 590_000, 'priceGhsMinor' => 4_900]);
        self::assertResponseIsSuccessful();
        $saved = json_decode((string) $this->client->getResponse()->getContent(), true)['data'];
        self::assertSame([590_000, 4_900], [$saved['priceNgnMinor'], $saved['priceGhsMinor']]);
        [$line] = $this->lines();
        self::assertSame(['priceNgnMinor' => 'NGN', 'priceGhsMinor' => 'GHS'], array_column($line['changes'], 'currency', 'field'));
    }

    public function testLongTextsKeepThePartThatChanged(): void
    {
        $long = str_repeat('é', 5000);
        $change = ActivityFields::change('body.fr', 'text', $long.' old end', $long.' new end');
        self::assertStringEndsWith(' old end', $change['before']);
        self::assertStringEndsWith(' new end', $change['after']);
        self::assertLessThan(210, mb_strlen($change['after']));
    }

    public function testRoleChangesAreReadable(): void
    {
        $role = $this->admin('POST', '/roles', ['name' => 'Sellers', 'access' => ['orders' => 'view']])['data'];
        self::assertSame([['name', null, 'Sellers'], ['active', null, true], ['access.orders', null, 'view']], $this->changes());
        $this->emptyLog();
        $this->admin('PUT', '/roles/'.$role['id'], ['name' => 'Sellers', 'active' => true, 'access' => ['orders' => 'manage'], 'version' => $role['version']]);
        self::assertSame([['access.orders', 'view', 'manage']], $this->changes());
        $this->emptyLog();
        $this->person('seller@example.test');
        $this->emptyLog();
        $this->admin('POST', '/roles/'.$role['id'].'/members', ['email' => 'seller@example.test']);
        self::assertSame([['assignedRoles', [], ['Sellers']]], $this->changes());
        self::assertSame(['team', 'seller@example.test'], [$this->lines()[0]['category'], $this->lines()[0]['object_label']]);
    }

    public function testSignInsAndOutsAreLoggedWithThePhone(): void
    {
        $this->person('buyer@example.test');
        $this->emptyLog();
        $session = $this->login('buyer@example.test', ['deviceModel' => 'SM-A155F']);
        [$line] = $this->lines();
        self::assertSame(['signin', 'login', 'customer', 'buyer@example.test', '127.0.0.1', 'SM-A155F · Chrome 131', null], [$line['category'], $line['action'], $line['actor_type'], $line['actor_email'], $line['ip'], $line['device'], $line['country']]);

        $this->client->request('POST', '/api/v1/auth/refresh', server: ['HTTP_X_CSRF_TOKEN' => $session['csrfToken'], 'HTTPS' => 'on', 'HTTP_USER_AGENT' => self::PHONE]);
        self::assertResponseIsSuccessful();
        $renewed = json_decode((string) $this->client->getResponse()->getContent(), true)['data'];
        self::assertCount(1, $this->lines(), 'A session that goes on is not a new sign-in.');
        self::assertSame(['SM-A155F · Chrome 131', 1], [$this->em()->getConnection()->fetchOne('SELECT device FROM refresh_token WHERE revoked_at IS NULL'), (int) $this->em()->getConnection()->fetchOne('SELECT COUNT(DISTINCT started_at) FROM refresh_token')]);

        $this->client->request('POST', '/api/v1/auth/logout', server: ['HTTP_X_CSRF_TOKEN' => $renewed['csrfToken'], 'HTTPS' => 'on']);
        self::assertResponseIsSuccessful();
        self::assertSame(['logout', 'buyer@example.test'], [$this->lines()[0]['action'], $this->lines()[0]['actor_email']]);
    }

    public function testRefusedSignInsHideUnknownAddressesAndDoNotFloodTheLog(): void
    {
        $this->login('owner@example.test', ['password' => 'wrong-secret-value'], false);
        $this->login('somebody@unknown.test', ['password' => 'wrong-secret-value'], false);
        [$unknown, $known] = $this->lines();
        self::assertSame(['login_failed', 'team', 'owner@example.test'], [$known['action'], $known['actor_type'], $known['actor_email']]);
        self::assertSame(['login_failed', 'visitor', 'so…@unknown.test', null], [$unknown['action'], $unknown['actor_type'], $unknown['actor_email'], $unknown['actor_id']]);
        for ($i = 0; $i < 9; $i++) $this->login('owner@example.test', ['password' => 'wrong-secret-value'], false);
        self::assertResponseStatusCodeSame(429);
        self::assertSame(1, count(array_filter($this->lines(), static fn (array $line): bool => $line['action'] === 'login_blocked')));
        self::assertStringNotContainsString('wrong-secret-value', $this->dump());
    }

    public function testASignInWorksWhenTheLogIsUnavailable(): void
    {
        $this->person('buyer@example.test');
        $connection = $this->em()->getConnection();
        $connection->executeStatement('RENAME TABLE activity_log TO activity_log_away');
        try {
            $this->login('buyer@example.test');
            $this->login('buyer@example.test', ['password' => 'wrong'], false);
            self::assertResponseStatusCodeSame(401);
            // The opposite for the administration: nothing is changed without its line.
            $this->admin('PATCH', '/products/'.$this->productId.'/stock', ['stockQuantity' => 77]);
            self::assertResponseStatusCodeSame(500);
        } finally {
            $connection->executeStatement('RENAME TABLE activity_log_away TO activity_log');
        }
        $this->boot();
        self::assertSame(10, $this->stock());
    }

    public function testPasswordsAreLoggedWithoutTheirValue(): void
    {
        [$id, $token] = $this->person('buyer@example.test');
        $this->emptyLog();
        $this->client->jsonRequest('PATCH', '/api/v1/account/password', ['currentPassword' => self::PASSWORD, 'newPassword' => 'Another-fictional-pass-43'], ['HTTP_AUTHORIZATION' => 'Bearer '.$token]);
        self::assertResponseIsSuccessful();
        self::assertSame([['password_changed', 'buyer@example.test', []]], array_map(static fn (array $line): array => [$line['action'], $line['actor_email'], $line['changes']], $this->lines()));

        $this->emptyLog();
        $this->client->jsonRequest('POST', '/api/v1/auth/forgot-password', ['email' => 'owner@example.test']);
        $this->client->jsonRequest('POST', '/api/v1/auth/forgot-password', ['email' => 'nobody@example.test']);
        self::assertSame([['password_refused', 'visitor', 'no…@example.test'], ['password_requested', 'team', 'owner@example.test']], array_map(static fn (array $line): array => [$line['action'], $line['actor_type'], $line['actor_email']], $this->lines()));

        $this->emptyLog();
        $em = $this->em();
        $em->getConnection()->executeStatement('UPDATE user_account SET password_reset_token_hash = ?, password_reset_expires_at = ? WHERE id = ?', [hash('sha256', str_repeat('ab', 32)), (new \DateTimeImmutable('+1 hour'))->format('Y-m-d H:i:s'), $id]);
        $this->client->jsonRequest('POST', '/api/v1/auth/reset-password', ['token' => str_repeat('ab', 32), 'password' => 'Third-fictional-pass-44']);
        self::assertResponseIsSuccessful();
        self::assertSame([['password_changed', 'customer', 'buyer@example.test']], array_map(static fn (array $line): array => [$line['action'], $line['actor_type'], $line['actor_email']], $this->lines()));
        foreach (['fictional-pass', '$2y$', '$argon', str_repeat('ab', 32), hash('sha256', str_repeat('ab', 32))] as $secret) self::assertStringNotContainsString($secret, $this->dump());
    }

    public function testAnOrderAndItsPaymentsAreFollowed(): void
    {
        $intent = $this->pay('0166000000');
        $number = $this->order($intent)->getOrderNumber();
        $lines = array_reverse($this->lines());
        self::assertSame([['created', 'order'], ['created', 'payment']], array_map(static fn (array $line): array => [$line['action'], $line['object_type']], array_slice($lines, 0, 2)));
        self::assertSame(['shop', 'customer', 'awa@example.test', $number], [$lines[0]['source'], $lines[0]['actor_type'], $lines[0]['actor_email'], $lines[0]['object_label']]);
        self::assertContains(['items', null, ['2 × Fictional soap']], array_map(static fn (array $change): array => [$change['field'], $change['before'], $change['after']], $lines[0]['changes']));
        self::assertStringNotContainsString('0166000000', $this->dump(), 'The phone used to pay is not copied.');

        $this->emptyLog();
        FakeFeexPay::settle($this->reference($intent), 'SUCCESSFUL');
        $this->webhook($intent);
        self::assertResponseStatusCodeSame(204);
        foreach ($this->lines() as $line) self::assertSame(['webhook', 'system', null, null, $number], [$line['source'], $line['actor_type'], $line['actor_email'], $line['ip'], $line['object_label']]);
        self::assertContains(['status', 'pending', 'paid'], $this->changes('payment'));
        self::assertContains(['status', 'pending', 'processing'], $this->changes('order'));
    }

    public function testTheScheduledTaskSignsAsTheSystem(): void
    {
        $intent = $this->pay('0166000000');
        $this->emptyLog();
        $this->em()->getConnection()->executeStatement('UPDATE payment SET expires_at = ?', [(new \DateTimeImmutable('-1 minute'))->format('Y-m-d H:i:s')]);
        $this->console('app:payments:expire-pending');
        $number = $this->order($intent)->getOrderNumber();
        $lines = array_filter($this->lines(), static fn (array $line): bool => $line['object_label'] === $number);
        self::assertNotSame([], $lines);
        foreach ($lines as $line) self::assertSame(['schedule', 'system'], [$line['source'], $line['actor_type']]);
        self::assertContains(['status', 'pending', 'payment_expired'], $this->changes('order'));
    }

    public function testAChangedOrRemovedLineIsFound(): void
    {
        for ($quantity = 1; $quantity <= 5; $quantity++) $this->admin('PATCH', '/products/'.$this->productId.'/stock', ['stockQuantity' => $quantity]);
        $connection = $this->em()->getConnection();
        $keeper = fn (): array => static::getContainer()->get(ActivityChainKeeper::class)->verify()['problems'];
        self::assertSame(5, (int) $connection->fetchOne('SELECT COUNT(*) FROM activity_log WHERE seq IS NOT NULL'), 'Each line is linked as soon as the answer has left.');
        self::assertSame([], $keeper());
        [$third, $last] = [$connection->fetchAssociative('SELECT * FROM activity_log WHERE seq = 3'), $connection->fetchAssociative('SELECT * FROM activity_log WHERE seq = 5')];

        foreach (['actor_email' => 'innocent@example.test', 'occurred_at' => '2026-01-01 00:00:00', 'changes' => '[]', 'ip' => '10.0.0.1', 'object_label' => 'Other'] as $column => $value) {
            $connection->update('activity_log', [$column => $value], ['id' => $third['id']]);
            self::assertCount(1, $keeper(), $column);
            $connection->update('activity_log', [$column => $third[$column]], ['id' => $third['id']]);
        }
        $connection->delete('activity_log', ['id' => $third['id']]);
        self::assertStringContainsString('1 line(s) missing', $keeper()[0]);
        $connection->insert('activity_log', $third);
        $connection->delete('activity_log', ['id' => $last['id']]);
        self::assertStringContainsString('last lines are missing', $keeper()[0]);
        $connection->insert('activity_log', $last);
        self::assertSame([], $keeper());
        $connection->executeStatement('UPDATE activity_chain SET head_seq = 4');
        self::assertNotSame([], $keeper());
        self::assertSame(1, $this->console('app:activity:verify'));
    }

    public function testOnlyLinesOlderThanTwelveMonthsAreRemoved(): void
    {
        for ($quantity = 1; $quantity <= 4; $quantity++) $this->admin('PATCH', '/products/'.$this->productId.'/stock', ['stockQuantity' => $quantity]);
        $keeper = static::getContainer()->get(ActivityChainKeeper::class);
        self::assertSame(0, $keeper->purge());
        self::assertSame(4, $keeper->purge(new \DateTimeImmutable('+1 minute')));
        self::assertSame(['log_purged', 'system', [['lines', null, 4]]], [$this->lines()[0]['action'], $this->lines()[0]['actor_type'], $this->changes()]);
        $this->admin('PATCH', '/products/'.$this->productId.'/stock', ['stockQuantity' => 9]);
        self::assertSame([], $keeper->verify()['problems']);
        self::assertSame(2, $keeper->verify()['lines']);
        self::assertSame(0, $this->console('app:activity:verify'));
    }

    public function testReadingFilteringAndExporting(): void
    {
        $this->admin('PATCH', '/products/'.$this->productId.'/stock', ['stockQuantity' => 8]);
        $this->admin('PUT', '/order-alerts', ['enabled' => false, 'recipients' => ['stock@example.test'], 'locale' => 'en']);
        $this->login('owner@example.test');
        $count = fn (string $query): int => $this->admin('GET', '/activity?'.$query)['data']['total'];
        self::assertSame([3, 1, 1, 1], [$count(''), $count('type=catalog'), $count('q=soap'), $count('type=signin')]);
        self::assertSame([3, 3, 0, 0], [$count('person=team'), $count('person=owner@example.test'), $count('person=system'), $count('q=%25')]);
        $day = static fn (string $text): string => rawurlencode((new \DateTimeImmutable($text))->format('Y-m-d\TH:i:sP'));
        self::assertSame([3, 0, 0], [$count('from='.$day('-1 hour').'&to='.$day('+1 hour')), $count('from='.$day('+1 hour')), $count('to='.$day('-1 hour'))]);
        $page = $this->admin('GET', '/activity?size=2&page=2');
        self::assertSame([1, 2, ['owner@example.test'], '127.0.0.1', false], [count($page['data']['items']), $page['data']['pages'], $page['data']['people'], $page['data']['viewer']['ip'], $page['data']['viewer']['behindUnknownProxy']]);

        self::assertCount(1, $this->admin('GET', '/activity/export?type=catalog')['data']['items']);
        self::assertSame('log_exported', $this->lines()[0]['action']);
    }

    public function testAForwardedAddressIsNotBelievedWithoutATrustedProxy(): void
    {
        $this->client->request('GET', '/api/v1/admin/activity', server: ['HTTP_AUTHORIZATION' => 'Bearer '.$this->token, 'HTTP_X_FORWARDED_FOR' => '203.0.113.9']);
        $viewer = json_decode((string) $this->client->getResponse()->getContent(), true)['data']['viewer'];
        self::assertSame(['127.0.0.1', true], [$viewer['ip'], $viewer['behindUnknownProxy']]);
    }

    public function testOnlyTheRightOpensTheLogAndNothingChangesIt(): void
    {
        [, $other] = $this->person('other@example.test', true, ['activity.read']);
        foreach (['/activity', '/activity/export', '/activity/sessions'] as $path) {
            $this->admin('GET', $path, token: $other);
            self::assertResponseStatusCodeSame(403);
        }
        [, $reader] = $this->person('reader@example.test', true, ['roles.manage']);
        $this->admin('GET', '/activity/sessions', token: $reader);
        self::assertResponseIsSuccessful();
        $this->admin('DELETE', '/activity/sessions/00000000-0000-4000-8000-000000000000', token: $reader);
        self::assertResponseStatusCodeSame(403);
        foreach (static::getContainer()->get('router')->getRouteCollection() as $route) {
            if (str_starts_with($route->getPath(), '/api/v1/admin/activity') && $route->getMethods() !== ['GET']) self::assertSame('/api/v1/admin/activity/sessions/{id}', $route->getPath());
        }
    }

    public function testASessionOfTheTeamIsClosedOnTheServer(): void
    {
        $this->person('second@example.test', true);
        $this->person('buyer@example.test');
        $this->login('buyer@example.test');
        $second = $this->login('second@example.test', ['deviceModel' => 'Pixel 8']);
        $sessions = $this->admin('GET', '/activity/sessions')['data'];
        self::assertSame([['second@example.test', 'Pixel 8 · Chrome 131', false]], array_map(static fn (array $s): array => [$s['email'], $s['device'], $s['own']], $sessions), 'Buyers are not listed.');
        self::assertTrue($this->admin('GET', '/activity/sessions', token: $second['accessToken'])['data'][0]['current']);

        [, $weaker] = $this->person('weaker@example.test', true, ['orders.manage']);
        self::assertSame('account_stronger', $this->admin('DELETE', '/activity/sessions/'.$sessions[0]['id'], token: $weaker)['errors'][0]['code']);

        $this->admin('DELETE', '/activity/sessions/'.$sessions[0]['id']);
        self::assertResponseIsSuccessful();
        self::assertSame(['disconnected', 'owner@example.test', 'second@example.test'], [$this->lines()[0]['action'], $this->lines()[0]['actor_email'], $this->lines()[0]['object_label']]);
        $this->client->request('POST', '/api/v1/auth/refresh', server: ['HTTP_X_CSRF_TOKEN' => $second['csrfToken'], 'HTTPS' => 'on']);
        self::assertResponseStatusCodeSame(401);
        $this->admin('DELETE', '/activity/sessions/'.$sessions[0]['id']);
        self::assertResponseStatusCodeSame(404);
    }

    /** @return iterable<string, array{string, ?string, ?string}> */
    public static function devices(): iterable
    {
        yield 'phone that hides its model' => [self::PHONE, null, 'Android · Chrome 131'];
        yield 'phone that gave its model' => [self::PHONE, 'SM-A155F', 'SM-A155F · Chrome 131'];
        yield 'phone that writes its model' => ['Mozilla/5.0 (Linux; Android 14; TECNO KJ5 Build/UP1A) AppleWebKit/537.36 (KHTML, like Gecko) Version/4.0 Chrome/120.0 Mobile Safari/537.36', null, 'TECNO KJ5, Android 14 · Chrome 120'];
        yield 'iPhone' => ['Mozilla/5.0 (iPhone; CPU iPhone OS 18_1_1 like Mac OS X) AppleWebKit/605.1.15 (KHTML, like Gecko) Version/18.1 Mobile/15E148 Safari/604.1', null, 'iPhone, iOS 18.1 · Safari 18'];
        yield 'computer' => ['Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/131.0.0.0 Safari/537.36 Edg/131.0.0.0', null, 'Windows · Edge 131'];
        yield 'nothing' => ['', null, null];
        yield 'markup' => ['<script>alert(1)</script>', '=cmd|x', 'cmdx'];
    }

    #[DataProvider('devices')]
    public function testDevicesAreReadable(string $agent, ?string $model, ?string $expected): void
    {
        self::assertSame($expected, DeviceName::describe($agent, $model));
    }

    /** @param list<string> $without @return array{string, string} */
    private function person(string $email, bool $team = false, array $without = []): array
    {
        $em = $this->em();
        $user = $em->getRepository(User::class)->findOneBy(['email' => $email]) ?? new User($email);
        $roles = [];
        if ($team) {
            $roles[] = $role = new Role('test-'.bin2hex(random_bytes(6)), 'Everything');
            foreach (array_unique(array_merge(...array_map(AccessAreas::allCodes(...), array_keys(AccessAreas::AREAS)))) as $code) {
                if (!in_array($code, $without, true)) $role->addPermission($em->getRepository(Permission::class)->findOneBy(array_combine(['module', 'action'], explode('.', $code))));
            }
            $em->persist($role);
        }
        $user->setPassword(static::getContainer()->get(UserPasswordHasherInterface::class)->hashPassword($user, self::PASSWORD))->setActive(true)->replaceRoles($roles)->setEmailVerifiedAt(new \DateTimeImmutable());
        $em->persist($user);
        $em->flush();

        return [$user->getId(), static::getContainer()->get('lexik_jwt_authentication.jwt_manager')->create($user)];
    }

    /** @return array<string, mixed> */
    private function login(string $email, array $extra = [], bool $expected = true): array
    {
        $this->client->jsonRequest('POST', '/api/v1/auth/login', $extra + ['email' => $email, 'password' => self::PASSWORD], ['HTTP_USER_AGENT' => self::PHONE, 'HTTPS' => 'on']);
        if ($expected) self::assertResponseIsSuccessful();

        return json_decode((string) $this->client->getResponse()->getContent(), true)['data'] ?? [];
    }

    private function admin(string $method, string $path, array $body = [], ?string $token = null): ?array
    {
        $this->em();
        $this->client->jsonRequest($method, '/api/v1/admin'.$path, $body, ['HTTP_AUTHORIZATION' => 'Bearer '.($token ?? $this->token)]);

        return json_decode((string) $this->client->getResponse()->getContent(), true);
    }

    private function console(string $command): int
    {
        $application = new Application(static::getContainer()->get('kernel'));
        $application->setAutoExit(false);

        return (new ApplicationTester($application))->run(['command' => $command]);
    }

    private function save(object $entity): void
    {
        $em = $this->em();
        $em->persist($entity);
        $em->flush();
    }

    private function paidOrder(): string
    {
        $em = $this->em();
        $order = new CustomerOrder(strtoupper(bin2hex(random_bytes(6))), 'awa@example.test', 'XOF', 4000, 4000);
        $order->setStatus('processing');
        $em->persist($order);
        $em->flush();

        return $order->getId();
    }

    private static function mediaFolder(): string { return dirname(__DIR__).'/public/media'; }

    private static function png(): string { return (string) base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg=='); }

    /** Deleting the photo of a category would leave a hole in the shop. */
    public function testAPhotoUsedByACategoryIsKept(): void
    {
        $name = $this->mediaFile();
        $category = (new Category('fictional-'.bin2hex(random_bytes(4))))->setImagePath('/media/'.$name);
        $this->save($category);
        $this->admin('DELETE', '/media/'.$name);
        self::assertResponseStatusCodeSame(409);
        self::assertFileExists(self::mediaFolder().'/'.$name);

        $em = $this->em();
        $em->remove($em->find(Category::class, $category->getId()));
        $em->flush();
        $this->admin('DELETE', '/media/'.$name);
        self::assertResponseStatusCodeSame(204);
        self::assertFileDoesNotExist(self::mediaFolder().'/'.$name);
    }

    private function mediaFile(): string
    {
        $name = bin2hex(random_bytes(16)).'.png';
        if (!is_dir(self::mediaFolder())) mkdir(self::mediaFolder());
        file_put_contents($this->files[] = self::mediaFolder().'/'.$name, self::png());

        return $name;
    }

    private function emptyLog(): void
    {
        $this->em()->getConnection()->executeStatement('DELETE FROM activity_log');
        $this->em()->getConnection()->executeStatement("UPDATE activity_chain SET head_seq = 0, head_hash = '', anchor_seq = 0, anchor_hash = '', signature = ''");
    }

    /** @return list<array<string, mixed>> newest first */
    private function lines(): array
    {
        return array_map(static fn (array $line): array => ['changes' => json_decode($line['changes'], true)] + $line, $this->em()->getConnection()->fetchAllAssociative('SELECT * FROM activity_log ORDER BY id DESC'));
    }

    /** @return list<array{string, mixed, mixed}> */
    private function changes(?string $objectType = null): array
    {
        $lines = array_filter($this->lines(), static fn (array $line): bool => $objectType === null || $line['object_type'] === $objectType);

        return array_map(static fn (array $change): array => [$change['field'], $change['before'], $change['after']], array_merge(...array_column($lines, 'changes')));
    }

    private function dump(): string
    {
        return json_encode($this->em()->getConnection()->fetchAllAssociative('SELECT * FROM activity_log'), JSON_THROW_ON_ERROR);
    }
}
