<?php

namespace App\Service;

use App\Entity\CartItem;
use App\Entity\CustomerOrder;
use App\Entity\Product;
use App\Entity\ShoppingCart;
use App\Entity\User;
use App\Exception\CartOperationException;
use App\Repository\CartItemRepository;
use App\Repository\CouponRepository;
use App\Repository\ProductImageRepository;
use App\Repository\ProductImageTranslationRepository;
use App\Repository\ProductTranslationRepository;
use App\Repository\ShoppingCartRepository;
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\Request;

final class CartService
{
    public function __construct(
        private readonly PaymentReservationService $reservations,
        private readonly EntityManagerInterface $entityManager,
        private readonly ShoppingCartRepository $carts,
        private readonly CartItemRepository $cartItems,
        private readonly CouponRepository $coupons,
        private readonly CouponUsageService $couponUses,
        private readonly ProductTranslationRepository $productTranslations,
        private readonly ProductImageRepository $productImages,
        private readonly ProductImageTranslationRepository $productImageTranslations,
        #[Autowire('%env(int:CART_TTL)%')] private readonly int $cartTtl,
    ) {}

    /** @return array{cart: ShoppingCart, cookieToken: ?string, clearGuestCookie: bool} */
    public function getOrCreate(?User $user, ?string $guestToken): array
    {
        $now = new \DateTimeImmutable();
        if ($user !== null) {
            return $this->entityManager->wrapInTransaction(function () use ($user, $guestToken, $now): array {
                $this->entityManager->lock($user, LockMode::PESSIMISTIC_WRITE);
                $cart = $this->carts->findActiveForUser($user, $now);
                $guest = $guestToken ? $this->carts->findByGuestTokenHash(hash('sha256', $guestToken)) : null;
                if ($guest !== null && $guest->getExpiresAt() > $now) {
                    if ($cart === null) {
                        $cart = $guest->setUser($user)->setGuestTokenHash(null);
                    } else {
                        $this->assertEditable($cart);
                        $this->mergeGuestCart($guest, $cart);
                        $this->entityManager->remove($guest);
                    }
                }
                if ($cart === null) {
                    $cart = new ShoppingCart($this->expirationFromNow(), $user);
                    $this->entityManager->persist($cart);
                }
                return ['cart' => $cart, 'cookieToken' => null, 'clearGuestCookie' => (bool) $guestToken];
            });
        }
        $guest = $guestToken ? $this->carts->findByGuestTokenHash(hash('sha256', $guestToken)) : null;
        if ($guest !== null && $guest->getExpiresAt() > $now) return ['cart' => $guest, 'cookieToken' => $guestToken, 'clearGuestCookie' => false];
        $token = $this->newOpaqueToken();
        $cart = new ShoppingCart($this->expirationFromNow(), null, hash('sha256', $token));
        $this->entityManager->persist($cart);
        $this->entityManager->flush();
        return ['cart' => $cart, 'cookieToken' => $token, 'clearGuestCookie' => false];
    }

    /**
     * A browser can send several cart_token cookies (an old one with another path or domain, or one set by
     * another site on localhost). PHP keeps only the first, which may be unknown here and would hide the
     * current cart on every request. Only a token that already belongs to an active cart is preferred.
     */
    public function guestTokenFrom(Request $request): ?string
    {
        $first = $request->cookies->get('cart_token');
        $first = is_string($first) && $first !== '' ? $first : null;
        $tokens = [];
        foreach (explode(';', (string) $request->headers->get('cookie')) as $pair) {
            [$name, $value] = array_pad(explode('=', trim($pair), 2), 2, '');
            if ($name === 'cart_token' && $value !== '') $tokens[] = urldecode($value);
        }
        $tokens = array_slice(array_values(array_unique($tokens)), 0, 5);
        if (count($tokens) < 2) return $first;
        $now = new \DateTimeImmutable();
        $best = null;
        $bestCart = null;
        foreach ($tokens as $token) {
            $cart = $this->carts->findByGuestTokenHash(hash('sha256', $token));
            if ($cart === null || $cart->getExpiresAt() <= $now) continue;
            if ($bestCart === null || $cart->getUpdatedAt() > $bestCart->getUpdatedAt()) [$best, $bestCart] = [$token, $cart];
        }
        return $best ?? $first;
    }

    public function findCurrent(?User $user, ?string $guestToken): ?ShoppingCart
    {
        $now = new \DateTimeImmutable();
        $cart = $user ? $this->carts->findActiveForUser($user, $now) : null;
        if ($cart !== null) return $cart;
        if (!$guestToken) return null;
        $cart = $this->carts->findByGuestTokenHash(hash('sha256', $guestToken));
        return $cart !== null && $cart->getExpiresAt() > $now ? $cart : null;
    }

    public function addItem(ShoppingCart $cart, string $productId, int $quantity): void
    {
        $this->entityManager->wrapInTransaction(function () use ($cart, $productId, $quantity): void {
            $this->entityManager->lock($cart, LockMode::PESSIMISTIC_WRITE);
            $this->assertEditable($cart);
            $product = $this->activeProduct($productId);
            $item = $this->findItem($cart, $productId);
            $next = $quantity + ($item?->getQuantity() ?? 0);
            $this->assertPurchasable($product, $next);
            if ($item === null) { $item = new CartItem($product, $quantity); $cart->addItem($item); $this->entityManager->persist($item); }
            else $item->setQuantity($next);
            $cart->setExpiresAt($this->expirationFromNow());
        });
    }

    public function updateItem(ShoppingCart $cart, string $productId, int $quantity): void
    {
        $this->entityManager->wrapInTransaction(function () use ($cart, $productId, $quantity): void {
            $this->entityManager->lock($cart, LockMode::PESSIMISTIC_WRITE); $this->assertEditable($cart);
            $item = $this->findItem($cart, $productId);
            if ($item === null) throw new CartOperationException('cart_item_not_found', 'This item is not in the cart.', 404);
            $this->assertPurchasable($item->getProduct(), $quantity);
            $item->setQuantity($quantity); $cart->setExpiresAt($this->expirationFromNow());
        });
    }

    public function removeItem(ShoppingCart $cart, string $productId): void
    {
        $this->entityManager->wrapInTransaction(function () use ($cart, $productId): void {
            $this->entityManager->lock($cart, LockMode::PESSIMISTIC_WRITE); $this->assertEditable($cart);
            $item = $this->findItem($cart, $productId);
            if ($item !== null) {
                if (count($this->cartItems->findForCart($cart)) <= 1) $cart->setCoupon(null);
                $this->entityManager->remove($item);
            }
            $cart->setExpiresAt($this->expirationFromNow());
        });
    }

    public function applyCoupon(ShoppingCart $cart, string $code): void
    {
        $this->entityManager->wrapInTransaction(function () use ($cart, $code): void {
            $this->entityManager->lock($cart, LockMode::PESSIMISTIC_WRITE); $this->assertEditable($cart);
            $items = $this->cartItems->findForCart($cart);
            if ($items === []) throw new CartOperationException('cart_empty', 'Add an item before applying a coupon.', 409);
            $coupon = $this->coupons->findByCode($code);
            if ($coupon !== null && $this->isCouponOffered($coupon) && self::isExhausted($coupon)) throw new CartOperationException('coupon_exhausted', 'This coupon has reached its maximum number of uses.', 422);
            if ($coupon === null || !$this->isCouponOffered($coupon)) throw new CartOperationException('coupon_unavailable', 'This coupon is invalid or unavailable.', 422);
            if (!in_array($coupon->getDiscountType(), ['percent', 'fixed'], true) || ($coupon->getDiscountType() === 'percent' && ($coupon->getDiscountValue() < 1 || $coupon->getDiscountValue() > 100)) || ($coupon->getDiscountType() === 'fixed' && ($coupon->getDiscountValue() < 1 || $coupon->getCurrency() !== 'XOF'))) throw new CartOperationException('coupon_configuration_invalid', 'This coupon is not configured for XOF cart use.', 422);
            $eligible = array_filter($items, static fn (CartItem $item): bool => $item->getProduct()->getPromotionPriceMinor() === null && $item->getProduct()->getPriceMinor() !== null);
            if ($eligible === []) throw new CartOperationException('coupon_no_eligible_items', 'This coupon cannot be combined with active product promotions.', 422);
            $cart->setCoupon($coupon)->setExpiresAt($this->expirationFromNow());
        });
    }

    public function removeCoupon(ShoppingCart $cart): void
    {
        $this->entityManager->wrapInTransaction(function () use ($cart): void { $this->entityManager->lock($cart, LockMode::PESSIMISTIC_WRITE); $this->assertEditable($cart); $cart->setCoupon(null)->setExpiresAt($this->expirationFromNow()); });
    }

    /**
     * Prices the articles of an order again, at today's prices and promotions. The coupon is the one of its cart, if it still holds it.
     *
     * @return array<string,mixed>|null null when an article no longer exists
     */
    public function repriceOrder(CustomerOrder $order, ?ShoppingCart $origin, string $locale): ?array
    {
        // Never saved: it only carries the articles to the price calculation.
        $cart = (new ShoppingCart($this->expirationFromNow()))->setCoupon($origin?->getCoupon());
        $rows = $held = [];
        foreach ($order->getItems() as $item) {
            $product = $item->getProductId() === null ? null : $this->entityManager->find(Product::class, $item->getProductId());
            if (!$product instanceof Product) return null;
            $rows[] = new CartItem($product, $item->getQuantity());
            $held[$product->getId()] = $item->getReservedQuantity();
        }

        return $this->serializeForApi($cart, $locale, $rows, $held, $order->getId());
    }

    /** @param list<CartItem>|null $rows @param array<string,int>|null $held @param string|null $orderId order that may already hold a use of the coupon @return array<string,mixed> */
    public function serializeForApi(ShoppingCart $cart, string $locale, ?array $rows = null, ?array $held = null, ?string $orderId = null): array
    {
        $rows ??= $this->cartItems->findForCart($cart);
        $products = array_map(static fn (CartItem $i): string => $i->getProduct()->getId(), $rows);
        $translations = $this->productTranslations->findForProducts($products, [$locale, 'en']);
        $imagesByProduct = []; $imageIds = [];
        foreach ($this->productImages->findForProducts($products) as $image) { $pid = (string) $image->getProduct()->getId(); $imagesByProduct[$pid][] = $image; $imageIds[] = (string) $image->getId(); }
        $imageTranslations = $this->productImageTranslations->findForImages($imageIds, [$locale, 'en']);
        // After a cancelled request, the stock is still held for this same customer.
        $held ??= $this->reservations->heldByAbandonedAttempt($cart);
        $subtotal = 0; $eligibleSubtotal = 0; $promoSavings = 0; $items = [];
        foreach ($rows as $item) {
            $product = $item->getProduct(); $pid = $product->getId(); $regular = $product->getPriceMinor(); $effective = $product->getPromotionPriceMinor() ?? $regular;
            $availableQty = $product->getStockQuantity() + ($held[$pid] ?? 0); $available = $product->isActive() && $effective !== null && $availableQty >= $item->getQuantity();
            $regularAmount = $regular ?? 0; $effectiveAmount = $effective ?? 0; $line = $effectiveAmount * $item->getQuantity();
            $subtotal += $regularAmount * $item->getQuantity(); if ($product->getPromotionPriceMinor() === null) $eligibleSubtotal += $line; else $promoSavings += max(0, $regularAmount - $effectiveAmount) * $item->getQuantity();
            $translation = $translations[$pid.':'.$locale] ?? $translations[$pid.':en'] ?? null;
            $imageList = array_map(static function ($image) use ($locale, $imageTranslations): array { $id = (string) $image->getId(); $t = $imageTranslations[$id.':'.$locale] ?? $imageTranslations[$id.':en'] ?? null; return ['id'=>$id,'path'=>$image->getPath(),'position'=>$image->getPosition(),'cover'=>$image->isCover(),'altText'=>$t?->getAltText(),'attribution'=>$image->getSourceAttribution(),'sourceUrl'=>$image->getSourceUrl(),'license'=>$image->getLicense(),'licenseUrl'=>$image->getLicenseUrl()]; }, $imagesByProduct[$pid] ?? []);
            $items[] = ['id'=>$item->getId(),'product'=>['id'=>$pid,'slug'=>$product->getSlug(),'name'=>$translation?->getName(),'contentLocale'=>$translation?->getLocale(),'dataSource'=>$product->getDataSourceName()===null?null:['name'=>$product->getDataSourceName(),'url'=>$product->getDataSourceUrl(),'license'=>$product->getDataLicense(),'licenseUrl'=>$product->getDataLicenseUrl()],'images'=>$imageList], 'quantity'=>$item->getQuantity(),'available'=>$available,'regularUnitPrice'=>['amountMinor'=>$regularAmount,'currency'=>'XOF'],'unitPrice'=>['amountMinor'=>$effectiveAmount,'currency'=>'XOF'],'lineTotal'=>['amountMinor'=>$line,'currency'=>'XOF'],'fixedNgnMinor'=>$product->getPriceNgnMinor(),'stockQuantity'=>$availableQty];
        }
        $coupon = $cart->getCoupon(); $couponDiscount = 0; $exhausted = null;
        if ($coupon !== null && $this->isCouponOffered($coupon) && $eligibleSubtotal > 0 && self::isExhausted($coupon) && !$this->couponUses->isHeldBy($orderId ?? $cart->getActiveCheckoutOrderId(), $coupon)) { $exhausted = $coupon->getCode(); $coupon = null; }
        if ($coupon !== null && $this->isCouponOffered($coupon) && $eligibleSubtotal > 0) $couponDiscount = $coupon->getDiscountType()==='percent' ? intdiv($eligibleSubtotal*$coupon->getDiscountValue(),100) : min($eligibleSubtotal,$coupon->getDiscountValue()); else $coupon = null;
        $totals = [['currency'=>'XOF','subtotalMinor'=>$subtotal,'promotionDiscountMinor'=>$promoSavings,'couponDiscountMinor'=>$couponDiscount,'discountMinor'=>$promoSavings+$couponDiscount,'totalMinor'=>$subtotal-$promoSavings-$couponDiscount]];
        return ['id'=>$cart->getId(),'items'=>$items,'totalsByCurrency'=>$totals,'coupon'=>$coupon===null?null:['code'=>$coupon->getCode(),'discountType'=>$coupon->getDiscountType(),'discountValue'=>$coupon->getDiscountValue(),'currency'=>$coupon->getCurrency()],'exhaustedCoupon'=>$exhausted,'expiresAt'=>$cart->getExpiresAt()->format(DATE_ATOM)];
    }

    private function activeProduct(string $id): Product { $p=$this->entityManager->find(Product::class,$id); if (!$p instanceof Product || !$p->isActive()) throw new CartOperationException('product_unavailable','This product is not available.',409); return $p; }
    private function assertPurchasable(Product $p,int $quantity): void
    {
        if (!$p->isActive()) throw new CartOperationException('product_unavailable','This product is no longer available.',409);
        if ($p->getPriceMinor()===null) throw new CartOperationException('product_unpriced','The price of this product has not been confirmed yet.',409);
        if ($p->getStockQuantity() < $quantity) throw new CartOperationException('insufficient_stock','The requested quantity exceeds the available stock.',409);
        if ($p->getPromotionPriceMinor()!==null && $p->getPromotionPriceMinor()>=$p->getPriceMinor()) throw new CartOperationException('product_price_invalid','This product price is not available.',409);
    }
    private function findItem(ShoppingCart $cart,string $id): ?CartItem { return $this->cartItems->findForCartAndProduct($cart,$id); }
    private function mergeGuestCart(ShoppingCart $guest,ShoppingCart $user): void { $existing=[]; foreach($this->cartItems->findForCart($user) as $item)$existing[$item->getProduct()->getId()]=$item; foreach($this->cartItems->findForCart($guest) as $item){$id=$item->getProduct()->getId();if(isset($existing[$id]))$existing[$id]->setQuantity($existing[$id]->getQuantity()+$item->getQuantity());else{$copy=new CartItem($item->getProduct(),$item->getQuantity());$user->addItem($copy);$this->entityManager->persist($copy);$existing[$id]=$copy;}} $user->setExpiresAt($this->expirationFromNow()); }
    private function assertEditable(ShoppingCart $cart): void { if($cart->getActiveCheckoutOrderId()!==null)throw new CartOperationException('checkout_payment_pending','The cart is locked while its payment is pending.',409); }
    private static function isExhausted(\App\Entity\Coupon $coupon): bool { return $coupon->getUsageLimit()!==null&&$coupon->getUsageCount()>=$coupon->getUsageLimit(); }
    private function isCouponOffered(\App\Entity\Coupon $coupon): bool { $now=new \DateTimeImmutable('now',new \DateTimeZone('UTC')); return $coupon->isActive()&&($coupon->getStartsAt()===null||$coupon->getStartsAt()<=$now)&&($coupon->getEndsAt()===null||$coupon->getEndsAt()>$now); }
    private function expirationFromNow(): \DateTimeImmutable { return new \DateTimeImmutable(sprintf('+%d seconds',$this->cartTtl)); }
    private function newOpaqueToken(): string { return rtrim(strtr(base64_encode(random_bytes(64)),'+/','-_'),'='); }
}
