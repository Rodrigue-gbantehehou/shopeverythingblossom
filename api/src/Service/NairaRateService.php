<?php

namespace App\Service;

use App\Entity\SiteSetting;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Log\LoggerInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;

/**
 * F CFA to naira rate, read once a day from a public source when a customer opens the payment page, or by the scheduled task.
 * Without a recent rate, no payment from Nigeria is accepted.
 */
final readonly class NairaRateService
{
    public const CURRENCY = 'NGN';
    public const SOURCE_URL = 'https://open.er-api.com/v6/latest/XOF';
    private const KEY = 'payment.naira_rate';
    /** The source publishes a new rate every day, about twenty minutes later each time. */
    private const REFRESH_AFTER = '+24 hours 30 minutes';
    private const RETRY_AFTER = '+1 hour';
    /** Sooner while Nigeria cannot be paid from. */
    private const RETRY_WITHOUT_RATE = '+5 minutes';
    private const LOCK = 'blossom.naira_rate';
    private const VALID_FOR = '+72 hours';
    private const MAX_CHANGE_PERCENT = 15;

    public function __construct(private EntityManagerInterface $entityManager, private HttpClientInterface $httpClient, private LoggerInterface $logger)
    {
    }

    /** Rate in hundredths of a naira for 1,000 F CFA, or null when there is none or when it is too old. @return array{rate: int, date: \DateTimeImmutable}|null */
    public function current(): ?array
    {
        $last = $this->last();

        return $last === null || $last['date']->modify(self::VALID_FOR) < new \DateTimeImmutable() ? null : $last;
    }

    /** Reads the source when a new rate is due. A failed or refused answer keeps the last rate. */
    public function refreshIfDue(): bool
    {
        if (!$this->isDue()) return false;
        $connection = $this->entityManager->getConnection();
        // One reading at a time. Another customer only waits when there is no usable rate at all.
        $name = self::LOCK.'.'.substr(md5((string) $connection->getDatabase()), 0, 12);
        if ((int) $connection->fetchOne('SELECT GET_LOCK(?, ?)', [$name, $this->current() === null ? 6 : 0]) !== 1) return false;
        try {
            $setting = $this->setting();
            if ($setting !== null) $this->entityManager->refresh($setting);

            return $this->isDue() && $this->refresh();
        } finally {
            $connection->fetchOne('SELECT RELEASE_LOCK(?)', [$name]);
        }
    }

    private function isDue(): bool
    {
        $now = new \DateTimeImmutable();
        $attemptedAt = $this->stored()['attemptedAt'] ?? null;
        $last = $this->last();
        if ($last !== null && $last['date']->modify(self::REFRESH_AFTER) > $now) return false;

        return $attemptedAt === null || (new \DateTimeImmutable($attemptedAt))->modify($this->current() === null ? self::RETRY_WITHOUT_RATE : self::RETRY_AFTER) <= $now;
    }

    private function refresh(): bool
    {
        $now = new \DateTimeImmutable();
        $stored = $this->stored();
        $value = ['attemptedAt' => $now->format(DATE_ATOM)] + $stored;
        $new = null;
        try {
            $new = $this->read($now);
        } catch (\Throwable $exception) {
            $this->logger->warning('The naira rate could not be read.', ['exceptionType' => get_debug_type($exception), 'reason' => $exception instanceof \UnexpectedValueException ? $exception->getMessage() : null]);
        }
        // Compared only with a rate still in use: after three days without one, the new level is taken as real.
        $current = $this->current();
        if ($new !== null && $current !== null && abs($new['rate'] - $current['rate']) * 100 > $current['rate'] * self::MAX_CHANGE_PERCENT) {
            $this->logger->error('The new naira rate was refused: it changed too much.', ['previous' => self::format($current['rate']), 'refused' => self::format($new['rate'])]);
            $new = null;
        }
        if ($new !== null) $value = ['rate' => $new['rate'], 'date' => $new['date']->format(DATE_ATOM)] + $value;

        $setting = $this->setting();
        $setting instanceof SiteSetting ? $setting->setValue($value) : $this->entityManager->persist(new SiteSetting(self::KEY, $value));
        $this->entityManager->flush();

        return $new !== null;
    }

    /** Kobo for an amount in F CFA, rounded up to a whole naira because FeexPay only accepts whole naira. */
    public static function convert(int $xof, int $rate): int
    {
        return intdiv($xof * $rate + 99_999, 100_000) * 100;
    }

    /**
     * Kobo to pay for a cart: the fixed naira price of each product that has one, the rate of the day for the others.
     * A fixed price is used as it is, whatever the F CFA promotion. A coupon takes off the same share as in F CFA.
     *
     * @param array<string, mixed> $cart cart as given by CartService::serializeForApi()
     *
     * @return array{amount: int, converted: bool} converted: the rate was used for at least one article
     */
    public static function cartTotal(array $cart, int $rate): array
    {
        $totals = $cart['totalsByCurrency'][0];
        if (array_filter(array_column($cart['items'], 'fixedNgnMinor')) === []) return ['amount' => self::convert($totals['totalMinor'], $rate), 'converted' => true];

        // In thousandths of a kobo, so that nothing is rounded before the total.
        $sum = $eligible = $eligibleXof = 0;
        $converted = false;
        foreach ($cart['items'] as $item) {
            $fixed = $item['fixedNgnMinor'] ?? null;
            $converted = $converted || $fixed === null;
            $line = $item['quantity'] * ($fixed === null ? $item['unitPrice']['amountMinor'] * $rate : $fixed * 1000);
            $sum += $line;
            // Coupons do not apply to articles on promotion.
            if ($item['unitPrice']['amountMinor'] !== $item['regularUnitPrice']['amountMinor']) continue;
            $eligible += $line;
            $eligibleXof += $item['lineTotal']['amountMinor'];
        }
        if ($eligibleXof > 0) $sum -= intdiv(intdiv($eligible, 1000) * $totals['couponDiscountMinor'], $eligibleXof) * 1000;

        return ['amount' => intdiv($sum + 99_999, 100_000) * 100, 'converted' => $converted];
    }

    /** Naira for 1,000 F CFA. */
    public static function format(int $rate): string
    {
        return sprintf('%d.%02d', intdiv($rate, 100), $rate % 100);
    }

    /** The request holds nothing about the shop or its customers. @return array{rate: int, date: \DateTimeImmutable} */
    private function read(\DateTimeImmutable $now): array
    {
        $response = $this->httpClient->request('GET', self::SOURCE_URL, ['headers' => ['Accept' => 'application/json'], 'timeout' => 4, 'max_duration' => 5, 'max_redirects' => 0]);
        $body = json_decode($response->getContent(), true);
        $value = $body['rates'][self::CURRENCY] ?? null;
        $time = $body['time_last_update_unix'] ?? null;
        if (($body['result'] ?? null) !== 'success' || ($body['base_code'] ?? null) !== 'XOF' || !is_int($time) || (!is_int($value) && !is_float($value))) throw new \UnexpectedValueException('unexpected answer');
        $rate = (int) round($value * 100_000);
        if ($value <= 0 || $rate < 1 || $value > 1_000) throw new \UnexpectedValueException('impossible rate');
        $date = (new \DateTimeImmutable('@'.$time))->setTimezone($now->getTimezone());
        if ($date > $now->modify('+1 hour') || $date->modify(self::VALID_FOR) < $now) throw new \UnexpectedValueException('wrong date');

        return ['rate' => $rate, 'date' => $date];
    }

    /** @return array{rate: int, date: \DateTimeImmutable}|null */
    private function last(): ?array
    {
        $stored = $this->stored();

        return is_int($stored['rate'] ?? null) && is_string($stored['date'] ?? null) ? ['rate' => $stored['rate'], 'date' => new \DateTimeImmutable($stored['date'])] : null;
    }

    /** @return array<string, mixed> */
    private function stored(): array
    {
        $value = $this->setting()?->getValue();

        return is_array($value) ? $value : [];
    }

    private function setting(): ?SiteSetting
    {
        return $this->entityManager->getRepository(SiteSetting::class)->findOneBy(['key' => self::KEY]);
    }
}
