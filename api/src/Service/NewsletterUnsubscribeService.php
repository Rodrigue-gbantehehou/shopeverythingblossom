<?php

namespace App\Service;

use App\Entity\NewsletterSubscriber;
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

final readonly class NewsletterUnsubscribeService
{
    public function __construct(
        private EntityManagerInterface $entityManager,
        #[Autowire('%kernel.secret%')]
        private string $signingSecret,
        #[Autowire('%env(APP_FRONTEND_URL)%')]
        private string $frontendUrl,
    ) {
    }

    /** Create a signed, revocable unsubscribe URL for a future newsletter email. */
    public function generateLink(NewsletterSubscriber $subscriber): string
    {
        $payload = $this->base64UrlEncode($subscriber->getId() . ':' . $subscriber->getUnsubscribeTokenVersion());
        $signature = hash_hmac('sha256', $payload, $this->signingSecret);
        $token = $payload . '.' . $signature;
        $locale = $subscriber->getLocale() === 'fr' ? 'fr' : 'en';

        return sprintf('%s/%s/newsletter/unsubscribe#token=%s', rtrim($this->frontendUrl, '/'), $locale, rawurlencode($token));
    }

    /** Invalid and already-used links intentionally have the same public result as a successful unsubscribe. */
    public function unsubscribe(string $token): void
    {
        $payload = $this->verifyToken($token);
        if ($payload === null) {
            return;
        }

        [$subscriberId, $tokenVersion] = $payload;
        $this->entityManager->wrapInTransaction(function () use ($subscriberId, $tokenVersion): void {
            $subscriber = $this->entityManager->find(NewsletterSubscriber::class, $subscriberId, LockMode::PESSIMISTIC_WRITE);
            if (!$subscriber instanceof NewsletterSubscriber || $subscriber->getUnsubscribedAt() !== null || !hash_equals($subscriber->getUnsubscribeTokenVersion(), $tokenVersion)) {
                return;
            }

            $subscriber->unsubscribe();
            $this->entityManager->flush();
        });
    }

    /** @return array{string, string}|null */
    private function verifyToken(string $token): ?array
    {
        $parts = explode('.', $token);
        if (count($parts) !== 2 || !preg_match('/^[A-Za-z0-9_-]+$/', $parts[0]) || !preg_match('/^[a-f0-9]{64}$/', $parts[1])) {
            return null;
        }

        $expectedSignature = hash_hmac('sha256', $parts[0], $this->signingSecret);
        if (!hash_equals($expectedSignature, $parts[1])) {
            return null;
        }

        $decoded = $this->base64UrlDecode($parts[0]);
        if ($decoded === null || preg_match('/^([a-f0-9]{8}-(?:[a-f0-9]{4}-){3}[a-f0-9]{12}):([a-f0-9]{64})$/', $decoded, $matches) !== 1) {
            return null;
        }

        return [strtolower($matches[1]), $matches[2]];
    }

    private function base64UrlEncode(string $value): string
    {
        return rtrim(strtr(base64_encode($value), '+/', '-_'), '=');
    }

    private function base64UrlDecode(string $value): ?string
    {
        $value = strtr($value, '-_', '+/');
        $value .= str_repeat('=', (4 - strlen($value) % 4) % 4);
        $decoded = base64_decode($value, true);

        return is_string($decoded) ? $decoded : null;
    }
}
