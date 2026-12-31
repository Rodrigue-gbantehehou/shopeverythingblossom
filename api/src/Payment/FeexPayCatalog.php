<?php

namespace App\Payment;

/**
 * Single list of the countries and networks of FeexPay, taken from its API v2 documentation (2026-12-31).
 * To add one, add it here: the checkout, the checks, the e-mails and the administration all read this list.
 */
final class FeexPayCatalog
{
    /** The customer approves on the phone. */
    public const PHONE = 'phone';
    /** FeexPay returns the page where the customer pays. */
    public const REDIRECT = 'redirect';
    /** The customer first gets a code by dialling `ussd`. */
    public const CODE = 'code';
    public const BANK_TRANSFER = 'bank_transfer';
    public const BANK_PAGE = 'bank_page';
    public const FLOWS = [self::PHONE, self::REDIRECT, self::CODE, self::BANK_TRANSFER, self::BANK_PAGE];

    /**
     * `phone` is the national number, without the dialling code. Per network:
     * - `hosts`: exact hosts allowed for the payment page, besides feexpay.me. With PHONE, the page is optional:
     *   the documentation of Moov CI and Free Senegal is ambiguous, so both answers are supported.
     * - `urls`: return addresses that the network documents; `plain`: it documents no description field.
     * - `min` and `max`: in whole units of the currency, 100 and 2,000,000 when absent.
     */
    private const COUNTRIES = [
        'BJ' => ['name' => ['en' => 'Benin', 'fr' => 'Bénin'], 'currency' => 'XOF', 'dial' => '229', 'phone' => '01\d{8}', 'example' => '01 97 00 00 00', 'networks' => [
            'mtn' => ['name' => 'MTN MoMo', 'flow' => self::PHONE],
            'moov' => ['name' => 'Moov Money', 'flow' => self::PHONE],
            'celtiis_bj' => ['name' => 'Celtiis Cash', 'flow' => self::PHONE],
        ]],
        'NG' => ['name' => ['en' => 'Nigeria', 'fr' => 'Nigeria'], 'currency' => 'NGN', 'dial' => null, 'phone' => null, 'example' => null, 'networks' => [
            'bank_transfer_ng' => ['name' => ['en' => 'Bank transfer', 'fr' => 'Virement bancaire'], 'flow' => self::BANK_TRANSFER, 'max' => 10_000_000],
            'pay_with_bank_ng' => ['name' => 'Pay with Bank', 'flow' => self::BANK_PAGE, 'min' => 200, 'max' => 10_000_000, 'hosts' => ['checkout.korapay.com']],
        ]],
        'TG' => ['name' => ['en' => 'Togo', 'fr' => 'Togo'], 'currency' => 'XOF', 'dial' => '228', 'phone' => '\d{8}', 'example' => '90 00 00 00', 'networks' => [
            'togocom_tg' => ['name' => 'Togocom', 'flow' => self::PHONE, 'plain' => true],
            'moov_tg' => ['name' => 'Moov Money', 'flow' => self::PHONE, 'plain' => true],
        ]],
        'CI' => ['name' => ['en' => 'Côte d’Ivoire', 'fr' => 'Côte d’Ivoire'], 'currency' => 'XOF', 'dial' => '225', 'phone' => '0\d{9}', 'example' => '07 00 00 00 00', 'networks' => [
            'mtn_ci' => ['name' => 'MTN MoMo', 'flow' => self::PHONE],
            'moov_ci' => ['name' => 'Moov Money', 'flow' => self::PHONE, 'hosts' => ['pay.moov.com'], 'urls' => ['return_url']],
            'wave_ci' => ['name' => 'Wave', 'flow' => self::REDIRECT, 'hosts' => ['pay.wave.com'], 'urls' => ['return_url', 'cancel_url']],
            'orange_ci' => ['name' => 'Orange Money', 'flow' => self::REDIRECT, 'hosts' => ['mpayment.orange-money.com'], 'urls' => ['return_url']],
            'djamo_ci' => ['name' => 'Djamo', 'flow' => self::REDIRECT, 'hosts' => ['pay.djamo.com'], 'urls' => ['return_url', 'cancel_url']],
        ]],
        'SN' => ['name' => ['en' => 'Senegal', 'fr' => 'Sénégal'], 'currency' => 'XOF', 'dial' => '221', 'phone' => '\d{9}', 'example' => '77 000 00 00', 'networks' => [
            'orange_sn' => ['name' => 'Orange Money', 'flow' => self::REDIRECT, 'hosts' => ['sugu.orange-sonatel.com'], 'urls' => ['return_url', 'cancel_url']],
            'wave_sn' => ['name' => 'Wave', 'flow' => self::REDIRECT, 'hosts' => ['pay.wave.com'], 'urls' => ['return_url', 'cancel_url']],
            'free_sn' => ['name' => 'Free Money', 'flow' => self::PHONE, 'urls' => ['return_url']],
        ]],
        'BF' => ['name' => ['en' => 'Burkina Faso', 'fr' => 'Burkina Faso'], 'currency' => 'XOF', 'dial' => '226', 'phone' => '\d{8}', 'example' => '70 00 00 00', 'networks' => [
            'moov_bf' => ['name' => 'Moov Money', 'flow' => self::PHONE, 'plain' => true],
            'orange_bf' => ['name' => 'Orange Money', 'flow' => self::CODE, 'ussd' => '#144*4*6*{amount}#', 'plain' => true],
            'wave_bf' => ['name' => 'Wave', 'flow' => self::REDIRECT, 'hosts' => ['pay.wave.com'], 'plain' => true],
        ]],
        'CG' => ['name' => ['en' => 'Congo-Brazzaville', 'fr' => 'Congo-Brazzaville'], 'currency' => 'XAF', 'dial' => '242', 'phone' => '0\d{8}', 'example' => '06 000 00 00', 'networks' => [
            'mtn_cg' => ['name' => 'MTN MoMo', 'flow' => self::PHONE],
        ]],
    ];

    /** @return list<string> */
    public static function countries(): array
    {
        return array_keys(self::COUNTRIES);
    }

    /** @return array{name: array{en: string, fr: string}, currency: string, dial: ?string, phone: ?string, example: ?string, networks: array<string, array<string, mixed>>} */
    public static function country(string $code): array
    {
        return self::COUNTRIES[$code];
    }

    /** @return list<string> */
    public static function channels(): array
    {
        return [...array_merge(...array_map(static fn (array $country): array => array_keys($country['networks']), array_values(self::COUNTRIES))), FeexPayProviderDefinition::CARD];
    }

    public static function countryOf(?string $channel): ?string
    {
        foreach (self::COUNTRIES as $code => $country) if (isset($country['networks'][$channel ?? ''])) return $code;

        return null;
    }

    /** @return array{code: string, country: string, currency: string, flow: string, min: int, max: int, hosts: list<string>, urls: list<string>, plain: bool, ussd: ?string}|null */
    public static function network(?string $channel): ?array
    {
        $country = self::countryOf($channel);
        if ($country === null) return null;

        return ['code' => (string) $channel, 'country' => $country, 'currency' => self::COUNTRIES[$country]['currency']] + array_diff_key(self::COUNTRIES[$country]['networks'][$channel], ['name' => 0])
            + ['min' => 100, 'max' => 2_000_000, 'hosts' => [], 'urls' => [], 'plain' => false, 'ussd' => null];
    }

    public static function name(string $channel, string $locale): string
    {
        $name = self::COUNTRIES[self::countryOf($channel) ?? '']['networks'][$channel]['name'] ?? ($channel === FeexPayProviderDefinition::CARD ? 'Visa / Mastercard' : $channel);

        return is_array($name) ? $name[$locale === 'fr' ? 'fr' : 'en'] : $name;
    }

    /** Name with its country, except for Benin where the store is. */
    public static function label(string $channel, string $locale): string
    {
        $country = self::countryOf($channel);

        return self::name($channel, $locale).($country === null || $country === 'BJ' ? '' : ' ('.self::COUNTRIES[$country]['name'][$locale === 'fr' ? 'fr' : 'en'].')');
    }

    /** Dialling code followed by the national number, or null when the number is not valid in this country. */
    public static function normalizePhone(string $country, string $phone): ?string
    {
        ['dial' => $dial, 'phone' => $pattern] = self::COUNTRIES[$country];
        if ($dial === null || $pattern === null) return null;
        $digits = preg_replace('/[\s.()\-]/', '', trim($phone)) ?? '';
        $national = preg_replace('/^(?:\+|00)?'.$dial.'(?='.$pattern.'$)/', '', $digits) ?? '';

        return preg_match('/^'.$pattern.'$/D', $national) === 1 ? $dial.$national : null;
    }

    /** Naira are stored in kobo; the two CFA francs have no smaller unit. */
    public static function minorUnits(?string $currency): int
    {
        return $currency === 'NGN' ? 100 : 1;
    }

    public static function acceptsAmount(string $channel, int $amountMinor): bool
    {
        $network = self::network($channel);
        if ($network === null) return false;
        $unit = self::minorUnits($network['currency']);

        return $amountMinor % $unit === 0 && $amountMinor >= $network['min'] * $unit && $amountMinor <= $network['max'] * $unit;
    }
}
