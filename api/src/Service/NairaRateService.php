<?php

namespace App\Service;

use App\Entity\SiteSetting;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Log\LoggerInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;

/**
 * F CFA to naira rate, read once a day from a public source by the scheduled task.
 * Without a recent rate, payments from Nigeria are neither shown nor accepted.
 */
final readonly class NairaRateService
{
    public const CURRENCY = 'NGN';
    public const SOURCE_URL = 'https://open.er-api.com/v6/latest/XOF';
    private const KEY = 'payment.naira_rate';
    /** The source publishes a new rate every day, about twenty minutes later each time. */
    private const REFRESH_AFTER = '+24 hours 30 minutes';
    private const RETRY_AFTER = '+1 hour';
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
        $now = new \DateTimeImmutable();
        $stored = $this->stored();
        $last = $this->last();
        $attemptedAt = isset($stored['attemptedAt']) ? new \DateTimeImmutable($stored['attemptedAt']) : null;
        if (($last !== null && $last['date']->modify(self::REFRESH_AFTER) > $now) || ($attemptedAt !== null && $attemptedAt->modify(self::RETRY_AFTER) > $now)) return false;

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

        $setting = $this->entityManager->getRepository(SiteSetting::class)->findOneBy(['key' => self::KEY]);
        $setting instanceof SiteSetting ? $setting->setValue($value) : $this->entityManager->persist(new SiteSetting(self::KEY, $value));
        try {
            $this->entityManager->flush();
        } catch (UniqueConstraintViolationException) {
            // Two scheduled runs overlapped on the very first reading: the other one has saved it.
            return false;
        }

        return $new !== null;
    }

    /** Kobo for an amount in F CFA, rounded up to a whole naira because FeexPay only accepts whole naira. */
    public static function convert(int $xof, int $rate): int
    {
        return intdiv($xof * $rate + 99_999, 100_000) * 100;
    }

    /** Naira for 1,000 F CFA. */
    public static function format(int $rate): string
    {
        return sprintf('%d.%02d', intdiv($rate, 100), $rate % 100);
    }

    /** The request holds nothing about the shop or its customers. @return array{rate: int, date: \DateTimeImmutable} */
    private function read(\DateTimeImmutable $now): array
    {
        $response = $this->httpClient->request('GET', self::SOURCE_URL, ['headers' => ['Accept' => 'application/json'], 'timeout' => 8, 'max_duration' => 10, 'max_redirects' => 0]);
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
        $value = $this->entityManager->getRepository(SiteSetting::class)->findOneBy(['key' => self::KEY])?->getValue();

        return is_array($value) ? $value : [];
    }
}
