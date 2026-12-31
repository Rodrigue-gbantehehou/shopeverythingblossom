<?php

namespace App\Activity;

/** Turns what the browser declares into a short readable name. A browser can lie: this helps to recognise a device, it proves nothing. */
final class DeviceName
{
    public static function describe(?string $userAgent, ?string $model = null): ?string
    {
        $agent = (string) $userAgent;
        $model = self::model($model);
        if (trim($agent) === '' && $model === null) return null;

        $android = preg_match('/Android(?: ([\d.]+))?(?:; ([^;)]+))?/', $agent, $a) === 1;
        $system = match (true) {
            preg_match('/iPhone OS ([\d_]+)/', $agent, $m) === 1 => 'iPhone, iOS '.self::version($m[1]),
            preg_match('/iPad.*? OS ([\d_]+)/', $agent, $m) === 1 => 'iPad, iPadOS '.self::version($m[1]),
            // Chrome on Android always says "Android 10; K": that model and version are not real.
            $android && ($a[2] ?? '') === 'K' => $model ?? 'Android',
            $android => ($model ?? self::model(preg_replace('/ Build\/.*/', '', $a[2] ?? '')) ?? 'Android').(($a[1] ?? '') === '' ? '' : ', Android '.self::version($a[1])),
            str_contains($agent, 'Windows') => 'Windows',
            str_contains($agent, 'CrOS') => 'Chromebook',
            str_contains($agent, 'Macintosh') => 'Mac',
            str_contains($agent, 'Linux') => 'Linux',
            default => $model,
        };
        $browser = match (true) {
            preg_match('/Edg(?:e|A|iOS)?\/(\d+)/', $agent, $m) === 1 => 'Edge '.$m[1],
            preg_match('/OPR\/(\d+)/', $agent, $m) === 1 => 'Opera '.$m[1],
            preg_match('/SamsungBrowser\/(\d+)/', $agent, $m) === 1 => 'Samsung Internet '.$m[1],
            preg_match('/(?:Firefox|FxiOS)\/(\d+)/', $agent, $m) === 1 => 'Firefox '.$m[1],
            preg_match('/(?:Chrome|CriOS)\/(\d+)/', $agent, $m) === 1 => 'Chrome '.$m[1],
            preg_match('/Version\/(\d+).*Safari/', $agent, $m) === 1 => 'Safari '.$m[1],
            default => null,
        };
        $name = implode(' · ', array_filter([$system, $browser]));

        return mb_substr($name === '' ? self::clean($agent) : $name, 0, 190);
    }

    /** Model given by the browser at sign-in, for phones that hide it from the user agent. */
    public static function model(mixed $model): ?string
    {
        $model = is_string($model) ? trim(self::clean($model)) : '';

        return $model === '' || $model === 'K' ? null : mb_substr($model, 0, 80);
    }

    private static function clean(string $text): string
    {
        return mb_substr((string) preg_replace('/[^\p{L}\p{N} .,_()\/+-]/u', '', mb_scrub($text)), 0, 190);
    }

    private static function version(string $version): string
    {
        return implode('.', array_slice(preg_split('/[._]/', $version) ?: [], 0, 2));
    }
}
