<?php

namespace App\Controller\Api;

use App\Security\InvalidCsrfTokenException;
use App\Service\ApiResponseFactory;
use App\Service\RefreshTokenService;
use Lexik\Bundle\JWTAuthenticationBundle\Services\JWTTokenManagerInterface;
use OpenApi\Attributes as OA;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\Cookie;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

final class AuthController
{
    public function __construct(
        #[Autowire('%env(int:JWT_ACCESS_TTL)%')]
        private readonly int $accessTokenTtl,
    ) {
    }

    #[Route('/api/v1/auth/login', name: 'api_v1_auth_login', methods: ['POST'])]
    #[OA\Post(
        path: '/api/v1/auth/login',
        operationId: 'login',
        summary: 'Authenticate with email and password',
        tags: ['Authentication'],
        requestBody: new OA\RequestBody(required: true, content: new OA\JsonContent(
            required: ['email', 'password'],
            properties: [
                new OA\Property(property: 'email', type: 'string', format: 'email'),
                new OA\Property(property: 'password', type: 'string', format: 'password'),
            ],
        )),
        responses: [
            new OA\Response(response: 200, description: 'Access token, CSRF token and HttpOnly refresh cookie'),
            new OA\Response(response: 401, description: 'Invalid credentials'),
            new OA\Response(response: 429, description: 'Too many login attempts; Retry-After indicates when to retry'),
        ],
    )]
    public function login(): JsonResponse
    {
        // The stateless JSON login firewall handles this route before the controller.
        return new JsonResponse(null, JsonResponse::HTTP_NO_CONTENT);
    }

    #[Route('/api/v1/auth/csrf', name: 'api_v1_auth_csrf', methods: ['GET'])]
    #[OA\Get(
        path: '/api/v1/auth/csrf',
        operationId: 'getAuthCsrfToken',
        summary: 'Get a CSRF token for the current refresh-cookie session',
        tags: ['Authentication'],
        responses: [
            new OA\Response(response: 200, description: 'CSRF token for an active refresh session'),
            new OA\Response(response: 204, description: 'No active refresh session; a stale refresh cookie is cleared'),
        ],
    )]
    public function csrf(Request $request, RefreshTokenService $refreshTokens, ApiResponseFactory $responses): JsonResponse
    {
        $rawToken = $request->cookies->get('refresh_token');
        $csrfToken = is_string($rawToken) ? $refreshTokens->csrfTokenFor($rawToken) : null;
        if ($csrfToken === null) {
            $response = new JsonResponse(null, Response::HTTP_NO_CONTENT);
            if (is_string($rawToken) && $rawToken !== '') {
                $response->headers->setCookie(Cookie::create('refresh_token', '', 1, '/api/v1/auth', null, true, true, false, Cookie::SAMESITE_LAX));
            }

            return $this->noStore($response);
        }

        return $this->noStore($responses->success(['csrfToken' => $csrfToken]));
    }

    #[Route('/api/v1/auth/refresh', name: 'api_v1_auth_refresh', methods: ['POST'])]
    #[OA\Post(
        path: '/api/v1/auth/refresh',
        operationId: 'refreshAuthToken',
        summary: 'Rotate the refresh cookie and issue a new access token',
        tags: ['Authentication'],
        parameters: [new OA\Parameter(name: 'X-CSRF-Token', in: 'header', required: true, schema: new OA\Schema(type: 'string'))],
        responses: [
            new OA\Response(response: 200, description: 'Access token and rotated refresh cookie'),
            new OA\Response(response: 401, description: 'Refresh session unavailable'),
            new OA\Response(response: 403, description: 'Invalid CSRF token'),
        ],
    )]
    public function refresh(
        Request $request,
        RefreshTokenService $refreshTokens,
        JWTTokenManagerInterface $accessTokens,
        ApiResponseFactory $responses,
    ): JsonResponse {
        $rawToken = $request->cookies->get('refresh_token');
        if (!is_string($rawToken) || $rawToken === '') {
            return $this->unauthorized($responses);
        }

        try {
            $session = $refreshTokens->rotate($rawToken, (string) $request->headers->get('X-CSRF-Token', ''));
        } catch (InvalidCsrfTokenException) {
            return $this->forbidden($responses);
        }

        if ($session === null) {
            return $this->unauthorized($responses);
        }

        $response = $responses->success([
            'accessToken' => $accessTokens->createFromPayload($session['user'], ['sid' => $session['sessionId']]),
            'tokenType' => 'Bearer',
            'expiresIn' => $this->accessTokenTtl,
            'csrfToken' => $session['csrfToken'],
        ]);
        $response->headers->setCookie($this->refreshCookie($session['refreshToken'], $session['expiresAt']));

        return $this->noStore($response);
    }

    #[Route('/api/v1/auth/logout', name: 'api_v1_auth_logout', methods: ['POST'])]
    #[OA\Post(
        path: '/api/v1/auth/logout',
        operationId: 'logoutAuthSession',
        summary: 'Revoke the current refresh-token family',
        tags: ['Authentication'],
        parameters: [new OA\Parameter(name: 'X-CSRF-Token', in: 'header', required: true, schema: new OA\Schema(type: 'string'))],
        responses: [new OA\Response(response: 200, description: 'Refresh session revoked'), new OA\Response(response: 403, description: 'Invalid CSRF token')],
    )]
    public function logout(Request $request, RefreshTokenService $refreshTokens, ApiResponseFactory $responses): JsonResponse
    {
        $rawToken = $request->cookies->get('refresh_token');
        if (is_string($rawToken) && $rawToken !== '') {
            try {
                $refreshTokens->revoke($rawToken, (string) $request->headers->get('X-CSRF-Token', ''));
            } catch (InvalidCsrfTokenException) {
                return $this->forbidden($responses);
            }
        }

        $response = $responses->success(['loggedOut' => true]);
        $response->headers->setCookie(Cookie::create('refresh_token', '', 1, '/api/v1/auth', null, true, true, false, Cookie::SAMESITE_LAX));

        return $this->noStore($response);
    }

    private function refreshCookie(string $value, \DateTimeImmutable $expiresAt): Cookie
    {
        return Cookie::create('refresh_token', $value, $expiresAt, '/api/v1/auth', null, true, true, false, Cookie::SAMESITE_LAX);
    }

    private function unauthorized(ApiResponseFactory $responses): JsonResponse
    {
        $response = $responses->failure([[
            'status' => '401',
            'code' => 'refresh_session_unavailable',
            'message' => 'The refresh session is unavailable.',
        ]], Response::HTTP_UNAUTHORIZED);
        $response->headers->setCookie(Cookie::create('refresh_token', '', 1, '/api/v1/auth', null, true, true, false, Cookie::SAMESITE_LAX));

        return $this->noStore($response);
    }

    private function forbidden(ApiResponseFactory $responses): JsonResponse
    {
        return $this->noStore($responses->failure([[
            'status' => '403',
            'code' => 'invalid_csrf_token',
            'message' => 'The CSRF token is invalid.',
        ]], Response::HTTP_FORBIDDEN));
    }

    private function noStore(JsonResponse $response): JsonResponse
    {
        $response->headers->set('Cache-Control', 'no-store');
        return $response;
    }
}
