<?php

namespace App\Service;

use App\Entity\User;
use App\Repository\RefreshTokenRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

final readonly class AccountSettingsService
{
    public function __construct(
        private EntityManagerInterface $entityManager,
        private RefreshTokenRepository $refreshTokens,
        private UserPasswordHasherInterface $passwordHasher,
    ) {
    }

    public function changePassword(User $user, string $currentPassword, string $newPassword): bool
    {
        if (!$this->passwordHasher->isPasswordValid($user, $currentPassword)) {
            return false;
        }

        $this->entityManager->wrapInTransaction(function () use ($user, $newPassword): void {
            $now = new \DateTimeImmutable();
            $user->setPassword($this->passwordHasher->hashPassword($user, $newPassword));
            $user->clearPasswordReset();
            $this->refreshTokens->revokeAllForUser($user, $now);
            $this->entityManager->flush();
        });

        return true;
    }

    /** @return 'changed'|'unchanged'|'current_password_invalid'|'email_already_in_use' */
    public function requestEmailChange(User $user, string $currentPassword, string $newEmail): string
    {
        if (!$this->passwordHasher->isPasswordValid($user, $currentPassword)) {
            return 'current_password_invalid';
        }

        $normalizedEmail = mb_strtolower(trim($newEmail));
        if ($normalizedEmail === $user->getEmail()) {
            return 'unchanged';
        }

        $existing = $this->entityManager->getRepository(User::class)->findOneBy(['email' => $normalizedEmail]);
        if ($existing !== null && $existing->getId() !== $user->getId()) {
            return 'email_already_in_use';
        }

        $user->setPendingEmail($normalizedEmail)->clearEmailVerification();
        $this->entityManager->flush();

        return 'changed';
    }
}
