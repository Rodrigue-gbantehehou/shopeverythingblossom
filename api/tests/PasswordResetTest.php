<?php

namespace App\Tests;

use App\Command\CheckEmailCommand;
use App\Entity\Role;
use App\Entity\User;
use App\Service\TransactionalEmailSender;
use App\Tests\Support\CheckoutTestCase;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\Console\Tester\CommandTester;
use Symfony\Component\Mailer\Event\SentMessageEvent;
use Symfony\Component\Mailer\Exception\TransportException;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\Mime\Email;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

/** Forgotten password, from the request to the new sign-in, and what happens when e-mails cannot leave. */
final class PasswordResetTest extends CheckoutTestCase
{
    private const SMTP = 'smtps://shop%40example.test:secret@mail.example.test:465';
    /** @var list<Email> */
    private array $mailbox = [];

    protected function setUp(): void
    {
        parent::setUp();
        $connection = $this->em()->getConnection();
        foreach (["DELETE FROM user_account WHERE email LIKE '%@example.test'", "DELETE FROM user_role WHERE code LIKE 'test\\_%'"] as $sql) $connection->executeStatement($sql);
    }

    protected function boot(array $env = []): void
    {
        parent::boot($env);
        static::getContainer()->get('event_dispatcher')->addListener(SentMessageEvent::class, function (SentMessageEvent $event): void {
            $this->mailbox[] = $event->getMessage()->getOriginalMessage();
        });
    }

    #[DataProvider('accounts')]
    public function testANewPasswordReplacesTheOldOne(string $locale, bool $isAdmin): void
    {
        $this->account('awa@example.test', $isAdmin);
        self::assertSame(200, $this->login('awa@example.test', 'old-password-1'));

        self::assertSame(202, $this->ask(' AWA@example.test ', $locale)[0]);
        self::assertCount(1, $this->mailbox);
        $email = $this->mailbox[0];
        self::assertSame('awa@example.test', $email->getTo()[0]->getAddress());
        self::assertStringContainsString($locale === 'fr' ? 'Réinitialiser votre mot de passe' : 'Reset your password', (string) $email->getSubject());
        self::assertMatchesRegularExpression('~'.preg_quote(rtrim($_SERVER['APP_FRONTEND_URL'], '/'), '~')."/$locale/reset-password#token=[a-f0-9]{64}~", (string) $email->getTextBody());

        $token = $this->token();
        self::assertSame(200, $this->change($token, 'new-password-2')[0]);
        self::assertSame(401, $this->login('awa@example.test', 'old-password-1'));
        self::assertSame(200, $this->login('awa@example.test', 'new-password-2'));
        self::assertSame([422, 'password_reset_token_invalid'], $this->change($token, 'new-password-3'), 'A link works once.');
    }

    public static function accounts(): iterable
    {
        yield 'customer, French' => ['fr', false];
        yield 'customer, English' => ['en', false];
        yield 'administrator' => ['fr', true];
    }

    public function testTheAnswerDoesNotTellWhetherTheAccountExists(): void
    {
        $this->account('awa@example.test');
        $this->account('closed@example.test')->setActive(false);
        static::getContainer()->get('doctrine')->getManager()->flush();
        $known = $this->ask('awa@example.test');
        self::assertCount(1, $this->mailbox);
        self::assertSame($known, $this->ask('nobody@example.test'));
        self::assertSame($known, $this->ask('closed@example.test'));
        self::assertCount(1, $this->mailbox);
    }

    public function testExpiredReplacedAndMalformedLinksAreRefused(): void
    {
        $this->account('awa@example.test');
        $this->ask('awa@example.test');
        $first = $this->token();
        $this->ask('awa@example.test');
        self::assertSame(422, $this->change($first, 'new-password-2')[0], 'A newer link replaces the former one.');
        $second = $this->token();
        $this->em()->getConnection()->executeStatement("UPDATE user_account SET password_reset_expires_at = '2020-01-01 00:00:00' WHERE email = 'awa@example.test'");
        self::assertSame([422, 'password_reset_token_invalid'], $this->change($second, 'new-password-2'));
        self::assertSame([422, 'validation_error'], $this->change('short', 'new-password-2'));
        self::assertSame(200, $this->login('awa@example.test', 'old-password-1'));
    }

    public function testRequestsAreLimitedByAddress(): void
    {
        foreach ([202, 202, 202, 429] as $status) self::assertSame($status, $this->ask('awa@example.test')[0]);
    }

    public function testWithoutMailSettingsNobodyIsToldThatALinkLeft(): void
    {
        $this->account('awa@example.test');
        static::getContainer()->set(TransactionalEmailSender::class, $this->sender('null://null'));
        foreach (['awa@example.test', 'nobody@example.test'] as $email) {
            [$status, $body] = $this->ask($email);
            self::assertSame([503, 'email_unavailable'], [$status, $body['errors'][0]['code']]);
        }
        self::assertSame([], $this->mailbox);
    }

    #[DataProvider('settings')]
    public function testUnusableMailSettingsAreNamedWithoutTheirValue(string $dsn, string $from, string $site, array $problems): void
    {
        $sender = $this->sender($dsn, $from, $site);
        self::assertSame($problems, array_keys($sender->problems()));
        self::assertSame($problems === [], $sender->isReady());
        $tester = new CommandTester(new CheckEmailCommand($sender));
        self::assertSame($problems === [] ? 0 : 1, $tester->execute([]));
        foreach (['secret', 'pa#ss', 'mail.example.test'] as $value) self::assertStringNotContainsString($value, $tester->getDisplay());
        if ($problems === []) return;
        $this->expectExceptionMessage($problems[0]);
        $sender->send('awa@example.test', 'Test', 'emails/order-alert-test.en.html.twig', 'en');
    }

    public static function settings(): iterable
    {
        $site = 'https://shop.example.test';
        yield 'complete' => [self::SMTP, 'shop@example.test', $site, []];
        yield 'repository defaults' => ['null://null', 'local@example.invalid', 'http://localhost:3000', ['MAILER_DSN', 'MAILER_FROM_ADDRESS', 'APP_FRONTEND_URL']];
        yield 'empty' => ['', '', '', ['MAILER_DSN', 'MAILER_FROM_ADDRESS', 'APP_FRONTEND_URL']];
        yield 'password not encoded' => ['smtps://shop@example.test:pa#ss@mail.example.test:465', 'shop@example.test', $site, ['MAILER_DSN']];
    }

    public function testTheLogNamesTheCauseButNeverTheAddress(): void
    {
        self::assertSame('the mail server refused the user name or password', TransactionalEmailSender::reason(new TransportException('Failed to authenticate as "shop@example.test"', 535)));
        self::assertSame('the mail server cannot be reached (host, port or encryption)', TransactionalEmailSender::reason(new TransportException('Connection could not be established with host "mail.example.test:465"')));
        self::assertSame('the mail server refused the e-mail with code 550', TransactionalEmailSender::reason(new TransportException('550 <awa@example.test> unknown', 550)));
        self::assertSame('RuntimeException', TransactionalEmailSender::reason(new \RuntimeException('awa@example.test')));
    }

    private function sender(string $dsn, string $from = 'shop@example.test', string $site = 'https://shop.example.test'): TransactionalEmailSender
    {
        return new TransactionalEmailSender($this->createStub(MailerInterface::class), $dsn, $from, 'Shop', $site, 'prod');
    }

    private function account(string $email, bool $isAdmin = false): User
    {
        $em = static::getContainer()->get('doctrine')->getManager();
        $user = (new User($email))->setEmailVerifiedAt(new \DateTimeImmutable());
        $user->setPassword(static::getContainer()->get(UserPasswordHasherInterface::class)->hashPassword($user, 'old-password-1'));
        if ($isAdmin) {
            $role = (new Role('test_admin', 'Test admin'))->setActive(true);
            $em->persist($role);
            $user->addRole($role);
        }
        $em->persist($user);
        $em->flush();

        return $user;
    }

    /** @return array{int, array<string, mixed>} */
    private function ask(string $email, string $locale = 'fr'): array
    {
        $this->client->jsonRequest('POST', '/api/v1/auth/forgot-password?lang='.$locale, ['email' => $email]);

        return [$this->client->getResponse()->getStatusCode(), json_decode((string) $this->client->getResponse()->getContent(), true)];
    }

    private function token(): string
    {
        preg_match('/#token=([a-f0-9]{64})/', (string) end($this->mailbox)->getTextBody(), $match);

        return $match[1];
    }

    /** @return array{int, string|null} */
    private function change(string $token, string $password): array
    {
        $this->client->jsonRequest('POST', '/api/v1/auth/reset-password', ['token' => $token, 'password' => $password]);

        return [$this->client->getResponse()->getStatusCode(), json_decode((string) $this->client->getResponse()->getContent(), true)['errors'][0]['code'] ?? null];
    }

    private function login(string $email, string $password): int
    {
        $this->client->jsonRequest('POST', '/api/v1/auth/login', ['email' => $email, 'password' => $password]);

        return $this->client->getResponse()->getStatusCode();
    }
}
