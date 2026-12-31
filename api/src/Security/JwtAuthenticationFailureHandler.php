<?php

namespace App\Security;

use App\Activity\ActivityContext;
use App\Activity\ActivityRecorder;
use App\Repository\UserRepository;
use App\Service\ApiResponseFactory;
use Psr\Cache\CacheItemPoolInterface;
use Psr\Log\LoggerInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Security\Core\Exception\AuthenticationException;
use Symfony\Component\Security\Core\Exception\TooManyLoginAttemptsAuthenticationException;
use Symfony\Component\Security\Http\Authentication\AuthenticationFailureHandlerInterface;

final class JwtAuthenticationFailureHandler implements AuthenticationFailureHandlerInterface
{
    /** After too many attempts, one line per address and quarter of an hour is enough. */
    private const BLOCKED_ONCE_PER = 900;

    public function __construct(
        private readonly ApiResponseFactory $responses,
        private readonly UserRepository $users,
        private readonly ActivityContext $context,
        private readonly ActivityRecorder $activity,
        #[Autowire(service: 'cache.app')]
        private readonly CacheItemPoolInterface $cache,
        private readonly LoggerInterface $logger,
    ) {
    }

    public function onAuthenticationFailure(Request $request, AuthenticationException $exception): Response
    {
        $this->log($request, $exception instanceof TooManyLoginAttemptsAuthenticationException);

        if ($exception instanceof TooManyLoginAttemptsAuthenticationException) {
            $retryAfterMinutes = max(1, (int) ($exception->getMessageData()['%minutes%'] ?? 1));
            $response = $this->responses->failure([
                ['status' => (string) Response::HTTP_TOO_MANY_REQUESTS, 'code' => 'rate_limit_exceeded', 'message' => 'Too many login attempts. Please try again later.'],
            ], Response::HTTP_TOO_MANY_REQUESTS);
            $response->headers->set('Retry-After', (string) ($retryAfterMinutes * 60));

            return $response;
        }

        return $this->responses->failure([
            ['status' => '401', 'code' => 'invalid_credentials', 'message' => 'Invalid email or password.'],
        ], Response::HTTP_UNAUTHORIZED);
    }

    private function log(Request $request, bool $blocked): void
    {
        try {
            if ($blocked) {
                $item = $this->cache->getItem('activity.blocked.'.hash('sha256', (string) $request->getClientIp()));
                if ($item->isHit()) return;
                $this->cache->save($item->set(true)->expiresAfter(self::BLOCKED_ONCE_PER));
            }
            $body = json_decode($request->getContent(), true);
            $email = is_array($body) && is_string($body['email'] ?? null) ? mb_strtolower(trim($body['email'])) : '';
            $user = $email === '' ? null : $this->users->findOneBy(['email' => $email]);
            $actor = $this->context->person($user, $user === null && $email !== '' ? ActivityRecorder::maskEmail($email) : null);
            // Somebody typed this address: that is not yet the person it belongs to.
            if ($user === null) $actor['actor_type'] = 'visitor';
            $this->activity->record('signin', $blocked ? 'login_blocked' : ($user !== null && !$user->isActive() ? 'login_disabled' : 'login_failed'), 'session', null, null, [], $actor);
        } catch (\Throwable $failure) {
            $this->logger->error('A refused sign-in could not be added to the activity log: {reason}.', ['reason' => get_debug_type($failure)]);
        }
    }
}
