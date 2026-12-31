<?php

namespace App\Tests;

use App\Entity\Permission;
use App\Entity\Role;
use App\Entity\User;
use App\Service\OrderAlertSettingsService;
use App\Tests\Support\CheckoutTestCase;
use App\Tests\Support\FakeFeexPay;
use Symfony\Component\Mailer\Event\SentMessageEvent;
use Symfony\Component\Mime\Email;

/** An administrator cancels an order, then records the refund that was made outside the site. */
final class OrderCancellationTest extends CheckoutTestCase
{
    private const REASON = 'Client joint par téléphone';
    private string $token;
    /** @var list<Email> */
    private array $mailbox = [];

    protected function setUp(): void
    {
        parent::setUp();
        $connection = $this->em()->getConnection();
        foreach (["DELETE FROM user_account WHERE email LIKE '%@example.test'", "DELETE FROM user_role WHERE code LIKE 'test\\_%'"] as $sql) $connection->executeStatement($sql);
        $this->token = $this->login(['orders.read', 'orders.manage', 'dashboard.read']);
        $connection->executeStatement('TRUNCATE TABLE activity_log');
    }

    protected function boot(array $env = []): void
    {
        parent::boot($env);
        static::getContainer()->get('event_dispatcher')->addListener(SentMessageEvent::class, function (SentMessageEvent $event): void { $this->mailbox[] = $event->getMessage()->getOriginalMessage(); });
    }

    public function testUnpaidOrderIsCancelledAndItsStockReturnsOnce(): void
    {
        $intent = $this->pay('0197000005');
        self::assertSame(8, $this->stock());
        $data = $this->cancel($intent, 'pending')['data'];
        self::assertSame(['cancelled', false], [$data['status'], $data['canCancel']]);
        self::assertSame(10, $this->stock());
        self::assertFalse($data['payments'][0]['refundDue']);

        self::assertSame('order_changed', $this->cancel($intent, 'pending')['errors'][0]['code'], 'Second click.');
        self::assertSame('order_not_cancellable', $this->cancel($intent, 'cancelled')['errors'][0]['code']);
        self::assertSame(10, $this->stock());
        self::assertSame(1, $this->historyCount('cancelled'));

        // FeexPay then reports a failure: nothing changes.
        FakeFeexPay::settle($this->reference($intent), 'FAILED', 'Refus du client');
        $this->poll($intent);
        self::assertSame(['cancelled', 10], [$this->order($intent)->getStatus(), $this->stock()]);
    }

    public function testPaymentReceivedAfterTheCancellationIsToBeRefunded(): void
    {
        static::getContainer()->get(OrderAlertSettingsService::class)->save(['enabled' => true, 'recipients' => ['shop@example.test'], 'locale' => 'fr']);
        $intent = $this->pay('0197000005');
        $this->cancel($intent, 'pending');
        self::assertResponseIsSuccessful();
        $this->mailbox = [];

        FakeFeexPay::settle($this->reference($intent), 'SUCCESSFUL');
        $this->webhook($intent);
        self::assertResponseStatusCodeSame(204);
        $this->webhook($intent, 'delivery-2');
        $data = $this->show($intent);
        self::assertSame('cancelled_refund_due', $data['status']);
        self::assertTrue($data['payments'][0]['refundDue']);
        self::assertSame(10, $this->stock(), 'The articles stay on sale.');
        self::assertSame(1, $this->historyCount('cancelled_refund_due'));
        $subjects = array_map(static fn (Email $email): string => (string) $email->getSubject(), $this->mailbox);
        self::assertCount(2, $subjects);
        self::assertStringContainsString('À REMBOURSER', implode("\n", $subjects));
        self::assertStringNotContainsString('Nouvelle commande', implode("\n", $subjects));
        foreach ($this->mailbox as $email) self::assertStringContainsString('annulée', (string) $email->getHtmlBody());
    }

    public function testCustomerWhoJustPaidIsSeenBeforeAnythingIsClosed(): void
    {
        $intent = $this->pay('0197000005');
        FakeFeexPay::settle($this->reference($intent), 'SUCCESSFUL');
        $this->em()->getConnection()->executeStatement('UPDATE payment SET last_checked_at = NULL');
        self::assertSame('order_now_paid', $this->cancel($intent, 'pending')['errors'][0]['code']);
        self::assertSame(['processing', 8], [$this->order($intent)->getStatus(), $this->stock()]);
    }

    public function testUnreadablePaymentBlocksTheCancellation(): void
    {
        $intent = $this->pay('0197000005');
        FakeFeexPay::$transactions = [];
        $this->em()->getConnection()->executeStatement('UPDATE payment SET last_checked_at = NULL');
        self::assertSame('payment_unreadable', $this->cancel($intent, 'pending')['errors'][0]['code']);
        self::assertSame(['pending', 8], [$this->order($intent)->getStatus(), $this->stock()]);
    }

    public function testPaidOrderIsCancelledThenRefunded(): void
    {
        $intent = $this->paid();
        self::assertSame(4000, $this->dashboard()['salesByPeriod']['today']['totalMinor']);
        $this->mailbox = [];
        $sent = count(FakeFeexPay::$requests);

        $data = $this->cancel($intent, 'processing')['data'];
        self::assertSame(['cancelled_refund_due', 10], [$data['status'], $this->stock()]);
        self::assertSame('order_changed', $this->cancel($intent, 'processing')['errors'][0]['code']);
        self::assertSame(10, $this->stock());
        $dashboard = $this->dashboard();
        self::assertSame([0, [], []], [$dashboard['salesByPeriod']['today']['totalMinor'], $dashboard['salesByCurrency'], $dashboard['bestSellers']]);

        $payment = $data['payments'][0]['id'];
        foreach ([['amountMinor' => 0], ['method' => 'payout'], ['reference' => ' '], ['refundedOn' => 'hier'], ['amountMinor' => 4001], ['refundedOn' => '2999-01-01'], ['refundedOn' => '2020-01-01']] as $wrong) {
            $this->refund($intent, $wrong + ['paymentId' => $payment]);
            self::assertResponseStatusCodeSame(422, json_encode($wrong));
        }
        $data = $this->refund($intent, ['paymentId' => $payment])['data'];
        self::assertSame('refunded', $data['status']);
        self::assertSame(['amountMinor' => 4000, 'currency' => 'XOF', 'refundedOn' => date('Y-m-d'), 'method' => 'mobile_money', 'reference' => 'TX-1'], $data['payments'][0]['refund']);
        self::assertSame('already_refunded', $this->refund($intent, ['paymentId' => $payment])['errors'][0]['code']);
        self::assertSame(1, (int) $this->em()->getConnection()->fetchOne('SELECT COUNT(*) FROM order_refund'));

        self::assertCount($sent, array_filter(FakeFeexPay::$requests), 'Nothing is ever asked to FeexPay for a refund.');
        self::assertSame(['Commande', 'Remboursement'], array_map(static fn (Email $email): string => strtok((string) $email->getSubject(), ' '), $this->mailbox));
        foreach ($this->mailbox as $email) self::assertStringNotContainsString(self::REASON, $email->getHtmlBody().$email->getTextBody(), 'The reason stays in the store.');
        self::assertStringContainsString('TX-1', (string) $this->mailbox[1]->getTextBody());
    }

    public function testShippedOrderIsNotCancelled(): void
    {
        $intent = $this->paid();
        $shipment = fn (): string => $this->api('POST', '/orders/'.$intent['orderId'].'/shipments', ['methodCode' => 'moto', 'costMinor' => 0, 'currency' => 'XOF'])['data']['id'];
        [$first] = [$shipment(), $shipment()];
        $this->api('PUT', '/shipments/'.$first, ['status' => 'shipped']);
        self::assertSame('processing', $this->order($intent)->getStatus());
        self::assertSame('order_shipped', $this->cancel($intent, 'processing')['errors'][0]['code'], 'One parcel has left.');
        self::assertSame(8, $this->stock());
    }

    public function testCancelledOrderIsNotShipped(): void
    {
        $intent = $this->paid();
        $id = $this->api('POST', '/orders/'.$intent['orderId'].'/shipments', ['methodCode' => 'moto', 'costMinor' => 0, 'currency' => 'XOF'])['data']['id'];
        $this->cancel($intent, 'processing');
        self::assertResponseIsSuccessful();
        self::assertSame('order_not_shippable', $this->api('PUT', '/shipments/'.$id, ['status' => 'shipped'])['errors'][0]['code']);
        self::assertSame('order_not_shippable', $this->api('POST', '/orders/'.$intent['orderId'].'/shipments', ['methodCode' => 'moto', 'costMinor' => 0, 'currency' => 'XOF'])['errors'][0]['code']);
        self::assertSame('pending', $this->em()->getConnection()->fetchOne('SELECT status FROM shipment'));
    }

    public function testStockThatWasNeverTakenIsNotAdded(): void
    {
        // Expired, stock given back, then paid when nothing was left.
        $intent = $this->pay('0197000005');
        $this->em()->getConnection()->executeStatement("UPDATE payment SET expires_at = '2020-01-01 00:00:00'");
        static::getContainer()->get(\App\Service\PaymentReservationService::class)->expireDue();
        self::assertSame(10, $this->stock());
        $this->em()->getConnection()->executeStatement('UPDATE product SET stock_quantity = 0');
        FakeFeexPay::settle($this->reference($intent), 'SUCCESSFUL');
        $this->poll($intent);
        self::assertSame('paid_stock_review', $this->order($intent)->getStatus());
        $before = $this->stock();
        self::assertSame('cancelled_refund_due', $this->cancel($intent, 'paid_stock_review')['data']['status']);
        self::assertSame($before, $this->stock());
    }

    public function testSecondPaymentOfAValidOrderIsRefundedWithoutCancellingIt(): void
    {
        $intent = $this->paid();
        $connection = $this->em()->getConnection();
        $connection->executeStatement("UPDATE payment SET failure_code = 'refund_due'");
        $data = $this->refund($intent, ['paymentId' => $intent['paymentId'], 'method' => 'cash', 'reference' => null])['data'];
        self::assertSame('processing', $data['status'], 'The order stays to prepare.');
        self::assertFalse($data['payments'][0]['refundDue']);
        self::assertNull($data['payments'][0]['refund']['reference']);
    }

    public function testPaymentThatIsNotDueIsNotRefunded(): void
    {
        $intent = $this->paid();
        self::assertSame('refund_not_due', $this->refund($intent, ['paymentId' => $intent['paymentId']])['errors'][0]['code']);
        $this->fillCart();
        $other = $this->paid();
        $this->cancel($other, 'processing');
        $this->refund($other, ['paymentId' => $intent['paymentId']]);
        self::assertResponseStatusCodeSame(404, 'A payment of another order.');
    }

    public function testRightsAreChecked(): void
    {
        $intent = $this->paid();
        $this->token = $this->login(['orders.read']);
        $this->cancel($intent, 'processing');
        self::assertResponseStatusCodeSame(403);
        $this->refund($intent, ['paymentId' => $intent['paymentId']]);
        self::assertResponseStatusCodeSame(403);
        self::assertSame('processing', $this->order($intent)->getStatus());
    }

    public function testBothActionsAreInTheActivityLog(): void
    {
        $intent = $this->paid();
        $connection = $this->em()->getConnection();
        $connection->executeStatement('TRUNCATE TABLE activity_log');
        $this->cancel($intent, 'processing');
        $this->refund($intent, ['paymentId' => $intent['paymentId']]);
        $lines = $connection->fetchAllAssociative("SELECT * FROM activity_log WHERE source = 'admin'");
        $all = json_encode($lines, JSON_UNESCAPED_UNICODE);
        self::assertSame(['team'], array_values(array_unique(array_column($lines, 'actor_type'))));
        foreach ([self::REASON, 'cancelled_refund_due', 'refunded', 'order_refund', 'TX-1', 'mobile_money'] as $expected) self::assertStringContainsString($expected, $all);
    }

    public function testSimultaneousAdministratorsHaveASingleEffect(): void
    {
        $intent = $this->paid();
        $run = function (string $path, array $body): array {
            $script = sys_get_temp_dir().'/cancel-'.bin2hex(random_bytes(4)).'.php';
            file_put_contents($script, '<?php require '.var_export(dirname(__DIR__).'/vendor/autoload.php', true).'; (new Symfony\Component\Dotenv\Dotenv())->bootEnv('.var_export(dirname(__DIR__).'/.env', true).'); $k=new App\Kernel("test",true); $r=Symfony\Component\HttpFoundation\Request::create($argv[1],"POST",server:["CONTENT_TYPE"=>"application/json","HTTP_AUTHORIZATION"=>"Bearer ".$argv[2]],content:base64_decode($argv[3])); echo $k->handle($r)->getStatusCode();');
            $processes = $pipes = [];
            for ($i = 0; $i < 4; $i++) $processes[$i] = proc_open([PHP_BINARY, $script, '/api/v1/admin/orders/'.$path, $this->token, base64_encode(json_encode($body))], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes[$i], dirname(__DIR__), ['MAILER_DSN' => 'null://null', 'APP_ENV' => 'test'] + array_filter($_SERVER, 'is_string'));
            $codes = [];
            foreach ($processes as $i => $process) { $codes[] = substr(trim(stream_get_contents($pipes[$i][1])), -3); $errors = stream_get_contents($pipes[$i][2]); if (end($codes) === '500') self::fail($errors); proc_close($process); }
            unlink($script);
            sort($codes);

            return $codes;
        };
        self::assertSame(['200', '409', '409', '409'], $run($intent['orderId'].'/cancellation', ['reason' => self::REASON, 'expectedStatus' => 'processing']));
        self::assertSame(['cancelled_refund_due', 10], [$this->order($intent)->getStatus(), $this->stock()]);
        self::assertSame(['200', '409', '409', '409'], $run($intent['orderId'].'/refunds', $this->refundBody(['paymentId' => $intent['paymentId']])));
        self::assertSame(1, (int) $this->em()->getConnection()->fetchOne('SELECT COUNT(*) FROM order_refund'));
    }

    private function paid(): array
    {
        $intent = $this->pay('0197000000');
        self::assertSame('processing', $this->poll($intent)['orderStatus']);

        return $intent;
    }

    private function cancel(array $intent, string $expected): array
    {
        return $this->api('POST', '/orders/'.$intent['orderId'].'/cancellation', ['reason' => self::REASON, 'expectedStatus' => $expected]);
    }

    private function refund(array $intent, array $body): array
    {
        return $this->api('POST', '/orders/'.$intent['orderId'].'/refunds', $this->refundBody($body));
    }

    private function refundBody(array $body): array
    {
        return $body + ['amountMinor' => 4000, 'refundedOn' => date('Y-m-d'), 'method' => 'mobile_money', 'reference' => 'TX-1'];
    }

    private function show(array $intent): array { return $this->api('GET', '/orders/'.$intent['orderId'])['data']; }

    private function dashboard(): array { return $this->api('GET', '/dashboard')['data']; }

    private function historyCount(string $status): int
    {
        return (int) $this->em()->getConnection()->fetchOne('SELECT COUNT(*) FROM order_status_history WHERE status = ?', [$status]);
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

    private function api(string $method, string $path, array $body = []): array
    {
        $this->em();
        $this->client->jsonRequest($method, '/api/v1/admin'.$path, $body, ['HTTP_AUTHORIZATION' => 'Bearer '.$this->token]);

        return json_decode((string) $this->client->getResponse()->getContent(), true) ?? [];
    }
}
