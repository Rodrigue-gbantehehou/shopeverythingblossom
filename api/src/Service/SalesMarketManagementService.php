<?php

namespace App\Service;

use App\Dto\SaveMarketPriceInput;
use App\Dto\SaveSalesMarketInput;
use App\Entity\ProductVariantMarketPrice;
use App\Entity\SalesMarket;
use App\Exception\CatalogManagementException;
use App\Repository\ProductVariantMarketPriceRepository;
use App\Repository\ProductVariantRepository;
use App\Repository\SalesMarketRepository;
use Doctrine\ORM\EntityManagerInterface;

final class SalesMarketManagementService
{
    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly SalesMarketRepository $markets,
        private readonly ProductVariantMarketPriceRepository $prices,
        private readonly ProductVariantRepository $variants,
    ) {
    }

    /** @return list<array<string, mixed>> */
    public function list(bool $activeOnly = false, string $locale = 'en'): array
    {
        $markets = $activeOnly ? $this->markets->findActiveMarkets() : $this->markets->findAllMarkets();
        return array_map(fn (SalesMarket $market): array => $this->serializeMarket($market, $locale), $markets);
    }

    /** @return array<string, mixed> */
    public function create(SaveSalesMarketInput $input, string $locale = 'en'): array
    {
        $countryCode = strtoupper($input->countryCode);
        $currency = strtoupper($input->currency);
        $this->validateCodes($countryCode, $currency);
        if ($this->markets->findOneBy(['countryCode' => $countryCode]) !== null) {
            throw new CatalogManagementException('sales_market_already_exists', 'A market is already configured for this country.', 409, 'countryCode');
        }

        $market = new SalesMarket($countryCode, $currency, $input->active);
        $this->entityManager->persist($market);
        $this->entityManager->flush();

        return $this->serializeMarket($market, $locale);
    }

    /** @return array<string, mixed>|null */
    public function update(string $id, SaveSalesMarketInput $input, string $locale = 'en'): ?array
    {
        $market = $this->markets->find($id);
        if (!$market instanceof SalesMarket) {
            return null;
        }

        $countryCode = strtoupper($input->countryCode);
        $currency = strtoupper($input->currency);
        $this->validateCodes($countryCode, $currency);
        $other = $this->markets->findOneBy(['countryCode' => $countryCode]);
        if ($other instanceof SalesMarket && $other->getId() !== $market->getId()) {
            throw new CatalogManagementException('sales_market_already_exists', 'A market is already configured for this country.', 409, 'countryCode');
        }

        $hasPrices = $this->prices->count(['market' => $market]) > 0;
        if ($hasPrices && ($market->getCountryCode() !== $countryCode || $market->getCurrency() !== $currency)) {
            throw new CatalogManagementException('sales_market_has_prices', 'Remove or replace all market prices before changing its country or currency.', 409, 'currency');
        }

        $market->setCountryCode($countryCode)->setCurrency($currency)->setActive($input->active);
        $this->entityManager->flush();

        return $this->serializeMarket($market, $locale);
    }

    public function getActive(string $id): ?SalesMarket
    {
        if (!preg_match('/^[0-9a-f]{8}-(?:[0-9a-f]{4}-){3}[0-9a-f]{12}$/i', $id)) {
            return null;
        }
        $market = $this->markets->find($id);
        return $market instanceof SalesMarket && $market->isActive() ? $market : null;
    }

    /** @return array{countries: list<array{code: string, name: string}>, currencies: list<array{code: string, name: string}>} */
    public function availableOptions(string $locale = 'en'): array
    {
        $regionData = \ResourceBundle::create($locale, 'ICUDATA-region')?->get('Countries');
        $countryOptions = [];
        if ($regionData instanceof \ResourceBundle) {
            foreach ($regionData as $code => $_name) {
                if (!is_string($code) || !preg_match('/^[A-Z]{2}$/', $code)) continue;
                $name = \Locale::getDisplayRegion('und_' . $code, $locale);
                if ($name !== '' && $name !== $code && $name !== 'Unknown Region') $countryOptions[] = ['code' => $code, 'name' => $name];
            }
        }

        $currencyData = \ResourceBundle::create($locale, 'ICUDATA-curr')?->get('Currencies');
        $currencyOptions = [];
        if ($currencyData instanceof \ResourceBundle) {
            foreach ($currencyData as $code => $entry) {
                if (!is_string($code) || !preg_match('/^[A-Z]{3}$/', $code)) continue;
                $parts = $entry instanceof \ResourceBundle ? iterator_to_array($entry) : [];
                $currencyOptions[] = ['code' => $code, 'name' => is_string($parts[1] ?? null) ? $parts[1] : $code];
            }
        }

        usort($countryOptions, static fn (array $a, array $b): int => strcasecmp($a['name'], $b['name']));
        usort($currencyOptions, static fn (array $a, array $b): int => strcasecmp($a['name'], $b['name']));
        return ['countries' => $countryOptions, 'currencies' => $currencyOptions];
    }

    /** @return list<array<string, mixed>> */
    public function listPrices(string $marketId): ?array
    {
        $market = $this->markets->find($marketId);
        if (!$market instanceof SalesMarket) {
            return null;
        }

        return array_map(static function (ProductVariantMarketPrice $price): array {
            $variant = $price->getVariant();
            $product = $variant->getProduct();
            return [
                'variantId' => $variant->getId(),
                'productId' => $product->getId(),
                'sku' => $variant->getSku(),
                'barcode' => $product->getBarcode(),
                'productSlug' => $product->getSlug(),
                'amountMinor' => $price->getAmountMinor(),
                'currency' => $price->getMarket()->getCurrency(),
            ];
        }, $this->prices->findForMarket($market));
    }

    /** @return array<string, mixed>|null */
    public function setVariantPrice(string $marketId, string $variantId, SaveMarketPriceInput $input): ?array
    {
        $market = $this->markets->find($marketId);
        $variant = $this->variants->find($variantId);
        if (!$market instanceof SalesMarket || !$variant instanceof \App\Entity\ProductVariant) {
            return null;
        }

        if (!$market->isActive()) {
            throw new CatalogManagementException('sales_market_inactive', 'Activate this market before setting prices.', 409, 'market');
        }

        $price = $this->prices->findForVariantAndMarket($variantId, $market);
        if ($price === null) {
            $price = new ProductVariantMarketPrice($variant, $market, $input->amountMinor);
            $this->entityManager->persist($price);
        } else {
            $price->setAmountMinor($input->amountMinor);
        }
        $this->entityManager->flush();

        return [
            'marketId' => $market->getId(),
            'variantId' => $variant->getId(),
            'amountMinor' => $price->getAmountMinor(),
            'currency' => $market->getCurrency(),
        ];
    }

    public function removeVariantPrice(string $marketId, string $variantId): bool
    {
        $market = $this->markets->find($marketId);
        if (!$market instanceof SalesMarket || $this->variants->find($variantId) === null) {
            return false;
        }
        $price = $this->prices->findForVariantAndMarket($variantId, $market);
        if ($price !== null) {
            $this->entityManager->remove($price);
            $this->entityManager->flush();
        }
        return true;
    }

    /** @return array<string, mixed> */
    public function serializeMarket(SalesMarket $market, string $locale): array
    {
        $countryName = \Locale::getDisplayRegion('und_' . $market->getCountryCode(), $locale);
        return [
            'id' => $market->getId(),
            'countryCode' => $market->getCountryCode(),
            'countryName' => $countryName === '' ? $market->getCountryCode() : $countryName,
            'currency' => $market->getCurrency(),
            'active' => $market->isActive(),
        ];
    }

    private function validateCodes(string $countryCode, string $currency): void
    {
        if (!preg_match('/^[A-Z]{2}$/', $countryCode) || \Locale::getDisplayRegion('und_' . $countryCode, 'en') === $countryCode) {
            throw new CatalogManagementException('invalid_country_code', 'Use a valid ISO 3166-1 alpha-2 country code.', 422, 'countryCode');
        }
        $currencyBundle = \ResourceBundle::create('en', 'ICUDATA-curr');
        $currencyList = $currencyBundle instanceof \ResourceBundle ? $currencyBundle->get('Currencies') : null;
        if (!preg_match('/^[A-Z]{3}$/', $currency) || !($currencyList instanceof \ResourceBundle) || $currencyList->get($currency) === null) {
            throw new CatalogManagementException('invalid_currency_code', 'Use a three-letter ISO 4217 currency code.', 422, 'currency');
        }
    }
}
