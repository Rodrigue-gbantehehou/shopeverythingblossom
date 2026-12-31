<?php

namespace App\Service;

use App\Activity\ActivityContext;
use App\Activity\ActivityRecorder;
use App\Entity\RefreshToken;
use App\Entity\User;
use App\Repository\RefreshTokenRepository;
use App\Security\InvalidCsrfTokenException;
use App\Util\UuidGenerator;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

final class RefreshTokenService
{
    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly RefreshTokenRepository $refreshTokens,
        private readonly ActivityContext $context,
        private readonly ActivityRecorder $activity,
        #[Autowire('%kernel.secret%')]
        private readonly string $signingSecret,
        #[Autowire('%env(int:JWT_REFRESH_TTL)%')]
        private readonly int $refreshTokenTtl,
    ) {
    }

    /** @return array{user: User, refreshToken: string, csrfToken: string, expiresAt: \DateTimeImmutable, sessionId: string} */
    public function issue(User $user, ?string $deviceModel = null): array
    {
        $refreshToken = $this->newOpaqueToken();
        $familyId = UuidGenerator::generate();
        $expiresAt = new \DateTimeImmutable(sprintf('+%d seconds', $this->refreshTokenTtl));

        $place = $this->context->place($deviceModel);
        $this->entityManager->persist((new RefreshToken($user, hash('sha256', $refreshToken), $familyId, $expiresAt))->openedFrom(new \DateTimeImmutable(), $place['ip'], $place['device'], $deviceModel));
        $this->entityManager->flush();

        return [
            'user' => $user,
            'refreshToken' => $refreshToken,
            'csrfToken' => $this->createCsrfToken($familyId),
            'expiresAt' => $expiresAt,
            'sessionId' => $familyId,
        ];
    }

    /** @return array{user: User, refreshToken: string, csrfToken: string, expiresAt: \DateTimeImmutable, sessionId: string}|null */
    public function rotate(string $rawRefreshToken, string $csrfToken): ?array
    {
        $hash = hash('sha256', $rawRefreshToken);
        $knownToken = $this->refreshTokens->findByHash($hash);
        if ($knownToken === null) {
            return null;
        }

        if (!$this->isValidCsrfToken($csrfToken, $knownToken->getFamilyId())) {
            throw new InvalidCsrfTokenException('Invalid CSRF token.');
        }

        return $this->entityManager->wrapInTransaction(function () use ($hash): ?array {
            $current = $this->refreshTokens->findByHashForUpdate($hash);
            if ($current === null) {
                return null;
            }

            if ($current->getRevokedAt() !== null) {
                $this->refreshTokens->revokeFamily($current->getFamilyId(), new \DateTimeImmutable());
                return null;
            }

            if (!$current->isUsable(new \DateTimeImmutable())) {
                return null;
            }

            $newRawToken = $this->newOpaqueToken();
            $newHash = hash('sha256', $newRawToken);
            $expiresAt = new \DateTimeImmutable(sprintf('+%d seconds', $this->refreshTokenTtl));
            $current->revoke($newHash);
            $place = $this->context->place($current->getDeviceModel());
            $this->entityManager->persist((new RefreshToken($current->getUser(), $newHash, $current->getFamilyId(), $expiresAt))->openedFrom($current->getStartedAt(), $place['ip'], $place['device'], $current->getDeviceModel()));
            $this->entityManager->flush();

            return [
                'user' => $current->getUser(),
                'refreshToken' => $newRawToken,
                'csrfToken' => $this->createCsrfToken($current->getFamilyId()),
                'expiresAt' => $expiresAt,
                'sessionId' => $current->getFamilyId(),
            ];
        });
    }

    public function csrfTokenFor(string $rawRefreshToken): ?string
    {
        $record = $this->refreshTokens->findByHash(hash('sha256', $rawRefreshToken));
        if ($record === null || !$record->isUsable(new \DateTimeImmutable())) {
            return null;
        }

        return $this->createCsrfToken($record->getFamilyId());
    }

    public function revoke(string $rawRefreshToken, string $csrfToken): void
    {
        $hash = hash('sha256', $rawRefreshToken);
        $knownToken = $this->refreshTokens->findByHash($hash);
        if ($knownToken === null) {
            return;
        }

        if (!$this->isValidCsrfToken($csrfToken, $knownToken->getFamilyId())) {
            throw new InvalidCsrfTokenException('Invalid CSRF token.');
        }

        $this->entityManager->wrapInTransaction(function () use ($hash, $knownToken): void {
            $record = $this->refreshTokens->findByHashForUpdate($hash);
            if ($record !== null) {
                $this->refreshTokens->revokeFamily($knownToken->getFamilyId(), new \DateTimeImmutable());
            }
        });
        if ($knownToken->isUsable(new \DateTimeImmutable())) $this->activity->tryRecord('signin', 'logout', 'session', $knownToken->getFamilyId(), null, [], $this->context->person($knownToken->getUser()));
    }

    private function createCsrfToken(string $familyId): string
    {
        $payload = rtrim(strtr(base64_encode($familyId . ':' . bin2hex(random_bytes(32))), '+/', '-_'), '=');
        return $payload . '.' . hash_hmac('sha256', $payload, $this->signingSecret);
    }

    private function isValidCsrfToken(string $token, string $familyId): bool
    {
        $parts = explode('.', $token);
        if (count($parts) !== 2 || !hash_equals(hash_hmac('sha256', $parts[0], $this->signingSecret), $parts[1])) {
            return false;
        }

        $base64Payload = strtr($parts[0], '-_', '+/');
        $base64Payload .= str_repeat('=', (4 - strlen($base64Payload) % 4) % 4);
        $decoded = base64_decode($base64Payload, true);
        if (!is_string($decoded) || !str_contains($decoded, ':')) {
            return false;
        }

        [$tokenFamilyId, $nonce] = explode(':', $decoded, 2);
        return hash_equals($familyId, $tokenFamilyId) && preg_match('/^[a-f0-9]{64}$/', $nonce) === 1;
    }

    private function newOpaqueToken(): string
    {
        return rtrim(strtr(base64_encode(random_bytes(64)), '+/', '-_'), '=');
    }
}
