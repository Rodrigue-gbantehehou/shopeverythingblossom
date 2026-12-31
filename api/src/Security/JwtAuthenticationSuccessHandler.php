<?php

namespace App\Security;

use App\Activity\ActivityContext;
use App\Activity\ActivityRecorder;
use App\Entity\User;
use App\Service\ApiResponseFactory;
use App\Service\RefreshTokenService;
use Lexik\Bundle\JWTAuthenticationBundle\Services\JWTTokenManagerInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\Cookie;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Http\Authentication\AuthenticationSuccessHandlerInterface;

final class JwtAuthenticationSuccessHandler implements AuthenticationSuccessHandlerInterface
{
    public function __construct(
        private readonly JWTTokenManagerInterface $tokens,
        private readonly ApiResponseFactory $responses,
        private readonly RefreshTokenService $refreshTokens,
        private readonly ActivityContext $context,
        private readonly ActivityRecorder $activity,
        #[Autowire('%env(int:JWT_ACCESS_TTL)%')]
        private readonly int $accessTokenTtl,
    ) {
    }

    public function onAuthenticationSuccess(Request $request, TokenInterface $token): Response
    {
        $user = $token->getUser();
        if (!$user instanceof User) {
            return $this->responses->failure([
                ['status' => '401', 'code' => 'unauthorized', 'message' => 'Authentication failed.'],
            ], Response::HTTP_UNAUTHORIZED);
        }

        $session = $this->refreshTokens->issue($user, ActivityContext::modelFromLogin($request));
        $this->activity->tryRecord('signin', 'login', 'session', $session['sessionId'], null, [], $this->context->person($user));
        $response = $this->responses->success([
            'accessToken' => $this->tokens->createFromPayload($user, ['sid' => $session['sessionId']]),
            'tokenType' => 'Bearer',
            'expiresIn' => $this->accessTokenTtl,
            'csrfToken' => $session['csrfToken'],
        ]);
        $response->headers->setCookie($this->refreshCookie($session['refreshToken'], $session['expiresAt']));
        $response->headers->set('Cache-Control', 'no-store');

        return $response;
    }

    private function refreshCookie(string $value, \DateTimeImmutable $expiresAt): Cookie
    {
        return Cookie::create('refresh_token', $value, $expiresAt, '/api/v1/auth', null, true, true, false, Cookie::SAMESITE_LAX);
    }
}
