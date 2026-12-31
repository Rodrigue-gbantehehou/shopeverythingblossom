<?php

namespace App\Service;

use App\Activity\ActivityContext;
use App\Activity\ActivityRecorder;
use App\Repository\RefreshTokenRepository;
use App\Repository\UserRepository;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Log\LoggerInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

final class PasswordResetService
{
    private const TOKEN_TTL_SECONDS = 3600;

    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly UserRepository $users,
        private readonly RefreshTokenRepository $refreshTokens,
        private readonly UserPasswordHasherInterface $passwordHasher,
        private readonly PasswordResetEmailSender $emailSender,
        private readonly LoggerInterface $logger,
        private readonly ActivityContext $context,
        private readonly ActivityRecorder $activity,
        #[Autowire('%env(APP_FRONTEND_URL)%')]
        private readonly string $frontendUrl,
    ) {
    }

    public function requestReset(string $email, string $locale): void
    {
        $user = $this->users->findOneBy(['email' => mb_strtolower(trim($email))]);
        if ($user === null || !$user->isActive()) {
            $actor = $this->context->person($user, $user === null ? ActivityRecorder::maskEmail($email) : null);
            $this->activity->tryRecord('signin', 'password_refused', 'user', $user?->getId(), null, [], $user === null ? ['actor_type' => 'visitor'] + $actor : $actor);

            return;
        }

        $token = bin2hex(random_bytes(32));
        $tokenHash = hash('sha256', $token);
        $user->setPasswordReset($tokenHash, new \DateTimeImmutable(sprintf('+%d seconds', self::TOKEN_TTL_SECONDS)));
        $this->entityManager->flush();

        $resetUrl = sprintf(
            '%s/%s/reset-password#token=%s',
            rtrim($this->frontendUrl, '/'),
            $locale === 'fr' ? 'fr' : 'en',
            rawurlencode($token),
        );

        try {
            $this->emailSender->send($user, $locale, $resetUrl);
        } catch (\Throwable $exception) {
            if ($user->getPasswordResetTokenHash() !== null && hash_equals($tokenHash, $user->getPasswordResetTokenHash())) {
                $user->clearPasswordReset();
                $this->entityManager->flush();
            }
            $this->logger->error('Password reset email delivery failed for user {userId}: {reason}.', ['userId' => $user->getId(), 'reason' => TransactionalEmailSender::reason($exception)]);
        }
    }

    public function confirmReset(string $token, string $newPassword): bool
    {
        $tokenHash = hash('sha256', $token);
        $now = new \DateTimeImmutable();

        return $this->entityManager->wrapInTransaction(function () use ($tokenHash, $newPassword, $now): bool {
            $user = $this->users->findByPasswordResetTokenHashForUpdate($tokenHash);
            if ($user === null || $user->getPasswordResetExpiresAt() === null || $user->getPasswordResetExpiresAt() <= $now || !$user->isActive()) {
                if ($user !== null) {
                    $user->clearPasswordReset();
                    $this->entityManager->flush();
                }
                return false;
            }

            $user->setPassword($this->passwordHasher->hashPassword($user, $newPassword));
            $user->clearPasswordReset();
            $this->refreshTokens->revokeAllForUser($user, $now);
            $this->entityManager->flush();

            return true;
        });
    }
}
