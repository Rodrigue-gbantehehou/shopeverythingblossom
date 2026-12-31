<?php

namespace App\Service;

use Symfony\Bridge\Twig\Mime\TemplatedEmail;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Mailer\Exception\TransportExceptionInterface;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\Mailer\Transport\Dsn;
use Symfony\Component\Mime\Address;

final readonly class TransactionalEmailSender
{
    public function __construct(
        // Lazy: an unreadable MAILER_DSN must be reported by send(), not break every page that uses this class.
        #[Autowire(service: 'mailer.mailer', lazy: MailerInterface::class)]
        private MailerInterface $mailer,
        #[Autowire('%env(MAILER_DSN)%')]
        private string $dsn,
        #[Autowire('%env(MAILER_FROM_ADDRESS)%')]
        private string $fromAddress,
        #[Autowire('%env(MAILER_FROM_NAME)%')]
        private string $fromName,
        #[Autowire('%env(APP_FRONTEND_URL)%')]
        private string $frontendUrl,
        #[Autowire('%kernel.environment%')]
        private string $environment,
    ) {
    }

    /**
     * Settings that prevent real e-mails, with the reason. The defaults of the repository throw every e-mail away
     * without any error, which is only right on a developer's computer.
     *
     * @return array<string, string> reason by setting name, without any value
     */
    public function problems(): array
    {
        $problems = [];
        if (trim($this->dsn) === '') $problems['MAILER_DSN'] = 'missing';
        elseif (str_starts_with($this->dsn, 'null:')) $problems['MAILER_DSN'] = 'still the default value, which throws every e-mail away';
        else {
            try {
                // Several transports, such as "failover(...)", are checked by the mailer itself.
                if (!str_contains($this->dsn, '(')) Dsn::fromString($this->dsn);
            } catch (\Throwable) {
                $problems['MAILER_DSN'] = 'unreadable: special characters of the user name and password must be URL-encoded';
            }
        }
        if (filter_var($this->fromAddress, FILTER_VALIDATE_EMAIL) === false || str_ends_with($this->fromAddress, '.invalid')) $problems['MAILER_FROM_ADDRESS'] = 'missing or not a real address';
        $host = (string) parse_url($this->frontendUrl, PHP_URL_HOST);
        if ($host === '' || in_array($host, ['localhost', '127.0.0.1'], true)) $problems['APP_FRONTEND_URL'] = 'missing or still a local address: links in e-mails would not open';

        return $problems;
    }

    /** False when no e-mail at all can leave this server. */
    public function isReady(): bool
    {
        return $this->environment !== 'prod' || $this->problems() === [];
    }

    /**
     * @param string|list<string>   $recipient
     * @param array<string, mixed>  $context
     * @param array<string, string> $pdfs    content by file name
     */
    public function send(string|array $recipient, string $subject, string $template, string $locale, array $context = [], ?string $textTemplate = null, array $pdfs = []): void
    {
        if (!$this->isReady()) {
            throw new MailNotConfiguredException(implode('; ', array_map(static fn (string $name, string $reason): string => $name.' '.$reason, array_keys($this->problems()), $this->problems())));
        }

        $email = (new TemplatedEmail())
            ->from(new Address($this->fromAddress, $this->fromName))
            ->to(...(array) $recipient)
            ->subject($subject)
            ->htmlTemplate($template)
            ->context($context + ['email_locale' => $locale === 'fr' ? 'fr' : 'en']);

        if ($textTemplate !== null) {
            $email->textTemplate($textTemplate);
        }

        foreach ($pdfs as $name => $content) $email->attach($content, $name, 'application/pdf');

        $this->mailer->send($email);
    }

    /** Cause of a failure for the server log. A mail error can quote an address, so its message is never used. */
    public static function reason(\Throwable $exception): string
    {
        if ($exception instanceof MailNotConfiguredException) return $exception->getMessage();
        $type = get_debug_type($exception);
        if (!$exception instanceof TransportExceptionInterface) return $type;
        $code = (int) $exception->getCode();

        return match (true) {
            in_array($code, [530, 534, 535], true) || str_contains($exception->getMessage(), 'Failed to authenticate') => 'the mail server refused the user name or password',
            str_contains($exception->getMessage(), 'Connection could not be established') || str_contains($exception->getMessage(), 'timed out') => 'the mail server cannot be reached (host, port or encryption)',
            $code >= 400 => 'the mail server refused the e-mail with code '.$code,
            default => $type,
        };
    }
}
