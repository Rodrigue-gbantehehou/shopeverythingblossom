<?php

namespace App\Service;

use App\Entity\User;

final readonly class AccountVerificationEmailSender
{
    public function __construct(private TransactionalEmailSender $emails)
    {
    }

    public function send(User $user, string $locale, string $verificationUrl, string $expiresIn, ?string $recipient = null): void
    {
        $isFrench = $locale === 'fr';
        $this->emails->send(
            $recipient ?? $user->getEmail(),
            $isFrench ? 'Confirmez votre adresse e-mail — Blossom Treasure Cosmetics' : 'Verify your email — Blossom Treasure Cosmetics',
            sprintf('emails/account-verification.%s.html.twig', $isFrench ? 'fr' : 'en'),
            $locale,
            ['verification_url' => $verificationUrl, 'expires_in' => $expiresIn],
            sprintf('emails/account-verification.%s.txt.twig', $isFrench ? 'fr' : 'en'),
        );
    }
}
