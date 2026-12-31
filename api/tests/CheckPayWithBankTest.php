<?php

namespace App\Tests;

use App\Command\CheckPayWithBankCommand;
use App\Entity\CustomerOrder;
use App\Entity\Payment;
use App\Tests\Support\CheckoutTestCase;
use App\Tests\Support\FakeFeexPay;
use Symfony\Component\Console\Tester\CommandTester;

/** Diagnostic of "Pay with Bank", against a simulated FeexPay. */
final class CheckPayWithBankTest extends CheckoutTestCase
{
    private const REFUSED = [400, ['message' => 'partenaire request failed - Bad Request']];
    private const LINK = 'https://checkout.korapay.com/pay-with-bank/KPY-PAY-secret';
    private const ACCEPTED = [200, ['reference' => 'ref-accepted-1', 'status' => 'PENDING', 'message' => 'Accepted', 'payment_url' => self::LINK]];

    public function testEverythingRefusedGivesATextForFeexPay(): void
    {
        [$status, $display] = $this->check([self::REFUSED, self::REFUSED, self::REFUSED, self::REFUSED, self::REFUSED]);

        self::assertSame(1, $status);
        $bodies = array_column(FakeFeexPay::$requests, 'body');
        self::assertSame([['100033', 1000], ['100033', 5000], ['100004', 1000], ['305', 1000], ['100033', 1000]], array_map(static fn (array $body): array => [$body['bank_code'], $body['amount']], $bodies));
        self::assertSame(['shop' => 'shop_fake', 'amount' => 1000, 'bank_code' => '100033', 'redirect_url' => 'https://shopeverythingblossom.com/fr', 'first_name' => 'Client', 'last_name' => 'Test', 'email' => 'shop@example.test'], $bodies[0]);
        self::assertSame(['shop', 'amount', 'bank_code', 'redirect_url'], array_keys($bodies[4]));
        self::assertCount(5, array_unique(array_column(array_column(FakeFeexPay::$requests, 'headers'), 'idempotency-key')));
        self::assertStringContainsString('TOUT EST REFUSÉ', $display);
        self::assertSame(10, substr_count($display, 'HTTP 400 partenaire request failed - Bad Request'), 'Each answer is shown, then repeated in the text to copy.');
        foreach (['shop@example.test', 'test_key_fake', 'shop_fake'] as $private) self::assertStringNotContainsString($private, $display);
        self::assertSame([0, 0], [$this->em()->getRepository(CustomerOrder::class)->count([]), $this->em()->getRepository(Payment::class)->count([])]);
    }

    public function testStopsAtTheFirstAcceptedRequest(): void
    {
        [$status, $display] = $this->check([self::ACCEPTED]);

        self::assertSame(0, $status);
        self::assertCount(1, FakeFeexPay::$requests);
        self::assertStringContainsString('ACCEPTÉE à l’essai 1', $display);
        self::assertStringContainsString('ref-accepted-1', $display);
        self::assertStringContainsString('lien reçu', $display);
        self::assertStringNotContainsString('korapay', $display);
    }

    public function testAcceptedAtTheThirdRequest(): void
    {
        [$status, $display] = $this->check([self::REFUSED, self::REFUSED, self::ACCEPTED]);

        self::assertSame(0, $status);
        self::assertCount(3, FakeFeexPay::$requests);
        self::assertStringContainsString('ACCEPTÉE à l’essai 3', $display);
        self::assertStringContainsString('100004 de la documentation', $display);
    }

    public function testALostAnswerStopsEverything(): void
    {
        [$status, $display] = $this->check([self::REFUSED, 'timeout', self::ACCEPTED]);

        self::assertSame(1, $status);
        self::assertCount(2, FakeFeexPay::$requests);
        self::assertStringContainsString('résultat de cette demande est inconnu', $display);
    }

    public function testNothingLeavesWithoutConfirmation(): void
    {
        self::assertSame(0, $this->check([], 'no')[0]);
        self::assertSame(0, $this->check([], 'yes', interactive: false)[0]);
        self::assertSame(2, $this->check([], 'yes', email: null)[0]);
        self::assertSame([], FakeFeexPay::$requests);
    }

    /** @return array{int, string} */
    private function check(array $answers, string $reply = 'yes', bool $interactive = true, ?string $email = 'shop@example.test'): array
    {
        FakeFeexPay::$posts = $answers;
        $tester = new CommandTester(static::getContainer()->get(CheckPayWithBankCommand::class));
        $tester->setInputs([$reply]);
        $status = $tester->execute(['--pause' => '0'] + ($email === null ? [] : ['--email' => $email]), ['interactive' => $interactive]);

        return [$status, $tester->getDisplay()];
    }
}
