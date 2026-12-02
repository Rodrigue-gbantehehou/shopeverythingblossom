<?php

namespace App\Service;

use App\Entity\User;
final class PasswordResetEmailSender
{
    public function __construct(private readonly TransactionalEmailSender $emails)
    {
    }

    public function send(User $user, string $locale, string $resetUrl): void
    {
        $isFrench = $locale === 'fr';
        $this->emails->send(
            $user->getEmail(),
            $isFrench ? 'Réinitialiser votre mot de passe — Everything Blossom' : 'Reset your password — Everything Blossom',
            sprintf('emails/password-reset.%s.html.twig', $isFrench ? 'fr' : 'en'),
            $locale,
            [
                'reset_url' => $resetUrl,
                'expires_in' => $isFrench ? '1 heure' : '1 hour',
            ],
            sprintf('emails/password-reset.%s.txt.twig', $isFrench ? 'fr' : 'en'),
        );
    }
}
