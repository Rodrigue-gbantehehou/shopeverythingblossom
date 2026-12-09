<?php

namespace App\Service;

use App\Entity\CartItem;
use App\Entity\ProductVariant;
use App\Entity\ShoppingCart;
use App\Entity\SalesMarket;
use App\Entity\User;
use App\Exception\CartOperationException;
use App\Repository\CouponRepository;
use App\Repository\CartItemRepository;
use App\Repository\ProductImageRepository;
use App\Repository\ProductImageTranslationRepository;
use App\Repository\ProductTranslationRepository;
use App\Repository\ProductVariantRepository;
use App\Repository\ProductVariantMarketPriceRepository;
use App\Repository\ShoppingCartRepository;
use App\Util\UuidGenerator;
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

final class CartService
{
    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly ShoppingCartRepository $carts,
        private readonly CartItemRepository $cartItems,
        private readonly ProductVariantRepository $variants,
        private readonly ProductVariantMarketPriceRepository $marketPrices,
        private readonly CouponRepository $coupons,
        private readonly ProductPromotionPricingService $promotionPricing,
        private readonly ProductTranslationRepository $productTranslations,
        private readonly ProductImageRepository $productImages,
        private readonly ProductImageTranslationRepository $productImageTranslations,
        #[Autowire('%env(int:CART_TTL)%')]
        private readonly int $cartTtl,
    ) {
    }

    /** @return array{cart: ShoppingCart, cookieToken: ?string, clearGuestCookie: bool} */
    public function getOrCreate(?User $user, ?string $guestToken, ?SalesMarket $market = null): array
    {
        $now = new \DateTimeImmutable();
        if ($user !== null) {
            return $this->entityManager->wrapInTransaction(function () use ($user, $guestToken, $now, $market): array {
                $this->entityManager->lock($user, LockMode::PESSIMISTIC_WRITE);
                $userCart = $this->carts->findActiveForUser($user, $now);
                $guestCart = $guestToken === null || $guestToken === ''
                    ? null
                    : $this->carts->findByGuestTokenHash(hash('sha256', $guestToken));
                $validGuestCart = $guestCart !== null && $guestCart->getExpiresAt() > $now;

                if ($validGuestCart && $userCart === null) {
                    $userCart = $guestCart;
                    $userCart->setUser($user)->setGuestTokenHash(null);
                } elseif ($validGuestCart && $userCart !== null) {
                    $this->assertCheckoutIsNotActive($userCart);
                    $this->mergeGuestCart($guestCart, $userCart);
                    $this->entityManager->remove($guestCart);
                }

                if ($userCart === null) {
                    $userCart = new ShoppingCart($this->expirationFromNow(), $user);
                    $userCart->setMarket($market);
                    $this->entityManager->persist($userCart);
                }

                $this->applyMarket($userCart, $market);

                return ['cart' => $userCart, 'cookieToken' => null, 'clearGuestCookie' => $guestToken !== null && $guestToken !== ''];
            });
        }

        $guestCart = $guestToken === null || $guestToken === ''
            ? null
            : $this->carts->findByGuestTokenHash(hash('sha256', $guestToken));
        if ($guestCart !== null && $guestCart->getExpiresAt() > $now) {
            $this->applyMarket($guestCart, $market);
            return ['cart' => $guestCart, 'cookieToken' => $guestToken, 'clearGuestCookie' => false];
        }

        $newGuestToken = $this->newOpaqueToken();
        $cart = new ShoppingCart($this->expirationFromNow(), null, hash('sha256', $newGuestToken));
        $cart->setMarket($market);
        $this->entityManager->persist($cart);
        $this->entityManager->flush();

        return ['cart' => $cart, 'cookieToken' => $newGuestToken, 'clearGuestCookie' => false];
    }

    /** Read the existing cart without creating, merging, touching, or changing its market. */
    public function findCurrent(?User $user, ?string $guestToken): ?ShoppingCart
    {
        $now = new \DateTimeImmutable();
        if ($user !== null) {
            $cart = $this->carts->findActiveForUser($user, $now);
            if ($cart !== null) {
                return $cart;
            }
        }

        if ($guestToken === null || $guestToken === '') {
            return null;
        }

        $cart = $this->carts->findByGuestTokenHash(hash('sha256', $guestToken));
        return $cart !== null && $cart->getExpiresAt() > $now ? $cart : null;
    }

    public function addItem(ShoppingCart $cart, string $variantId, int $quantity): void
    {
        $this->entityManager->wrapInTransaction(function () use ($cart, $variantId, $quantity): void {
            $this->entityManager->lock($cart, LockMode::PESSIMISTIC_WRITE);
            $this->assertCheckoutIsNotActive($cart);
            $variant = $this->variants->findActiveById($variantId);
            if ($variant === null) {
                throw new CartOperationException('variant_unavailable', 'This product option is not available.', 409);
            }
            if ($cart->getMarket() !== null && $this->marketPrices->findForVariantAndMarket($variantId, $cart->getMarket()) === null) {
                throw new CartOperationException('variant_not_priced_for_market', 'This product option has no price for the selected market.', 409);
            }

            $available = $variant->getInventory()?->getAvailable() ?? 0;
            $item = $this->findItem($cart, $variantId);
            $nextQuantity = $quantity + ($item?->getQuantity() ?? 0);
            if ($available < $nextQuantity && !$variant->isBackorderAllowed()) {
                throw new CartOperationException('insufficient_stock', 'The requested quantity is not currently available.', 409);
            }

            if ($item === null) {
                $item = new CartItem($variant, $quantity);
                $item->setCart($cart);
                $this->entityManager->persist($item);
            } else {
                $item->setQuantity($nextQuantity);
            }
            $cart->setExpiresAt($this->expirationFromNow());
        });
    }

    public function updateItem(ShoppingCart $cart, string $variantId, int $quantity): void
    {
        $this->entityManager->wrapInTransaction(function () use ($cart, $variantId, $quantity): void {
            $this->entityManager->lock($cart, LockMode::PESSIMISTIC_WRITE);
            $this->assertCheckoutIsNotActive($cart);
            $item = $this->findItem($cart, $variantId);
            if ($item === null) {
                throw new CartOperationException('cart_item_not_found', 'This item is not in the cart.', 404);
            }

            $variant = $this->variants->findActiveById($variantId);
            if ($variant === null) {
                throw new CartOperationException('variant_unavailable', 'This product option is not available.', 409);
            }

            $available = $variant->getInventory()?->getAvailable() ?? 0;
            if ($available < $quantity && !$variant->isBackorderAllowed()) {
                throw new CartOperationException('insufficient_stock', 'The requested quantity is not currently available.', 409);
            }

            $item->setQuantity($quantity);
            $cart->setExpiresAt($this->expirationFromNow());
        });
    }

    public function removeItem(ShoppingCart $cart, string $variantId): void
    {
        $this->entityManager->wrapInTransaction(function () use ($cart, $variantId): void {
            $this->entityManager->lock($cart, LockMode::PESSIMISTIC_WRITE);
            $this->assertCheckoutIsNotActive($cart);
            $item = $this->findItem($cart, $variantId);
            if ($item !== null) {
                if (count($this->cartItems->findForCart($cart)) <= 1) {
                    $cart->setCoupon(null);
                }
                $this->entityManager->remove($item);
            }
            $cart->setExpiresAt($this->expirationFromNow());
        });
    }

    public function applyCoupon(ShoppingCart $cart, string $code): void
    {
        $this->entityManager->wrapInTransaction(function () use ($cart, $code): void {
            $this->entityManager->lock($cart, LockMode::PESSIMISTIC_WRITE);
            $this->assertCheckoutIsNotActive($cart);
            if ($this->cartItems->findForCart($cart) === []) {
                throw new CartOperationException('cart_empty', 'Add an item before applying a coupon.', 409);
            }
            $coupon = $this->coupons->findByCode($code);
            if ($coupon === null || !$this->isCouponUsable($coupon)) {
                throw new CartOperationException('coupon_unavailable', 'This coupon is invalid or unavailable.', 422);
            }

            if (!in_array($coupon->getDiscountType(), ['percent', 'fixed'], true)
                || ($coupon->getDiscountType() === 'percent' && ($coupon->getDiscountValue() < 1 || $coupon->getDiscountValue() > 100))
                || ($coupon->getDiscountType() === 'fixed' && ($coupon->getDiscountValue() < 1 || $coupon->getCurrency() === null))) {
                throw new CartOperationException('coupon_configuration_invalid', 'This coupon is not configured for cart use.', 422);
            }

            $hasCouponCurrency = false;
            if ($coupon->getDiscountType() === 'fixed') {
                $items = $this->cartItems->findForCart($cart);
                $activePromotions = $this->promotionPricing->findActive(array_map(static fn (CartItem $item): ProductVariant => $item->getVariant(), $items));
                foreach ($items as $item) {
                    $variant = $item->getVariant();
                    $marketPrice = $cart->getMarket() === null ? null : $this->marketPrices->findForVariantAndMarket($variant->getId(), $cart->getMarket());
                    $currency = $cart->getMarket()?->getCurrency() ?? $variant->getCurrency();
                    $regularPrice = $marketPrice?->getAmountMinor() ?? $variant->getPriceMinor();
                    $promotion = $this->promotionPricing->apply($activePromotions[$variant->getId()] ?? null, $regularPrice, $currency)['promotion'];
                    if ($promotion === null && $currency === $coupon->getCurrency() && ($cart->getMarket() === null || $marketPrice !== null)) {
                        $hasCouponCurrency = true;
                        break;
                    }
                }
            }

            $items = $this->cartItems->findForCart($cart);
            $activePromotions = $this->promotionPricing->findActive(array_map(static fn (CartItem $item): ProductVariant => $item->getVariant(), $items));
            $hasCouponEligibleLine = false;
            foreach ($items as $item) {
                $variant = $item->getVariant();
                $marketPrice = $cart->getMarket() === null ? null : $this->marketPrices->findForVariantAndMarket($variant->getId(), $cart->getMarket());
                $currency = $cart->getMarket()?->getCurrency() ?? $variant->getCurrency();
                $regularPrice = $marketPrice?->getAmountMinor() ?? $variant->getPriceMinor();
                $promotion = $this->promotionPricing->apply($activePromotions[$variant->getId()] ?? null, $regularPrice, $currency)['promotion'];
                if ($promotion === null) {
                    $hasCouponEligibleLine = true;
                }
            }
            if (!$hasCouponEligibleLine) {
                throw new CartOperationException('coupon_no_eligible_items', 'This coupon cannot be combined with the active product promotions in the cart.', 422);
            }
            if ($coupon->getDiscountType() === 'fixed' && !$hasCouponCurrency) {
                throw new CartOperationException('coupon_currency_mismatch', 'This coupon does not match the currency of any eligible cart item.', 422);
            }

            $cart->setCoupon($coupon)->setExpiresAt($this->expirationFromNow());
        });
    }

    public function removeCoupon(ShoppingCart $cart): void
    {
        $this->entityManager->wrapInTransaction(function () use ($cart): void {
            $this->entityManager->lock($cart, LockMode::PESSIMISTIC_WRITE);
            $this->assertCheckoutIsNotActive($cart);
            $cart->setCoupon(null)->setExpiresAt($this->expirationFromNow());
        });
    }

    /** @return array<string, mixed> */
    public function serializeForApi(ShoppingCart $cart, string $locale): array
    {
        $cartItems = $this->cartItems->findForCart($cart);
        $productIds = [];
        foreach ($cartItems as $item) {
            $productIds[] = $item->getVariant()->getProduct()->getId();
        }
        $variantIds = array_values(array_unique(array_map(static fn (CartItem $item): string => $item->getVariant()->getId(), $cartItems)));
        $marketPricesByVariant = [];
        if ($cart->getMarket() !== null) {
            foreach ($this->marketPrices->findForVariantsAndMarket($variantIds, $cart->getMarket()) as $marketPrice) {
                $marketPricesByVariant[$marketPrice->getVariant()->getId()] = $marketPrice;
            }
        }
        $translations = $this->productTranslations->findForProducts(array_values(array_unique($productIds)), [$locale, 'en']);
        $imagesByProduct = [];
        $images = $this->productImages->findForProducts(array_values(array_unique($productIds)));
        $imageIds = [];
        foreach ($images as $image) {
            $productId = (string) $image->getProduct()->getId();
            $imagesByProduct[$productId][] = $image;
            $imageIds[] = (string) $image->getId();
        }
        $imageTranslations = $this->productImageTranslations->findForImages(array_values(array_unique($imageIds)), [$locale, 'en']);
        $totalsByCurrency = [];
        $promotionDiscountsByCurrency = [];
        $couponEligibleByCurrency = [];
        $activePromotions = $this->promotionPricing->findActive(array_map(static fn (CartItem $item): ProductVariant => $item->getVariant(), $cartItems));

        $items = array_map(function (CartItem $item) use ($cart, $locale, $translations, $imagesByProduct, $imageTranslations, $marketPricesByVariant, $activePromotions, &$totalsByCurrency, &$promotionDiscountsByCurrency, &$couponEligibleByCurrency): array {
            $variant = $item->getVariant();
            $product = $variant->getProduct();
            $productId = $product->getId();
            $translation = $translations[$productId . ':' . $locale] ?? $translations[$productId . ':en'] ?? null;
            $marketPrice = $marketPricesByVariant[$variant->getId()] ?? null;
            $currency = $cart->getMarket()?->getCurrency() ?? $variant->getCurrency();
            $regularUnitPrice = $cart->getMarket() === null ? $variant->getPriceMinor() : ($marketPrice?->getAmountMinor() ?? 0);
            $priced = $this->promotionPricing->apply($activePromotions[$variant->getId()] ?? null, $regularUnitPrice, $currency);
            $unitPrice = $priced['amountMinor'];
            $lineTotal = $unitPrice * $item->getQuantity();
            $totalsByCurrency[$currency] = ($totalsByCurrency[$currency] ?? 0) + $lineTotal;
            $promotionDiscountsByCurrency[$currency] = ($promotionDiscountsByCurrency[$currency] ?? 0) + (($regularUnitPrice - $unitPrice) * $item->getQuantity());
            if ($priced['promotion'] === null) $couponEligibleByCurrency[$currency] = ($couponEligibleByCurrency[$currency] ?? 0) + $lineTotal;
            $available = $variant->getInventory()?->getAvailable() ?? 0;

            return [
                'id' => $item->getId(),
                'product' => [
                    'id' => $productId,
                    'slug' => $product->getSlug(),
                    'name' => $translation?->getName(),
                    'contentLocale' => $translation?->getLocale(),
                    'dataSource' => $product->getDataSourceName() === null ? null : [
                        'name' => $product->getDataSourceName(),
                        'url' => $product->getDataSourceUrl(),
                        'license' => $product->getDataLicense(),
                        'licenseUrl' => $product->getDataLicenseUrl(),
                    ],
                    'images' => array_map(static function ($image) use ($locale, $imageTranslations): array {
                        $imageId = (string) $image->getId();
                        $imageTranslation = $imageTranslations[$imageId . ':' . $locale]
                            ?? $imageTranslations[$imageId . ':en']
                            ?? null;
                        return [
                            'id' => $imageId,
                            'path' => $image->getPath(),
                            'position' => $image->getPosition(),
                            'cover' => $image->isCover(),
                            'altText' => $imageTranslation?->getAltText(),
                            'attribution' => $image->getSourceAttribution(),
                            'sourceUrl' => $image->getSourceUrl(),
                            'license' => $image->getLicense(),
                            'licenseUrl' => $image->getLicenseUrl(),
                        ];
                    }, $imagesByProduct[$productId] ?? []),
                ],
                'variant' => [
                    'id' => $variant->getId(),
                    'sku' => $variant->getSku(),
                    'options' => $variant->getOptions(),
                    'allowBackorder' => $variant->isBackorderAllowed(),
                ],
                'promotion' => $priced['promotion'],
                'quantity' => $item->getQuantity(),
                'regularUnitPrice' => ['amountMinor' => $regularUnitPrice, 'currency' => $currency],
                'unitPrice' => ['amountMinor' => $unitPrice, 'currency' => $currency],
                'lineTotal' => ['amountMinor' => $lineTotal, 'currency' => $currency],
                'availableQuantity' => $available,
                'backorder' => $available < $item->getQuantity() && $variant->isBackorderAllowed(),
                'available' => ($available >= $item->getQuantity() || $variant->isBackorderAllowed()) && $variant->isActive() && $product->isActive() && ($cart->getMarket() === null || $marketPrice !== null),
            ];
        }, $cartItems);

        ksort($totalsByCurrency);
        $totals = [];
        $coupon = $cart->getCoupon();
        if ($coupon !== null && (!$this->isCouponUsable($coupon) || !in_array($coupon->getDiscountType(), ['percent', 'fixed'], true))) {
            $coupon = null;
        }
        $couponDiscountByCurrency = [];
        if ($coupon !== null) {
            foreach ($couponEligibleByCurrency as $currency => $eligibleSubtotalMinor) {
                if ($coupon->getDiscountType() === 'percent') {
                    $couponDiscountByCurrency[$currency] = intdiv($eligibleSubtotalMinor * $coupon->getDiscountValue(), 100);
                } elseif ($coupon->getDiscountType() === 'fixed' && $coupon->getCurrency() === $currency) {
                    $couponDiscountByCurrency[$currency] = min($eligibleSubtotalMinor, $coupon->getDiscountValue());
                }
            }
        }
        foreach ($totalsByCurrency as $currency => $subtotalMinor) {
            $couponDiscountMinor = $couponDiscountByCurrency[$currency] ?? 0;
            $promotionDiscountMinor = $promotionDiscountsByCurrency[$currency] ?? 0;
            $totals[] = ['currency' => $currency, 'subtotalMinor' => $subtotalMinor, 'promotionDiscountMinor' => $promotionDiscountMinor, 'couponDiscountMinor' => $couponDiscountMinor, 'discountMinor' => $promotionDiscountMinor + $couponDiscountMinor, 'totalMinor' => $subtotalMinor - $couponDiscountMinor];
        }

        return [
            'id' => $cart->getId(),
            'marketId' => $cart->getMarket()?->getId(),
            'items' => $items,
            'totalsByCurrency' => $totals,
            'coupon' => $coupon === null ? null : ['code' => $coupon->getCode(), 'discountType' => $coupon->getDiscountType(), 'discountValue' => $coupon->getDiscountValue(), 'currency' => $coupon->getCurrency()],
            'expiresAt' => $cart->getExpiresAt()->format(DATE_ATOM),
        ];
    }

    private function applyMarket(ShoppingCart $cart, ?SalesMarket $market): void
    {
        $this->assertCheckoutIsNotActive($cart);
        $current = $cart->getMarket()?->getId();
        $requested = $market?->getId();
        if ($current !== $requested && $this->cartItems->findForCart($cart) !== []) {
            throw new CartOperationException('cart_market_mismatch', 'Empty the cart before changing its market.', 409);
        }
        $cart->setMarket($market);
    }

    private function assertCheckoutIsNotActive(ShoppingCart $cart): void
    {
        if ($cart->getActiveCheckoutOrderId() !== null) {
            throw new CartOperationException('checkout_payment_pending', 'The cart is locked while its payment is pending.', 409);
        }
    }

    private function mergeGuestCart(ShoppingCart $guestCart, ShoppingCart $userCart): void
    {
        $userItemsByVariant = [];
        foreach ($this->cartItems->findForCart($userCart) as $existingItem) {
            $userItemsByVariant[$existingItem->getVariant()->getId()] = $existingItem;
        }

        foreach ($this->cartItems->findForCart($guestCart) as $guestItem) {
            $variantId = $guestItem->getVariant()->getId();
            $userItem = $userItemsByVariant[$variantId] ?? null;
            if ($userItem === null) {
                $item = new CartItem($guestItem->getVariant(), $guestItem->getQuantity());
                $item->setCart($userCart);
                $this->entityManager->persist($item);
                $userItemsByVariant[$variantId] = $item;
            } else {
                $userItem->setQuantity($userItem->getQuantity() + $guestItem->getQuantity());
            }
        }
        $userCart->setExpiresAt($this->expirationFromNow());
    }

    private function findItem(ShoppingCart $cart, string $variantId): ?CartItem
    {
        return $this->cartItems->findForCartAndVariant($cart, $variantId);
    }

    private function isCouponUsable(\App\Entity\Coupon $coupon): bool
    {
        $now = new \DateTimeImmutable('now', new \DateTimeZone('UTC'));
        return $coupon->isActive()
            && ($coupon->getStartsAt() === null || $coupon->getStartsAt() <= $now)
            && ($coupon->getEndsAt() === null || $coupon->getEndsAt() > $now)
            && ($coupon->getUsageLimit() === null || $coupon->getUsageCount() < $coupon->getUsageLimit());
    }

    private function expirationFromNow(): \DateTimeImmutable
    {
        return new \DateTimeImmutable(sprintf('+%d seconds', $this->cartTtl));
    }

    private function newOpaqueToken(): string
    {
        return rtrim(strtr(base64_encode(random_bytes(64)), '+/', '-_'), '=');
    }
}
