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

    /**
     * @param string|list<string>   $recipient
     * @param array<string, mixed>  $context
     * @param array<string, string> $pdfs    content by file name
     */
    public function send(string|array $recipient, string $subject, string $template, string $locale, array $context = [], ?string $textTemplate = null, array $pdfs = []): void
    {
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
}
