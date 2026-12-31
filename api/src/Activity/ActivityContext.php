<?php

namespace App\Activity;

use App\Entity\Role;
use App\Entity\User;
use Doctrine\DBAL\Connection;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorageInterface;
use Symfony\Contracts\Service\ResetInterface;

/** Who acts now, from where: read from the current request, or from the running command. */
final class ActivityContext implements ResetInterface
{
    public const SCHEDULED = 'app:payments:expire-pending';

    private ?string $command = null;
    /** Still needed once the answer has left. */
    private ?Request $request = null;

    public function __construct(private readonly RequestStack $requests, private readonly TokenStorageInterface $tokens, private readonly Connection $connection)
    {
    }

    public function enterRequest(Request $request): void { $this->request = $request; }
    public function enterCommand(?string $command): void { $this->command = $command; }
    public function reset(): void { $this->request = null; }

    /** admin, shop, webhook, schedule or console:<command> */
    public function source(): string
    {
        $request = $this->request();
        if ($request === null) return $this->command === self::SCHEDULED ? 'schedule' : mb_substr('console'.($this->command === null ? '' : ':'.$this->command), 0, 60);
        $path = $request->getPathInfo();

        return match (true) {
            str_starts_with($path, '/api/v1/admin/') => 'admin',
            str_starts_with($path, '/api/v1/payment-webhooks/') => 'webhook',
            default => 'shop',
        };
    }

    public function user(): ?User
    {
        $user = $this->tokens->getToken()?->getUser();

        return $user instanceof User ? $user : null;
    }

    /** @return array{actor_type: string, actor_id: ?string, actor_email: ?string, actor_roles: ?string, ip: ?string, device: ?string, country: ?string} */
    public function person(?User $user, ?string $email = null): array
    {
        $roles = $user === null ? [] : array_map(static fn (Role $role): string => $role->getName(), $user->getAssignedRoles()->toArray());

        return [
            'actor_type' => $roles !== [] ? 'team' : ($user !== null || $email !== null ? 'customer' : 'visitor'),
            'actor_id' => $user?->getId(),
            'actor_email' => $user?->getEmail() ?? $email,
            'actor_roles' => $roles === [] ? null : mb_substr(implode(', ', $roles), 0, 190),
        ] + $this->place();
    }

    /** @return array{actor_type: string, actor_id: null, actor_email: null, actor_roles: null, ip: null, device: null, country: null} */
    public static function system(): array
    {
        return ['actor_type' => 'system', 'actor_id' => null, 'actor_email' => null, 'actor_roles' => null, 'ip' => null, 'device' => null, 'country' => null];
    }

    /** @return array{ip: ?string, device: ?string, country: ?string} */
    public function place(?string $model = null): array
    {
        $request = $this->request();
        if ($request === null) return ['ip' => null, 'device' => null, 'country' => null];
        // Set by the web server itself when it has a country list; never read from a header that a visitor could write.
        $country = (string) $request->server->get('GEOIP_COUNTRY_CODE', '');

        return [
            // X-Forwarded-For only counts when SYMFONY_TRUSTED_PROXIES names the proxy.
            'ip' => $request->getClientIp(),
            'device' => DeviceName::describe($request->headers->get('User-Agent'), $model ?? $this->declaredModel($request)),
            'country' => preg_match('/^[A-Z]{2}$/', $country) === 1 ? $country : null,
        ];
    }

    public function sessionId(): ?string
    {
        $token = $this->tokens->getToken();
        // Already verified by the firewall: only the claim is read here.
        $jwt = $token !== null && method_exists($token, 'getCredentials') ? $token->getCredentials() : null;
        $claims = is_string($jwt) ? json_decode((string) base64_decode(strtr(explode('.', $jwt)[1] ?? '', '-_', '+/')), true) : null;

        return is_string($claims['sid'] ?? null) ? $claims['sid'] : null;
    }

    /** Sent by the sign-in page, because most phones no longer write their model in the user agent. */
    public static function modelFromLogin(Request $request): ?string
    {
        $body = json_decode($request->getContent(), true);

        return DeviceName::model(is_array($body) ? $body['deviceModel'] ?? null : null);
    }

    private function declaredModel(Request $request): ?string
    {
        if ($request->getPathInfo() === '/api/v1/auth/login') return self::modelFromLogin($request);
        $session = $this->sessionId();
        if ($session === null) return null;
        $model = $this->connection->fetchOne('SELECT device_model FROM refresh_token WHERE family_id = ? AND device_model IS NOT NULL LIMIT 1', [$session]);

        return is_string($model) ? $model : null;
    }

    private function request(): ?Request
    {
        return $this->requests->getMainRequest() ?? $this->request;
    }
}
