<?php

namespace App\Security;

/**
 * The sections of the administration, and what "view" and "manage" really open in each one.
 * Every code listed here is checked by a controller. "manage" always contains "view".
 */
final class AccessAreas
{
    public const NONE = 'none';
    public const VIEW = 'view';
    public const MANAGE = 'manage';

    public const TEAM = 'team';

    /** @var array<string, array<string, list<string>>> */
    public const AREAS = [
        'dashboard' => [self::VIEW => ['dashboard.read']],
        'orders' => [self::VIEW => ['orders.read'], self::MANAGE => ['orders.read', 'orders.manage']],
        'catalog' => [self::VIEW => ['catalog.read'], self::MANAGE => ['catalog.read', 'catalog.manage']],
        'customers' => [self::VIEW => ['customers.read'], self::MANAGE => ['customers.read', 'customers.manage']],
        'reviews' => [self::VIEW => ['reviews.read'], self::MANAGE => ['reviews.read', 'reviews.manage']],
        'messages' => [self::VIEW => ['contact.read'], self::MANAGE => ['contact.read', 'contact.manage']],
        'content' => [self::VIEW => ['content.read'], self::MANAGE => ['content.read', 'content.manage']],
        'media' => [self::VIEW => ['media.read'], self::MANAGE => ['media.read', 'media.manage']],
        'coupons' => [self::VIEW => ['coupons.read'], self::MANAGE => ['coupons.read', 'coupons.manage']],
        'newsletter' => [self::VIEW => ['newsletter.read'], self::MANAGE => ['newsletter.read', 'newsletter.manage']],
        'settings' => [self::VIEW => ['commerce_settings.read'], self::MANAGE => ['commerce_settings.read', 'commerce_settings.manage']],
        'activity' => [self::VIEW => ['activity.read']],
        self::TEAM => [self::VIEW => ['roles.read'], self::MANAGE => ['roles.read', 'roles.manage', 'users.assign_roles']],
    ];

    /** Rights outside the sections that still make a role stronger than another one. */
    private const OTHER_CODES = ['permissions.read', 'permissions.manage'];

    /** @return list<string> */
    public static function codes(string $area, string $level): array
    {
        return self::AREAS[$area][$level] ?? [];
    }

    /** @return list<string> Every code of one section. */
    public static function allCodes(string $area): array
    {
        return array_values(array_unique(array_merge(...array_values(self::AREAS[$area]))));
    }

    /** @param list<string> $codes @return list<string> Codes that open something; leftovers from old settings are ignored. */
    public static function known(array $codes): array
    {
        $known = self::OTHER_CODES;
        foreach (array_keys(self::AREAS) as $area) {
            $known = [...$known, ...self::allCodes($area)];
        }

        return array_values(array_intersect(array_unique($codes), $known));
    }

    /** @param list<string> $codes Highest level whose codes are all held. */
    public static function level(string $area, array $codes): string
    {
        $level = self::NONE;
        foreach (self::AREAS[$area] as $name => $required) {
            if (array_diff($required, $codes) === []) {
                $level = $name;
            }
        }

        return $level;
    }

    /** @param list<string> $codes @return array<string, string> */
    public static function levels(array $codes): array
    {
        $levels = [];
        foreach (array_keys(self::AREAS) as $area) {
            $levels[$area] = self::level($area, $codes);
        }

        return $levels;
    }

    /** @param list<string> $codes @return list<string> Sections holding rights beyond the displayed level. */
    public static function partial(array $codes): array
    {
        return array_values(array_filter(
            array_keys(self::AREAS),
            static fn (string $area): bool => array_diff(array_intersect(self::allCodes($area), $codes), self::codes($area, self::level($area, $codes))) !== [],
        ));
    }
}
