<?php

namespace App\Service;

use Symfony\Bridge\Twig\Mime\TemplatedEmail;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\Mime\Address;

final readonly class TransactionalEmailSender
{
    public function __construct(
        private MailerInterface $mailer,
        #[Autowire('%env(MAILER_FROM_ADDRESS)%')]
        private string $fromAddress,
        #[Autowire('%env(MAILER_FROM_NAME)%')]
        private string $fromName,
    ) {
    }

    /** @param array<string, mixed> $context */
    public function send(string $recipient, string $subject, string $template, string $locale, array $context = [], ?string $textTemplate = null): void
    {
        $email = (new TemplatedEmail())
            ->from(new Address($this->fromAddress, $this->fromName))
            ->to($recipient)
            ->subject($subject)
            ->htmlTemplate($template)
            ->context($context + ['email_locale' => $locale === 'fr' ? 'fr' : 'en']);

        if ($textTemplate !== null) {
            $email->textTemplate($textTemplate);
        }

        $this->mailer->send($email);
    }
}
