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
    /** Answers of the following POST calls, before $nextPost: 'timeout' (nothing comes back) or [status, body]. @var list<string|array> */
    public static array $posts = [];
    public static ?string $paymentUrl = null;
    /** Nigeria: amount that FeexPay asks the customer to transfer, when it adds fees. */
    public static ?int $amountExpected = null;
    /** Payment page of each network that sends the customer to one. */
    private const PAGES = [
        'moov_ci' => 'https://pay.moov.com/c/', 'wave_ci' => 'https://pay.wave.com/c/', 'orange_ci' => 'https://mpayment.orange-money.com/ci/', 'djamo_ci' => 'https://pay.djamo.com/c/',
        'orange_sn' => 'https://sugu.orange-sonatel.com/mp/', 'wave_sn' => 'https://pay.wave.com/c/', 'wave_bf' => 'https://pay.wave.com/c/',
    ];
    public static bool $banksDown = false;
    public static string $opayCode = '100004';
    /** Answer of the public rate source: naira for 1 F CFA, or null when it is down. */
    public static ?float $rate = null;
    public static ?int $rateTime = null;
    /** Calls to the rate source, apart from those to FeexPay. @var list<array{method: string, sent: string}> */
    public static array $rateRequests = [];

    public static function reset(): void
    {
        self::$posts = self::$rateRequests = self::$requests = self::$transactions = self::$keys = [];
        self::$nextPost = self::$paymentUrl = self::$amountExpected = self::$rate = self::$rateTime = null;
        self::$banksDown = false;
        self::$opayCode = '100004';
    }

    public function __invoke(string $method, string $url, array $options): MockResponse
    {
        if ($url === \App\Service\NairaRateService::SOURCE_URL) {
            self::$rateRequests[] = ['method' => $method, 'sent' => (string) ($options['body'] ?? '')];

            return self::$rate === null ? self::json(503, []) : self::json(200, ['result' => 'success', 'base_code' => 'XOF', 'time_last_update_unix' => self::$rateTime ?? time(), 'rates' => ['XOF' => 1, 'NGN' => self::$rate]]);
        }
        if (!str_starts_with($url, 'https://sandbox-api.feexpay.me/')) throw new \LogicException('Unexpected outgoing call: '.$url);
        $headers = [];
        foreach ($options['headers'] as $line) {
            [$name, $value] = explode(': ', $line, 2);
            $headers[strtolower($name)] = $value;
        }
        $body = $method === 'POST' ? json_decode($options['body'], true) : [];
        self::$requests[] = compact('method', 'url', 'headers', 'body');
        if (($headers['authorization'] ?? '') !== 'Bearer test_key_fake') return self::json(401, ['code' => 'UNAUTHORIZED']);

        if ($method === 'GET' && str_ends_with($url, '/pay_with_bank_ng/banks')) {
            return self::$banksDown ? self::json(503, []) : self::json(200, ['banks' => [['code' => '100033', 'name' => 'PalmPay'], ['code' => self::$opayCode, 'name' => 'Opay']]]);
        }
        if ($method === 'GET') {
            $transaction = self::$transactions[basename($url)] ?? null;
            return $transaction === null ? self::json(404, ['code' => 'NOT_FOUND']) : self::json(200, $transaction);
        }

        if (self::$posts !== []) {
            $planned = array_shift(self::$posts);
            if ($planned === 'timeout') throw new TransportException('Idle timeout reached');

            return self::json($planned[0], $planned[1]);
        }
        $next = self::$nextPost;
        self::$nextPost = null;
        if (is_array($next)) return self::json($next[0], $next[1]);

        $key = $headers['idempotency-key'];
        $reference = self::$keys[$key] ??= 'ref-'.bin2hex(random_bytes(8));
        self::$transactions[$reference] ??= [
            'reference' => $reference, 'amount' => (int) $body['amount'], 'currency' => match (substr($url, -3)) { '_ng' => 'NGN', '_cg' => 'XAF', default => 'XOF' }, 'phoneNumber' => $body['phoneNumber'] ?? null,
            'status' => 'PENDING', 'callback_info' => $body['callback_info'], 'reason' => '',
        ];
        if (str_ends_with($url, '_ng')) {
            $answer = ['reference' => $reference, 'status' => 'PENDING', 'message' => 'Accepted', 'callback_info' => $body['callback_info']];

            return self::json(200, $answer + (str_ends_with($url, '/bank_transfer_ng') ? ['amount_expected' => self::$amountExpected ?? $body['amount'], 'bank_account' => [
                'account_name' => 'FEE-CHKOUT', 'account_number' => '1494901612', 'bank_name' => 'Wema Bank', 'bank_code' => '035', 'expires_at' => gmdate('Y-m-d\TH:i:s.000\Z', time() + 1800),
            ]] : ['payment_url' => self::$paymentUrl ?? 'https://checkout.korapay.com/pay-with-bank/'.$reference, 'bank_name' => 'Opay']));
        }
        // Same rule as the FeexPay sandbox: the last two digits decide of the outcome.
        $isCard = str_ends_with($url, '/init');
        if (!$isCard) match (substr($body['phoneNumber'], -2)) {
            '00' => self::settle($reference, 'SUCCESSFUL'),
            '01' => self::settle($reference, 'FAILED', 'LOW_BALANCE_OR_PAYEE_LIMIT_REACHED_OR_NOT_ALLOWED'),
            default => null,
        };
        if ($next === 'timeout') throw new TransportException('Idle timeout reached');

        $page = self::PAGES[basename($url)] ?? null;
        if ($page !== null) return self::json(200, ['reference' => $reference, 'status' => 'PENDING', 'payment_url' => self::$paymentUrl ?? $page.$reference]);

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
