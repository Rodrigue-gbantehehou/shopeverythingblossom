<?php

namespace App\Tests;

use App\Command\ExpirePendingPaymentsCommand;
use App\Entity\CmsPage;
use App\Entity\CmsPageTranslation;
use App\Entity\ContactMessage;
use App\Entity\CustomerOrder;
use App\Entity\OrderNotification;
use App\Entity\Permission;
use App\Entity\Product;
use App\Entity\ProductReview;
use App\Entity\Role;
use App\Entity\User;
use App\Service\OrderAlertSettingsService;
use App\Service\OrderNotificationSender;
use App\Tests\Support\CheckoutTestCase;
use App\Tests\Support\FakeFeexPay;
use Symfony\Component\Console\Tester\CommandTester;
use Symfony\Component\Mailer\Event\SentMessageEvent;
use Symfony\Component\Mime\Email;

/** What happens once an order is paid: e-mails, receipt, shipments and the matching admin screens. */
final class OrderFollowUpTest extends CheckoutTestCase
{
    /** Read before setUp() can change it. */
    private static ?string $mailer = null;
    /** @var list<Email> */
    private array $mailbox = [];

    protected function setUp(): void
    {
        self::$mailer ??= $_SERVER['MAILER_DSN'];
        parent::setUp();
        $connection = $this->em()->getConnection();
        foreach (["DELETE FROM user_account WHERE email LIKE '%@example.test'", "DELETE FROM user_role WHERE code LIKE 'test\\_%'", "DELETE FROM cms_page WHERE page_key = 'contact'"] as $sql) $connection->executeStatement($sql);
    }

    protected function tearDown(): void
    {
        $_SERVER['MAILER_DSN'] = $_ENV['MAILER_DSN'] = self::$mailer;
        parent::tearDown();
    }

    protected function boot(array $env = []): void
    {
        parent::boot($env);
        static::getContainer()->get('event_dispatcher')->addListener(SentMessageEvent::class, function (SentMessageEvent $event): void {
            $this->mailbox[] = $event->getMessage()->getOriginalMessage();
        });
    }

    public function testPaidOrderIsConfirmedInFrenchWithAReceipt(): void
    {
        $this->publishContactPage();
        $intent = $this->pay('0197000000');
        self::assertSame([], $this->sent(), 'Nothing is sent before the payment is confirmed.');
        $state = $this->poll($intent);
        self::assertSame($this->order($intent)->getOrderNumber(), $state['orderNumber']);

        $emails = $this->sent();
        self::assertCount(1, $emails, 'The store has no address yet: only the customer is written to.');
        $email = $emails[0];
        self::assertSame('awa@example.test', $email->getTo()[0]->getAddress());
        self::assertStringContainsString('Paiement reçu, commande '.$state['orderNumber'], (string) $email->getSubject());
        foreach ([(string) $email->getHtmlBody(), (string) $email->getTextBody()] as $body) {
            foreach ([$state['orderNumber'], 'Fictional soap', "4\u{A0}000\u{A0}F CFA", 'MTN MoMo', 'convenir de la livraison', '/fr/contact', 'joint à cet e-mail'] as $expected) self::assertStringContainsString($expected, $body);
            self::assertStringNotContainsStringIgnoringCase('facture', $body);
        }
        self::assertCount(1, $email->getAttachments());
        $attachment = $email->getAttachments()[0];
        self::assertSame('recu-paiement-'.$state['orderNumber'].'.pdf', $attachment->getFilename());
        self::assertStringStartsWith('%PDF-', $attachment->getBody());
    }

    public function testEnglishOrderIsConfirmedInEnglish(): void
    {
        $intent = $this->pay('0197000005');
        $this->em()->getConnection()->executeStatement("UPDATE customer_order SET locale = 'en'");
        FakeFeexPay::settle($this->reference($intent), 'SUCCESSFUL');
        $this->poll($intent);
        $email = $this->sent()[0];
        self::assertStringStartsWith('Payment received, order ', (string) $email->getSubject());
        self::assertStringContainsString("4,000\u{A0}F CFA", (string) $email->getHtmlBody());
        self::assertStringStartsWith('payment-receipt-', (string) $email->getAttachments()[0]->getFilename());
    }

    public function testEachEmailIsSentOnceWhoeverConfirmsThePayment(): void
    {
        $this->alerts(['shop@example.test']);
        $intent = $this->pay('0197000005');
        FakeFeexPay::settle($this->reference($intent), 'SUCCESSFUL');
        $this->webhook($intent);
        self::assertResponseIsSuccessful();
        $this->webhook($intent, 'delivery-2');
        $this->poll($intent);
        $this->runScheduledTask();
        self::assertSame(['awa@example.test', 'shop@example.test'], $this->recipients());
        self::assertSame(2, (int) $this->em()->getConnection()->fetchOne('SELECT COUNT(*) FROM order_notification WHERE sent_at IS NOT NULL'));
    }

    public function testParallelProcessesNeverSendTheSameEmailTwice(): void
    {
        $this->alerts(['shop@example.test']);
        $this->em()->getConnection()->executeStatement('UPDATE product SET stock_quantity = 100');
        for ($i = 0; $i < 6; $i++) {
            if ($i > 0) $this->fillCart();
            $this->poll($this->pay('0197000000'));
        }
        $this->em()->getConnection()->executeStatement('UPDATE order_notification SET sent_at = NULL, attempts = 0, next_attempt_at = ?', [date('Y-m-d H:i:s', time() - 60)]);
        $processes = $pipes = [];
        for ($i = 0; $i < 3; $i++) {
            $processes[$i] = proc_open([PHP_BINARY, 'bin/console', 'app:payments:expire-pending', '--env=test'], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes[$i], dirname(__DIR__), ['MAILER_DSN' => 'null://null', 'SHELL_VERBOSITY' => '0'] + array_filter($_SERVER, 'is_string'));
        }
        $sent = 0;
        foreach ($processes as $i => $process) {
            $output = stream_get_contents($pipes[$i][1]).stream_get_contents($pipes[$i][2]);
            self::assertSame(0, proc_close($process), $output);
            self::assertSame(1, preg_match('/Sent order e-mails: (\d+)/', $output, $match), $output);
            $sent += (int) $match[1];
        }
        self::assertSame(12, $sent, 'Two e-mails for each of the six orders.');
        self::assertSame(12, (int) $this->em()->getConnection()->fetchOne('SELECT SUM(attempts) FROM order_notification WHERE sent_at IS NOT NULL'));
    }

    public function testStoreAlertEscapesTheCustomerDataAndLinksToTheOrder(): void
    {
        $this->alerts(['shop@example.test', 'second@example.test']);
        $payload = $this->payload('0197000000', 'mtn');
        $payload['address']['recipientName'] = 'Awa <script>alert(1)</script>';
        $intent = $this->post($payload)['data'];
        $this->poll($intent);
        [$customer, $store] = $this->sent();
        self::assertSame(['shop@example.test', 'second@example.test'], array_map(static fn ($to) => $to->getAddress(), $store->getTo()));
        $html = (string) $store->getHtmlBody();
        self::assertStringContainsString('Nouvelle commande payée', (string) $store->getSubject());
        self::assertStringNotContainsString('<script>', $html);
        foreach (['&lt;script&gt;', '+229 01 66 00 00 00', 'Rue fictive', 'Cotonou', '/fr/admin/orders/'.$intent['orderId']] as $expected) self::assertStringContainsString($expected, $html);
        self::assertStringNotContainsString('<script>', (string) $customer->getHtmlBody());
        self::assertSame([], $store->getAttachments());
    }

    public function testSecondPaymentIsClearlyFlagged(): void
    {
        $this->alerts(['shop@example.test'], 'en');
        $first = $this->pay('0197000005');
        $this->abandon($first);
        $this->poll($this->pay('0197000000'));
        FakeFeexPay::settle($this->reference($first), 'SUCCESSFUL');
        $before = count($this->sent());
        $this->poll($first);
        [$customer, $store] = array_slice($this->sent(), $before);
        self::assertStringStartsWith('Second paiement reçu', (string) $customer->getSubject());
        self::assertStringNotContainsString('convenir de la livraison', (string) $customer->getHtmlBody());
        self::assertStringStartsWith('REFUND DUE', (string) $store->getSubject());
        self::assertStringContainsString('do not ship it', (string) $store->getHtmlBody());
    }

    public function testMailFailureNeverBlocksThePaymentAndIsRetried(): void
    {
        $this->boot(['MAILER_DSN' => 'smtp://127.0.0.1:1']);
        $intent = $this->pay('0197000000');
        $state = $this->poll($intent);
        self::assertResponseIsSuccessful();
        self::assertSame(['paid', 'processing'], [$state['paymentStatus'], $state['orderStatus']]);
        $row = $this->em()->getConnection()->fetchAssociative('SELECT attempts, sent_at, next_attempt_at FROM order_notification');
        self::assertSame([1, null], [(int) $row['attempts'], $row['sent_at']]);
        self::assertGreaterThan(date('Y-m-d H:i:s'), $row['next_attempt_at']);

        $this->boot(['MAILER_DSN' => 'null://null']);
        self::assertSame(0, static::getContainer()->get(OrderNotificationSender::class)->sendDue(), 'Not before the delay.');
        $this->em()->getConnection()->executeStatement('UPDATE order_notification SET next_attempt_at = ?', [date('Y-m-d H:i:s', time() - 1)]);
        self::assertSame(1, static::getContainer()->get(OrderNotificationSender::class)->sendDue());
        self::assertSame(0, static::getContainer()->get(OrderNotificationSender::class)->sendDue());
    }

    public function testEmailLeavesWithoutTheReceiptWhenThePdfFails(): void
    {
        $directory = static::getContainer()->getParameter('kernel.cache_dir').'/dompdf';
        $moved = $directory.'-moved';
        if (is_dir($directory)) rename($directory, $moved);
        file_put_contents($directory, 'This file stops the PDF from being made.');
        try {
            $this->poll($this->pay('0197000000'));
            $emails = $this->sent();
        } finally {
            unlink($directory);
            if (is_dir($moved)) rename($moved, $directory);
        }
        self::assertCount(1, $emails);
        self::assertSame([], $emails[0]->getAttachments());
        self::assertStringContainsString("4\u{A0}000\u{A0}F CFA", (string) $emails[0]->getHtmlBody());
        self::assertStringNotContainsString('joint à cet e-mail', (string) $emails[0]->getHtmlBody());
    }

    public function testAlertSettingsAreProtectedValidatedAndTestable(): void
    {
        $this->client->request('GET', '/api/v1/admin/order-alerts');
        self::assertResponseStatusCodeSame(401);
        $reader = $this->login(['commerce_settings.read']);
        self::assertSame(['enabled' => false, 'recipients' => [], 'locale' => 'fr'], $this->api($reader, 'GET', '/order-alerts')['data']);
        $this->api($reader, 'PUT', '/order-alerts', ['enabled' => false, 'recipients' => [], 'locale' => 'fr']);
        self::assertResponseStatusCodeSame(403);

        $owner = $this->login(['commerce_settings.read', 'commerce_settings.manage']);
        $this->api($owner, 'POST', '/order-alerts/test');
        self::assertResponseStatusCodeSame(422);
        foreach ([['enabled' => true, 'recipients' => []], ['enabled' => true, 'recipients' => ['not-an-address']], ['enabled' => true, 'recipients' => ["a@example.test\nBcc: b@example.test"]], ['enabled' => false, 'recipients' => array_map(static fn (int $i) => "a$i@example.test", range(1, 6))]] as $invalid) {
            $this->api($owner, 'PUT', '/order-alerts', $invalid + ['locale' => 'fr']);
            self::assertResponseStatusCodeSame(422);
        }
        self::assertSame(['shop@example.test'], $this->api($owner, 'PUT', '/order-alerts', ['enabled' => true, 'recipients' => [' Shop@Example.test ', 'shop@example.test'], 'locale' => 'en'])['data']['recipients']);
        $this->api($owner, 'POST', '/order-alerts/test');
        self::assertResponseIsSuccessful();
        self::assertSame('Order alert test — Blossom Treasure Cosmetics', $this->sent()[0]->getSubject());
    }

    public function testOrderFollowsItsShipments(): void
    {
        $token = $this->login(['orders.read', 'orders.manage']);
        $unpaid = $this->pay('0197000005');
        $shipment = ['methodCode' => 'moto', 'costMinor' => 1000, 'currency' => 'XOF'];
        self::assertSame('order_not_shippable', $this->api($token, 'POST', '/orders/'.$unpaid['orderId'].'/shipments', $shipment)['errors'][0]['code']);

        FakeFeexPay::settle($this->reference($unpaid), 'SUCCESSFUL');
        $this->poll($unpaid);
        $first = $this->api($token, 'POST', '/orders/'.$unpaid['orderId'].'/shipments', $shipment)['data']['id'];
        $second = $this->api($token, 'POST', '/orders/'.$unpaid['orderId'].'/shipments', $shipment)['data']['id'];
        $status = function (string $id, string $value) use ($token, $unpaid): string {
            $this->api($token, 'PUT', '/shipments/'.$id, ['status' => $value, 'carrier' => 'Fictif', 'trackingNumber' => 'T1']);
            self::assertResponseIsSuccessful();
            return $this->order($unpaid)->getStatus();
        };
        $before = count($this->sent());
        self::assertSame('processing', $status($first, 'shipped'), 'One parcel is still waiting.');
        self::assertSame('shipped', $status($second, 'shipped'));
        self::assertSame('shipped', $status($first, 'delivered'));
        self::assertSame('delivered', $status($second, 'delivered'));
        self::assertCount($before + 4, $this->sent());
        self::assertSame('delivered', $status($second, 'delivered'));
        self::assertSame(1, (int) $this->em()->getConnection()->fetchOne("SELECT COUNT(*) FROM order_status_history WHERE status = 'delivered'"));
    }

    public function testMessagesAndReviewsCanBeReadInFull(): void
    {
        $em = $this->em();
        $message = new ContactMessage('Awa', 'awa@example.test', 'Question', str_repeat('Long message. ', 40), 'fr');
        $review = new ProductReview($em->find(Product::class, $this->productId), 4, 'fr', 'Texte complet', null, 'Titre');
        $em->persist($message);
        $em->persist($review);
        $em->flush();
        $this->api($this->login(['orders.read']), 'GET', '/contact-messages/'.$message->getId());
        self::assertResponseStatusCodeSame(403);
        $token = $this->login(['contact.read', 'reviews.read']);
        self::assertStringContainsString(str_repeat('Long message. ', 39), $this->api($token, 'GET', '/contact-messages/'.$message->getId())['data']['message']);
        $data = $this->api($token, 'GET', '/reviews/'.$review->getId())['data'];
        self::assertSame(['Titre', 'Texte complet', ['en' => 'Fictional soap']], [$data['title'], $data['content'], $data['productNames']]);
        $this->api($token, 'GET', '/reviews/'.$message->getId());
        self::assertResponseStatusCodeSame(404);
    }

    /** @return list<Email> every e-mail accepted by the mailer; the null transport delivers nothing */
    private function sent(): array
    {
        return $this->mailbox;
    }

    /** @return list<string> */
    private function recipients(): array
    {
        return array_map(static fn (Email $email): string => $email->getTo()[0]->getAddress(), $this->sent());
    }

    private function alerts(array $recipients, string $locale = 'fr'): void
    {
        static::getContainer()->get(OrderAlertSettingsService::class)->save(['enabled' => true, 'recipients' => $recipients, 'locale' => $locale]);
    }

    private function runScheduledTask(): void
    {
        self::assertSame(0, (new CommandTester(static::getContainer()->get(ExpirePendingPaymentsCommand::class)))->execute([]));
    }

    private function publishContactPage(): void
    {
        $em = $this->em();
        $page = (new CmsPage('contact'))->publish();
        $page->addTranslation(new CmsPageTranslation('en', 'Contact', "WhatsApp: +229 00\n\nFictional"));
        $em->persist($page);
        $em->flush();
    }

    /** @param list<string> $codes */
    private function login(array $codes): string
    {
        $em = $this->em();
        $user = (new User('admin-'.bin2hex(random_bytes(4)).'@example.test'))->setPassword('unused')->setActive(true);
        $user->setEmailVerifiedAt(new \DateTimeImmutable());
        $role = (new Role('test_'.bin2hex(random_bytes(4)), 'Test'))->setActive(true);
        foreach ($codes as $code) {
            [$module, $action] = explode('.', $code);
            $permission = $em->getRepository(Permission::class)->findOneBy(['module' => $module, 'action' => $action]) ?? new Permission($module, $action, $code);
            $em->persist($permission->setActive(true));
            $role->addPermission($permission);
        }
        $em->persist($role);
        $em->persist($user->addRole($role));
        $em->flush();

        return static::getContainer()->get('lexik_jwt_authentication.jwt_manager')->create($user);
    }

    private function api(string $token, string $method, string $path, array $body = []): array
    {
        $this->em();
        $this->client->jsonRequest($method, '/api/v1/admin'.$path, $body, ['HTTP_AUTHORIZATION' => 'Bearer '.$token]);

        return json_decode((string) $this->client->getResponse()->getContent(), true);
    }
}
