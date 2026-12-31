<?php

namespace App\Tests\Support;

use Symfony\Component\HttpClient\Exception\TransportException;
use Symfony\Component\HttpClient\Response\MockResponse;

/** In-memory FeexPay. Every HTTP call made by the application in tests ends here; nothing leaves the machine. */
final class FakeFeexPay
{
    /** @var list<array{method: string, url: string, headers: array<string, string>, body: array<string, mixed>}> */
    public static array $requests = [];
    /** @var array<string, array<string, mixed>> transactions by reference */
    public static array $transactions = [];
    /** @var array<string, string> idempotency key => reference */
    public static array $keys = [];
    /** Next POST answer: null (normal), 'timeout' (accepted but the answer is lost), or [status, body]. */
    public static string|array|null $nextPost = null;
    public static ?string $paymentUrl = null;

    public static function reset(): void
    {
        self::$requests = self::$transactions = self::$keys = [];
        self::$nextPost = self::$paymentUrl = null;
    }

    public function __invoke(string $method, string $url, array $options): MockResponse
    {
        if (!str_starts_with($url, 'https://sandbox-api.feexpay.me/')) throw new \LogicException('Unexpected outgoing call: '.$url);
        $headers = [];
        foreach ($options['headers'] as $line) {
            [$name, $value] = explode(': ', $line, 2);
            $headers[strtolower($name)] = $value;
        }
        $body = $method === 'POST' ? json_decode($options['body'], true) : [];
        self::$requests[] = compact('method', 'url', 'headers', 'body');
        if (($headers['authorization'] ?? '') !== 'Bearer test_key_fake') return self::json(401, ['code' => 'UNAUTHORIZED']);

        if ($method === 'GET') {
            $transaction = self::$transactions[basename($url)] ?? null;
            return $transaction === null ? self::json(404, ['code' => 'NOT_FOUND']) : self::json(200, $transaction);
        }

        $next = self::$nextPost;
        self::$nextPost = null;
        if (is_array($next)) return self::json($next[0], $next[1]);

        $key = $headers['idempotency-key'];
        $reference = self::$keys[$key] ??= 'ref-'.bin2hex(random_bytes(8));
        self::$transactions[$reference] ??= [
            'reference' => $reference, 'amount' => (int) $body['amount'], 'currency' => 'XOF', 'phoneNumber' => $body['phoneNumber'],
            'status' => 'PENDING', 'callback_info' => $body['callback_info'], 'reason' => '',
        ];
        // Same rule as the FeexPay sandbox: the last two digits decide of the outcome.
        $isCard = str_ends_with($url, '/init');
        if (!$isCard) match (substr($body['phoneNumber'], -2)) {
            '00' => self::settle($reference, 'SUCCESSFUL'),
            '01' => self::settle($reference, 'FAILED', 'LOW_BALANCE_OR_PAYEE_LIMIT_REACHED_OR_NOT_ALLOWED'),
            default => null,
        };
        if ($next === 'timeout') throw new TransportException('Idle timeout reached');

        return self::json(200, ['reference' => $reference, 'message' => 'Accepted', 'status' => self::$transactions[$reference]['status'], 'amount' => (int) $body['amount']]
            + ($isCard ? ['payment_url' => self::$paymentUrl ?? 'https://checkout.feexpay.me/checkout/card-details?ref='.$reference, 'expires_at' => gmdate('Y-m-d\TH:i:s.000\Z', time() + 3600)] : []));
    }

    public static function settle(string $reference, string $status, string $reason = ''): void
    {
        self::$transactions[$reference]['status'] = $status;
        self::$transactions[$reference]['reason'] = $reason;
    }

    private static function json(int $status, array $body): MockResponse
    {
        return new MockResponse(json_encode($body, JSON_THROW_ON_ERROR), ['http_code' => $status, 'response_headers' => ['content-type' => 'application/json']]);
    }
}
