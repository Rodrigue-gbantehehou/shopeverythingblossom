<?php

namespace App\Service;

use App\Entity\User;
use App\Repository\UserRepository;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Log\LoggerInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

final readonly class AccountRegistrationService
{
    private const TOKEN_TTL_SECONDS = 3600;

    public function __construct(
        private EntityManagerInterface $entityManager,
        private UserRepository $users,
        private UserPasswordHasherInterface $passwordHasher,
        private AccountVerificationEmailSender $emailSender,
        private LoggerInterface $logger,
        #[Autowire('%env(APP_FRONTEND_URL)%')]
        private string $frontendUrl,
    ) {
    }

    public function register(string $email, string $password, string $locale): void
    {
        $normalizedEmail = mb_strtolower(trim($email));
        $existing = $this->users->findOneBy(['email' => $normalizedEmail]);
        if ($existing !== null) {
            if ($existing->isActive() && $existing->getEmailVerifiedAt() === null) {
                $this->issueAndSend($existing, $locale);
            }

            return;
        }

        $user = new User($normalizedEmail);
        $user->setPassword($this->passwordHasher->hashPassword($user, $password));
        $this->entityManager->persist($user);

        try {
            $this->entityManager->flush();
        } catch (UniqueConstraintViolationException) {
            // Another registration request may have claimed this address concurrently.
            return;
        }

        $this->issueAndSend($user, $locale);
    }

    public function requestVerification(string $email, string $locale): void
    {
        $user = $this->users->findOneBy(['email' => mb_strtolower(trim($email))]);
        if ($user !== null && $user->isActive() && $user->getEmailVerifiedAt() === null) {
            $this->issueAndSend($user, $locale);
        }
    }

    public function requestPendingEmailVerification(User $user, string $locale): void
    {
        if ($user->isActive() && $user->getPendingEmail() !== null) {
            $this->issueAndSend($user, $locale, $user->getPendingEmail());
        }
    }

    public function confirm(string $token): bool
    {
        $tokenHash = hash('sha256', $token);
        $now = new \DateTimeImmutable();

        return $this->entityManager->wrapInTransaction(function () use ($tokenHash, $now): bool {
            $user = $this->users->findByEmailVerificationTokenHashForUpdate($tokenHash);
            if ($user === null || $user->getEmailVerificationExpiresAt() === null || $user->getEmailVerificationExpiresAt() <= $now || !$user->isActive()) {
                if ($user !== null) {
                    $user->clearEmailVerification();
                    $this->entityManager->flush();
                }

                return false;
            }

            $pendingEmail = $user->getPendingEmail();
            if ($pendingEmail !== null) {
                $existing = $this->users->findOneBy(['email' => $pendingEmail]);
                if ($existing !== null && $existing->getId() !== $user->getId()) {
                    $user->setPendingEmail(null)->clearEmailVerification();
                    $this->entityManager->flush();
                    return false;
                }
                $user->setEmail($pendingEmail)->setPendingEmail(null);
            }

            $user->setEmailVerifiedAt($now)->clearEmailVerification();
            $this->entityManager->flush();

            return true;
        });
    }

    private function issueAndSend(User $user, string $locale, ?string $recipient = null): void
    {
        $token = bin2hex(random_bytes(32));
        $tokenHash = hash('sha256', $token);
        $user->setEmailVerification($tokenHash, new \DateTimeImmutable(sprintf('+%d seconds', self::TOKEN_TTL_SECONDS)));
        $this->entityManager->flush();

        $verificationUrl = sprintf(
            '%s/%s/verify-email#token=%s',
            rtrim($this->frontendUrl, '/'),
            $locale === 'fr' ? 'fr' : 'en',
            rawurlencode($token),
        );

        try {
            $this->emailSender->send($user, $locale, $verificationUrl, $locale === 'fr' ? '1 heure' : '1 hour', $recipient);
        } catch (\Throwable $exception) {
            if ($user->getEmailVerificationTokenHash() !== null && hash_equals($tokenHash, $user->getEmailVerificationTokenHash())) {
                $user->clearEmailVerification();
                $this->entityManager->flush();
            }
            $this->logger->error('Account verification email delivery failed for user {userId}: {reason}.', ['userId' => $user->getId(), 'reason' => TransactionalEmailSender::reason($exception)]);
        }
    }
}
