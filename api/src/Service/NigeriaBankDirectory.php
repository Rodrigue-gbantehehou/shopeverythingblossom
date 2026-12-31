<?php

namespace App\Service;

use App\Payment\FeexPayProviderDefinition;
use Psr\Log\LoggerInterface;
use Symfony\Contracts\Cache\CacheInterface;
use Symfony\Contracts\Cache\ItemInterface;

/** Banks that FeexPay accepts for "Pay with Bank". An empty list means that FeexPay could not be read. */
final readonly class NigeriaBankDirectory
{
    public function __construct(
        private CacheInterface $cache,
        private FeexPayProviderDefinition $gateway,
        private CommerceSettingsService $commerce,
        private LoggerInterface $logger,
    ) {
    }

    /** @return list<array{code: string, name: string}> */
    public function all(): array
    {
        $credentials = $this->commerce->credentialsForProvider(FeexPayProviderDefinition::CODE);

        return $this->cache->get('feexpay.nigeria_banks.v2.'.($credentials['sandbox'] ?? 'none'), function (ItemInterface $item) use ($credentials): array {
            try {
                $banks = $this->gateway->nigeriaBanks($credentials);
                $item->expiresAfter($banks === [] ? 30 : 600);

                return $banks;
            } catch (\Throwable $exception) {
                $this->logger->warning('FeexPay bank list could not be read.', ['exceptionType' => get_debug_type($exception)]);
                // Short, so that the customers of an outage do not each wait for FeexPay.
                $item->expiresAfter(30);

                return [];
            }
        });
    }

    /** @return array{code: string, name: string}|null */
    public function find(string $code): ?array
    {
        foreach ($this->all() as $bank) if ($bank['code'] === $code) return $bank;

        return null;
    }
}
