<?php

namespace App\Security;

use App\Service\ApiResponseFactory;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Security\Core\Exception\AuthenticationException;
use Symfony\Component\Security\Core\Exception\TooManyLoginAttemptsAuthenticationException;
use Symfony\Component\Security\Http\Authentication\AuthenticationFailureHandlerInterface;

final class JwtAuthenticationFailureHandler implements AuthenticationFailureHandlerInterface
{
    public function __construct(private readonly ApiResponseFactory $responses)
    {
    }

    public function onAuthenticationFailure(Request $request, AuthenticationException $exception): Response
    {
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
}
