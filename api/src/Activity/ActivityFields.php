<?php

namespace App\Activity;

use App\Entity as E;

/**
 * White list of what the activity log may copy. A field that is not listed here is never written, and a test asks for
 * a decision on every new entity or field. "hidden" only says that the value changed.
 */
final class ActivityFields
{
    /** Changes made through the administration or a command only. */
    public const TEAM = 'team';
    /** Changes made by anybody, the system included. */
    public const ALL = 'all';

    private const COPY = 200;

    /** @var array<class-string, array{0: string, 1: string, 2: array<string, string>, 3: list<string>}> scope, category, fields with their kind, fields left out */
    public const ENTITIES = [
        E\Product::class => [self::TEAM, 'catalog', ['slug' => 'text', 'priceMinor' => 'money', 'promotionPriceMinor' => 'money', 'priceNgnMinor' => 'money:NGN', 'priceGhsMinor' => 'money:GHS', 'stockQuantity' => 'number', 'brand' => 'text', 'barcode' => 'text', 'packageQuantity' => 'text', 'dataSourceName' => 'text', 'dataSourceUrl' => 'text', 'dataLicense' => 'text', 'dataLicenseUrl' => 'text', 'active' => 'bool', 'featured' => 'bool', 'categories' => 'list'], ['id', 'createdAt', 'updatedAt', 'translations', 'images']],
        E\ProductTranslation::class => [self::TEAM, 'catalog', ['name' => 'text', 'description' => 'text', 'seoTitle' => 'text', 'seoDescription' => 'text'], ['id', 'product', 'locale']],
        E\ProductImage::class => [self::TEAM, 'catalog', ['path' => 'text', 'position' => 'number', 'cover' => 'bool', 'sourceAttribution' => 'text', 'sourceUrl' => 'text', 'license' => 'text', 'licenseUrl' => 'text'], ['id', 'product', 'translations']],
        E\ProductImageTranslation::class => [self::TEAM, 'catalog', ['altText' => 'text'], ['id', 'image', 'locale']],
        E\Category::class => [self::TEAM, 'catalog', ['slug' => 'text', 'imagePath' => 'text', 'icon' => 'text', 'active' => 'bool', 'parent' => 'text'], ['id', 'createdAt', 'translations', 'products', 'children']],
        E\CategoryTranslation::class => [self::TEAM, 'catalog', ['name' => 'text', 'description' => 'text', 'seoTitle' => 'text', 'seoDescription' => 'text'], ['id', 'category', 'locale']],
        E\CampaignBanner::class => [self::TEAM, 'content', ['imagePath' => 'text', 'kind' => 'text', 'mobileImagePath' => 'text', 'position' => 'number', 'active' => 'bool', 'startsAt' => 'date', 'endsAt' => 'date'], ['id', 'translations']],
        E\CampaignBannerTranslation::class => [self::TEAM, 'content', ['heading' => 'text', 'body' => 'text', 'callToActionLabel' => 'text', 'callToActionReference' => 'text'], ['id', 'banner', 'locale']],
        E\CmsPage::class => [self::TEAM, 'content', ['key' => 'text', 'published' => 'bool'], ['id', 'publishedAt', 'translations']],
        E\CmsPageTranslation::class => [self::TEAM, 'content', ['title' => 'text', 'slug' => 'text', 'body' => 'text', 'seoTitle' => 'text', 'seoDescription' => 'text'], ['id', 'page', 'locale']],
        E\FaqItem::class => [self::TEAM, 'content', ['position' => 'number', 'published' => 'bool'], ['id', 'translations']],
        E\FaqTranslation::class => [self::TEAM, 'content', ['question' => 'text', 'answer' => 'text'], ['id', 'faqItem', 'locale']],
        E\Coupon::class => [self::TEAM, 'content', ['code' => 'text', 'discountType' => 'text', 'discountValue' => 'number', 'currency' => 'text', 'startsAt' => 'date', 'endsAt' => 'date', 'usageLimit' => 'number', 'active' => 'bool'], ['id', 'usageCount', 'translations']],
        E\CouponTranslation::class => [self::TEAM, 'content', ['label' => 'text', 'description' => 'text'], ['id', 'coupon', 'locale']],
        E\NewsletterCampaign::class => [self::TEAM, 'content', ['name' => 'text'], ['id', 'createdAt', 'updatedAt', 'translations']],
        E\NewsletterCampaignTranslation::class => [self::TEAM, 'content', ['subject' => 'text', 'body' => 'text'], ['id', 'campaign', 'locale']],
        E\ContactMessage::class => [self::TEAM, 'customers', ['status' => 'code'], ['id', 'name', 'email', 'subject', 'message', 'locale', 'createdAt']],
        E\ProductReview::class => [self::TEAM, 'customers', ['status' => 'code'], ['id', 'product', 'author', 'rating', 'locale', 'title', 'content', 'createdAt']],
        E\CustomerOrder::class => [self::ALL, 'orders', ['status' => 'code', 'totalMinor' => 'money'], ['id', 'orderNumber', 'customer', 'email', 'locale', 'currency', 'subtotalMinor', 'discountMinor', 'shippingMinor', 'createdAt', 'updatedAt', 'items', 'addresses', 'statusHistory']],
        E\OrderStatusHistory::class => [self::ALL, 'orders', ['note' => 'text'], ['id', 'order', 'status', 'createdAt']],
        E\Payment::class => [self::ALL, 'orders', ['status' => 'code', 'amountMinor' => 'money', 'provider' => 'text', 'channel' => 'text', 'failureCode' => 'text'], ['id', 'order', 'providerReference', 'currency', 'idempotencyKey', 'createdAt', 'expiresAt', 'payerPhone', 'redirectUrl', 'lastCheckedAt', 'exchangeRate', 'exchangeRateDate', 'orderTotalMinor', 'bankDetails', 'checkoutCartId']],
        E\Shipment::class => [self::ALL, 'orders', ['methodCode' => 'text', 'carrier' => 'text', 'trackingNumber' => 'text', 'status' => 'code', 'costMinor' => 'money', 'shippedAt' => 'date', 'deliveredAt' => 'date'], ['id', 'order', 'currency']],
        E\OrderRefund::class => [self::ALL, 'orders', ['amountMinor' => 'money', 'refundedOn' => 'date', 'method' => 'code', 'reference' => 'text'], ['id', 'payment', 'currency', 'createdAt']],
        E\Role::class => [self::TEAM, 'team', ['name' => 'text', 'active' => 'bool', 'permissions' => 'access'], ['id', 'code', 'users']],
        E\Permission::class => [self::TEAM, 'team', ['module' => 'text', 'action' => 'text', 'active' => 'bool'], ['id', 'label', 'roles']],
        // The password itself and every code sent by e-mail stay out: only the fact that they changed is kept.
        E\User::class => [self::ALL, 'team', ['email' => 'text', 'active' => 'bool', 'assignedRoles' => 'list', 'password' => 'hidden', 'passwordResetTokenHash' => 'hidden'], ['id', 'pendingEmail', 'emailVerifiedAt', 'emailVerificationTokenHash', 'emailVerificationExpiresAt', 'passwordResetExpiresAt', 'createdAt']],
        E\SiteSetting::class => [self::ALL, 'settings', ['value' => 'setting'], ['id', 'key', 'updatedAt']],
    ];

    /** Never logged as such: part of an order already logged, browsing, or technical records. */
    public const IGNORED = [
        E\ActivityLog::class, E\ActivityChain::class, E\Address::class, E\CartItem::class, E\ShoppingCart::class, E\Wishlist::class, E\WishlistItem::class,
        E\CouponRedemption::class, E\NewsletterSubscriber::class, E\OrderAddress::class, E\OrderItem::class, E\OrderNotification::class,
        E\PaymentWebhookReceipt::class, E\RefreshToken::class,
    ];

    /** @return array{field: string, kind: string, before: mixed, after: mixed, currency?: string} */
    public static function change(string $field, string $kind, mixed $before, mixed $after, ?string $currency = null): array
    {
        if ($kind === 'hidden') [$before, $after] = [null, null];
        elseif ($kind === 'text') [$before, $after] = self::excerpt(self::value($before), self::value($after));
        else [$before, $after] = [self::value($before), self::value($after)];

        return ['field' => $field, 'kind' => $kind, 'before' => $before, 'after' => $after] + ($currency === null ? [] : ['currency' => $currency]);
    }

    /** Settings: known keys only. A secret, or anything added later, is only reported as changed. @return list<array<string, mixed>> */
    public static function setting(string $key, mixed $before, mixed $after): array
    {
        $before = is_array($before) ? $before : [];
        $after = is_array($after) ? $after : [];
        $changes = [];
        $add = static function (string $field, string $kind, mixed $old, mixed $new) use (&$changes): void {
            if ($old !== $new) $changes[] = self::change($field, $kind, $old, $new);
        };
        if ($key === 'order.alerts') {
            $add('alertsEnabled', 'bool', $before['enabled'] ?? null, $after['enabled'] ?? null);
            $add('alertRecipients', 'list', $before['recipients'] ?? null, $after['recipients'] ?? null);
            $add('alertLocale', 'text', $before['locale'] ?? null, $after['locale'] ?? null);
        } elseif ($key === 'payment.naira_rate') {
            // The attempts to read the rate are not a change of the rate.
            $add('nairaRate', 'rate', $before['rate'] ?? null, $after['rate'] ?? null);
        } elseif ($key === 'commerce.settings') {
            $add('checkoutEnabled', 'bool', $before['checkoutEnabled'] ?? null, $after['checkoutEnabled'] ?? null);
            $methods = static fn (array $settings): array => array_map(static fn (array $m): string => sprintf('%s: %s, %s', $m['nameEn'] ?? $m['code'] ?? '?', ($m['pricing'] ?? '') === 'free' ? '0' : ($m['amountMinor'] ?? '?').' '.($m['currency'] ?? ''), ($m['active'] ?? false) ? 'on' : 'off'), array_values(array_filter($settings['shipping']['methods'] ?? [], is_array(...))));
            $add('shippingMethods', 'list', $methods($before), $methods($after));
            if ($methods($before) === $methods($after)) $add('shippingDetails', 'hidden', $before['shipping']['methods'] ?? [], $after['shipping']['methods'] ?? []);
            foreach (['cancellation', 'refund'] as $policy) foreach (['en', 'fr'] as $locale) {
                $add("policy.$policy.$locale", 'text', $before['policies'][$policy][$locale] ?? '', $after['policies'][$policy][$locale] ?? '');
            }
            foreach (array_unique([...array_keys($before['providers'] ?? []), ...array_keys($after['providers'] ?? [])]) as $provider) {
                $add("provider.$provider", 'bool', $before['providers'][$provider]['enabled'] ?? false, $after['providers'][$provider]['enabled'] ?? false);
                $add("providerSettings.$provider", 'hidden', $before['providers'][$provider]['fields'] ?? [], $after['providers'][$provider]['fields'] ?? []);
            }
        } elseif ($key === 'commerce.payment_credentials') {
            foreach (array_unique([...array_keys($before), ...array_keys($after)]) as $provider) $add("paymentKeys.$provider", 'hidden', $before[$provider] ?? [], $after[$provider] ?? []);
        } else {
            $add('value', 'hidden', $before, $after);
        }

        return $changes;
    }

    private static function value(mixed $value): mixed
    {
        return match (true) {
            $value instanceof \DateTimeInterface => $value->format(DATE_ATOM),
            is_string($value) => mb_scrub($value),
            is_array($value) => array_map(static fn (mixed $item): string => mb_substr(mb_scrub((string) $item), 0, self::COPY), array_slice(array_values($value), 0, 60)),
            is_scalar($value), $value === null => $value,
            default => null,
        };
    }

    /** Long texts keep the part that differs. @return array{mixed, mixed} */
    private static function excerpt(mixed $before, mixed $after): array
    {
        $start = 0;
        if (is_string($before) && is_string($after) && max(mb_strlen($before), mb_strlen($after)) > self::COPY) {
            // Position of the first different byte, then back to a whole character.
            $same = strspn($before ^ $after, "\0");
            $start = max(0, mb_strlen(mb_strcut($before, 0, $same)) - 40);
        }
        $cut = static fn (mixed $text): mixed => !is_string($text) ? $text : ($start > 0 ? '…' : '').mb_substr($text, $start, self::COPY).(mb_strlen($text) > $start + self::COPY ? '…' : '');

        return [$cut($before), $cut($after)];
    }
}
