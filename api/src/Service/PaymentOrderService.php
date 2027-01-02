<?php

namespace App\Service;

use App\Dto\CreatePaymentIntentInput;
use App\Dto\FeexPayInput;
use App\Dto\RetryOrderPaymentInput;
use App\Entity\Address;
use App\Entity\CartItem;
use App\Entity\CustomerOrder;
use App\Entity\OrderAddress;
use App\Entity\OrderItem;
use App\Entity\OrderStatusHistory;
use App\Entity\Payment;
use App\Entity\Product;
use App\Entity\ShoppingCart;
use App\Entity\User;
use App\Exception\PaymentCheckoutException;
use App\Payment\Dto\PaymentInitiationRequest;
use App\Payment\PaymentGatewayInterface;
use App\Payment\PaymentProviderRegistry;
use App\Payment\FedaPayProviderDefinition;
use App\Payment\FeexPayCatalog;
use App\Payment\FeexPayProviderDefinition;
use App\Repository\AddressRepository;
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;

final class PaymentOrderService
{
    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly CartService $carts,
        private readonly CommerceSettingsService $commerce,
        private readonly PaymentProviderRegistry $providers,
        private readonly AddressRepository $addresses,
        private readonly PaymentReservationService $reservations,
        private readonly FeexPayPaymentService $feexPay,
        #[\Symfony\Component\DependencyInjection\Attribute\Autowire('%env(APP_FRONTEND_URL)%')]
        private readonly string $frontendUrl,
        #[\Symfony\Component\DependencyInjection\Attribute\Autowire('%env(APP_SECRET)%')]
        private readonly string $statusTokenSecret,
        private readonly NairaRateService $nairaRate,
        private readonly NigeriaBankDirectory $nigeriaBanks,
        private readonly CustomerOrderHistory $history,
        private readonly CouponUsageService $couponUses,
    ) {
    }

    /** @return array<string, mixed> */
    public function start(
        ShoppingCart $cart,
        CreatePaymentIntentInput $input,
        ?User $user,
        string $locale,
        string $idempotencyKey,
    ): array {
        if ($input->provider === FeexPayProviderDefinition::CODE) {
            $latePayment = $this->feexPay->hasLatePayment($cart->getId());
            // Reading the attempts resets the entity manager.
            if ($user !== null) $user = $this->entityManager->find(User::class, $user->getId());
            if ($latePayment) throw new PaymentCheckoutException('previous_payment_confirmed', 'The previous payment of this cart was confirmed.', 409);
        }
        $this->reservations->expireDue();
        $code = self::code($input->feexPay);
        // Read before the transaction: no row stays locked while FeexPay answers.
        $bank = $this->bank($input->feexPay);

        $result = $this->entityManager->wrapInTransaction(function (EntityManagerInterface $entityManager) use ($cart, $input, $user, $locale, $idempotencyKey, $bank, $code): array {
            $lockedCart = $entityManager->find(ShoppingCart::class, $cart->getId(), LockMode::PESSIMISTIC_WRITE);
            if (!$lockedCart instanceof ShoppingCart || $lockedCart->getExpiresAt() <= new \DateTimeImmutable()) {
                throw new PaymentCheckoutException('cart_not_found', 'The cart has expired or is unavailable.', 404);
            }

            $existing = $entityManager->getRepository(Payment::class)->findOneBy(['idempotencyKey' => $idempotencyKey]);
            if ($existing instanceof Payment) {
                if ($existing->getProvider() !== $input->provider) throw new PaymentCheckoutException('idempotency_key_conflict', 'This idempotency key was used with another payment provider.', 409);
                if ($existing->getStatus() !== 'pending' || $existing->getExpiresAt() === null || $existing->getExpiresAt() <= new \DateTimeImmutable()) {
                    throw new PaymentCheckoutException('payment_attempt_expired', 'This payment attempt is no longer active. Start a new attempt.', 409);
                }
                if ($lockedCart->getActiveCheckoutOrderId() !== $existing->getOrder()->getId()) {
                    throw new PaymentCheckoutException('idempotency_key_conflict', 'This idempotency key belongs to another checkout.', 409);
                }
                return $this->widgetPayload($existing, $input->provider);
            }

            if (!$this->commerce->isOfferedAtCheckout($input->provider)) {
                throw new PaymentCheckoutException('payment_provider_unavailable', 'This payment provider is not offered at checkout.', 409);
            }

            $activeOrderId = $lockedCart->getActiveCheckoutOrderId();
            if ($activeOrderId !== null && !$this->reservations->replaceAbandoned($activeOrderId)) {
                throw new PaymentCheckoutException('checkout_payment_pending', 'A payment is already pending for this cart.', 409);
            }

            $items = $lockedCart->getItems()->toArray();
            if ($items === []) throw new PaymentCheckoutException('cart_empty', 'Add an item before checkout.', 409);
            $blockers = $this->commerce->checkoutBlockers();
            if ($blockers !== []) throw new PaymentCheckoutException($blockers[0], 'Checkout is not currently available.', 409);

            $currency = 'XOF';

            $gateway = $this->providers->gateway($input->provider);
            $providerSettings = $this->commerce->adminSettings()['providers'][$input->provider] ?? null;
            $credentials = $this->commerce->credentialsForProvider($input->provider);
            if (!$gateway instanceof PaymentGatewayInterface || !is_array($providerSettings) || ($providerSettings['enabled'] ?? false) !== true
                || !in_array($currency, $gateway->supportedCurrencies(), true)) {
                throw new PaymentCheckoutException('payment_provider_unavailable', 'The selected payment provider is not configured for XOF checkout.', 409);
            }

            $email = $user?->getEmail() ?? trim((string) $input->email);
            if (!filter_var($email, FILTER_VALIDATE_EMAIL) || mb_strlen($email) > 190) {
                throw new PaymentCheckoutException('checkout_email_invalid', 'Enter a valid email address.', 422);
            }
            $address = $this->resolveAddress($input, $user);
            $isFeexPay = $input->provider === FeexPayProviderDefinition::CODE;
            $channel = $isFeexPay ? $input->feexPay?->channel : null;
            $payerPhone = $isFeexPay ? $this->payer($channel, $input->feexPay, $address['phone'], $bank, $code) : null;

            $productsById = [];
            foreach ($items as $cartItem) {
                if ($cartItem instanceof CartItem) $productsById[$cartItem->getProduct()->getId()] = $cartItem->getProduct();
            }
            ksort($productsById);
            foreach ($productsById as $productId => $product) {
                $entityManager->refresh($product, LockMode::PESSIMISTIC_WRITE);
                if (!$product->isActive() || $product->getPriceMinor() === null) {
                    throw new PaymentCheckoutException('cart_item_unavailable', 'A cart item is no longer available.', 409);
                }
            }

            // Always after the products, like everywhere else.
            $this->couponUses->lock($lockedCart);
            $snapshot = $this->carts->serializeForApi($lockedCart, $locale);
            if (count($snapshot['totalsByCurrency']) !== 1 || $snapshot['totalsByCurrency'][0]['currency'] !== $currency) {
                throw new PaymentCheckoutException('cart_currency_invalid', 'The cart must use XOF for checkout.', 409);
            }
            $snapshotItems = [];
            foreach ($snapshot['items'] as $item) {
                if (!$item['available']) throw new PaymentCheckoutException('cart_item_unavailable', 'A cart item is no longer available.', 409);
                $snapshotItems[$item['product']['id']] = $item;
            }

            $regularSubtotal = 0;
            $orderItems = [];
            foreach ($items as $cartItem) {
                if (!$cartItem instanceof CartItem) continue;
                $productId = $cartItem->getProduct()->getId();
                $product = $productsById[$productId] ?? null;
                if (!$product instanceof Product || !$product->isActive() || $product->getPriceMinor() === null) {
                    throw new PaymentCheckoutException('cart_item_unavailable', 'A cart item is no longer available.', 409);
                }
                $available = $product->getStockQuantity();
                if ($available < $cartItem->getQuantity()) {
                    throw new PaymentCheckoutException('insufficient_stock', 'A cart item no longer has enough stock.', 409);
                }
                $row = $snapshotItems[$productId] ?? null;
                if (!is_array($row) || $row['unitPrice']['currency'] !== $currency) throw new PaymentCheckoutException('cart_item_unavailable', 'A cart item could not be priced in the checkout currency.', 409);
                $reservedQuantity = $cartItem->getQuantity();
                $product->setStockQuantity($available - $reservedQuantity);

                $regularSubtotal += $row['regularUnitPrice']['amountMinor'] * $cartItem->getQuantity();
                $orderItem = new OrderItem(
                    $row['product']['name'] ?? $row['product']['slug'],
                    null,
                    $row['unitPrice']['amountMinor'],
                    $cartItem->getQuantity(),
                    $currency,
                    $product->getId(),
                    null,
                    [],
                );
                $orderItem->setReservedQuantity($reservedQuantity);
                $orderItems[] = $orderItem;
            }

            $cartTotal = $snapshot['totalsByCurrency'][0]['totalMinor'];
            $discount = max(0, $regularSubtotal - $cartTotal);
            $shippingMinor = 0;
            $total = $cartTotal;
            if ($total < 1) throw new PaymentCheckoutException('payment_amount_invalid', 'The payment total must be positive.', 409);
            $this->assertExpectedTotal($snapshot, $input->expectedTotalMinor);
            $price = $this->price($snapshot, $channel);

            $orderNumber = 'EB-'.(new \DateTimeImmutable())->format('ymd').'-'.strtoupper(bin2hex(random_bytes(4)));
            $order = new CustomerOrder($orderNumber, $email, $currency, $regularSubtotal, $total, $user, $locale);
            $order->setDiscountMinor($discount)->setShippingMinor($shippingMinor);
            $historyNote = $locale === 'fr'
                ? 'En attente de la vérification du paiement. Le client sera contacté pour convenir de la livraison et de son montant ; aucun frais de livraison n’a été encaissé.'
                : 'Awaiting verified payment. The customer will be contacted to agree on delivery and its cost; no delivery fee was charged.';
            $order->addStatusHistory(new OrderStatusHistory('pending', $historyNote));
            foreach ($orderItems as $orderItem) $order->addItem($orderItem);
            $order->addAddress(new OrderAddress('shipping', $address['recipientName'], $address['phone'], $address['countryCode'], $address['city'], $address['addressLine1'], $address['region'], $address['addressLine2'], $address['postalCode']));

            $payment = $this->newAttempt($order, $input->provider, $channel, $payerPhone, $price, $bank, $idempotencyKey, $lockedCart->getId());
            $lockedCart->setActiveCheckoutOrderId($order->getId());
            $entityManager->persist($order);
            $entityManager->persist($payment);
            $entityManager->flush();
            $this->countCouponUse($order, $lockedCart, $snapshot);

            return $this->widgetPayload($payment, $input->provider);
        });

        if ($input->provider === FeexPayProviderDefinition::CODE) {
            $result = $this->send($result, $code);
        }

        return $result;
    }

    /**
     * An unpaid order of the customer, at today's price, for the payment page.
     *
     * @return array<string, mixed>
     */
    public function retryQuote(User $user, string $orderId, string $locale): array
    {
        $order = $this->payableAgain($user, $orderId);
        $cart = $this->carts->repriceOrder($order, $this->originalCart($order), $locale);

        return [
            'order' => ['id' => $order->getId(), 'orderNumber' => $order->getOrderNumber(), 'totalMinor' => $order->getTotalMinor(), 'currency' => $order->getCurrency(), 'retryUntil' => CustomerOrderHistory::retryUntil($order)->format(DATE_ATOM)],
            'cart' => $cart,
            'checkout' => $this->commerce->checkoutQuote($cart, $locale),
        ];
    }

    /**
     * Pays the same order again. It keeps its number; the price, the stock and the naira rate are those of today.
     *
     * @return array<string, mixed>
     */
    public function retry(User $user, string $orderId, RetryOrderPaymentInput $input, string $locale, string $idempotencyKey): array
    {
        $userId = $user->getId();
        // The answer to the same request may have been lost: it must find its own attempt again, not a refusal.
        $known = $this->entityManager->getRepository(Payment::class)->findOneBy(['idempotencyKey' => $idempotencyKey]);
        if ($known instanceof Payment) {
            if ($known->getOrder()->getId() !== strtolower($orderId) || $known->getOrder()->getCustomer()?->getId() !== $userId) throw new PaymentCheckoutException('idempotency_key_conflict', 'This idempotency key belongs to another checkout.', 409);
            if ($known->getStatus() !== 'pending' || $known->getExpiresAt() <= new \DateTimeImmutable()) throw new PaymentCheckoutException('payment_attempt_expired', 'This payment attempt is no longer active. Start a new attempt.', 409);

            return $this->send($this->widgetPayload($known, FeexPayProviderDefinition::CODE), null);
        }
        $this->reservations->expireDue();
        $cartId = $this->originalCart($this->payableAgain($user, $orderId))?->getId();
        $code = self::code($input->feexPay);
        $bank = $this->bank($input->feexPay);

        $result = $this->entityManager->wrapInTransaction(function (EntityManagerInterface $em) use ($userId, $orderId, $input, $locale, $idempotencyKey, $cartId, $code, $bank): array {
            // Same order of locks as a payment from the cart.
            $cart = $cartId === null ? null : $em->find(ShoppingCart::class, $cartId, LockMode::PESSIMISTIC_WRITE);
            $order = $em->find(CustomerOrder::class, strtolower($orderId), LockMode::PESSIMISTIC_WRITE);
            if (!$order instanceof CustomerOrder || $order->getCustomer()?->getId() !== $userId) throw new PaymentCheckoutException('order_not_found', 'Order not found.', 404);
            $em->refresh($order);
            if ($order->getStatus() === 'pending' && !$this->reservations->replaceAbandoned($order->getId())) {
                throw new PaymentCheckoutException('checkout_payment_pending', 'A payment is already pending for this order.', 409);
            }
            if (!in_array($order->getStatus(), CustomerOrderHistory::UNPAID, true) || CustomerOrderHistory::retryUntil($order) <= new \DateTimeImmutable()) throw $this->notPayable();
            if (!$this->commerce->isOfferedAtCheckout(FeexPayProviderDefinition::CODE)) throw new PaymentCheckoutException('payment_provider_unavailable', 'This payment provider is not offered at checkout.', 409);
            $blockers = $this->commerce->checkoutBlockers();
            if ($blockers !== []) throw new PaymentCheckoutException($blockers[0], 'Checkout is not currently available.', 409);
            $payerPhone = $this->payer($input->feexPay->channel, $input->feexPay, (string) $order->getShippingAddress()?->getPhone(), $bank, $code);

            $productIds = array_map(static fn (OrderItem $item): string => (string) $item->getProductId(), $order->getItems()->toArray());
            sort($productIds);
            $products = [];
            foreach (array_unique($productIds) as $productId) {
                $product = $productId === '' ? null : $em->find(Product::class, $productId);
                if (!$product instanceof Product) throw new PaymentCheckoutException('cart_item_unavailable', 'An item of this order is no longer available.', 409);
                $em->refresh($product, LockMode::PESSIMISTIC_WRITE);
                if (!$product->isActive() || $product->getPriceMinor() === null) throw new PaymentCheckoutException('cart_item_unavailable', 'An item of this order is no longer available.', 409);
                $products[$productId] = $product;
            }
            $this->couponUses->lock($cart);
            $snapshot = $this->carts->repriceOrder($order, $cart, $locale) ?? throw $this->notPayable();
            $prices = $snapshot['items'];
            foreach ($order->getItems()->getValues() as $index => $item) {
                $product = $products[(string) $item->getProductId()];
                if ($product->getStockQuantity() < $item->getQuantity()) throw new PaymentCheckoutException('insufficient_stock', 'An item of this order no longer has enough stock.', 409);
                $product->setStockQuantity($product->getStockQuantity() - $item->getQuantity());
                $item->setReservedQuantity($item->getQuantity())->setUnitPriceMinor($prices[$index]['unitPrice']['amountMinor']);
            }
            $totals = $snapshot['totalsByCurrency'][0];
            $total = $totals['totalMinor'];
            if ($total < 1) throw new PaymentCheckoutException('payment_amount_invalid', 'The payment total must be positive.', 409);
            $this->assertExpectedTotal($snapshot, $input->expectedTotalMinor);
            $price = $this->price($snapshot, $input->feexPay->channel);

            $note = 'The customer tried to pay this order again.'.($total === $order->getTotalMinor() ? '' : sprintf(' Total confirmed by the customer: %d F CFA instead of %d F CFA.', $total, $order->getTotalMinor()));
            $order->setSubtotalMinor($totals['subtotalMinor'])->setDiscountMinor($totals['discountMinor'])->setTotalMinor($total)->setStatus('pending')->addStatusHistory(new OrderStatusHistory('pending', $note));
            $payment = $this->newAttempt($order, FeexPayProviderDefinition::CODE, $input->feexPay->channel, $payerPhone, $price, $bank, $idempotencyKey, $cartId);
            // The cart still holds these articles: it is locked, so they cannot be paid a second time from there.
            if ($cart instanceof ShoppingCart && $cart->getActiveCheckoutOrderId() === null && PaymentReservationService::holdsSameItems($cart, $order)) $cart->setActiveCheckoutOrderId($order->getId());
            $em->persist($payment);
            $em->flush();
            $this->countCouponUse($order, $cart, $snapshot);

            return $this->widgetPayload($payment, FeexPayProviderDefinition::CODE);
        });

        return $this->send($result, $code);
    }

    /** The customer pays the total on screen, or confirms the new one first. @param array<string, mixed> $snapshot */
    private function assertExpectedTotal(array $snapshot, ?int $expected): void
    {
        $total = $snapshot['totalsByCurrency'][0]['totalMinor'];
        if ($expected === $total) return;
        if ($snapshot['exhaustedCoupon'] !== null) throw new PaymentCheckoutException('coupon_exhausted', 'This coupon has reached its maximum number of uses. Confirm the new total.', 409);
        if ($expected !== null) throw new PaymentCheckoutException('order_total_changed', 'The total of this order has changed. Confirm the new total.', 409);
    }

    /** @param array<string, mixed> $snapshot */
    private function countCouponUse(CustomerOrder $order, ?ShoppingCart $cart, array $snapshot): void
    {
        $discount = $snapshot['totalsByCurrency'][0]['couponDiscountMinor'];
        $this->couponUses->take($order, $discount > 0 ? $cart?->getCoupon() : null, $discount);
    }

    /** Asks FeexPay about the previous attempts first: an order that was paid meanwhile is never charged again. */
    private function payableAgain(User $user, string $orderId): CustomerOrder
    {
        $order = $this->history->find($user, $orderId) ?? throw new PaymentCheckoutException('order_not_found', 'Order not found.', 404);
        $payments = $this->entityManager->getRepository(Payment::class)->findBy(['order' => $order]);
        if (!CustomerOrderHistory::isFeexPayOnly($payments)) throw $this->notPayable();
        $read = $this->feexPay->recheckOrder($order->getId());
        $order = $this->entityManager->find(CustomerOrder::class, strtolower($orderId));
        $payments = $this->entityManager->getRepository(Payment::class)->findBy(['order' => $order]);
        foreach ($payments as $payment) if ($payment->getStatus() === 'paid') throw new PaymentCheckoutException('previous_payment_confirmed', 'The previous payment of this order was confirmed.', 409);
        if (!$read) throw new PaymentCheckoutException('previous_payment_unreadable', 'The previous payment could not be checked. Try again in a moment.', 409);
        if ($order->getStatus() === 'pending') {
            foreach ($payments as $payment) if ($payment->getStatus() === 'pending' && $payment->getFailureCode() !== PaymentReservationService::ABANDONED) throw new PaymentCheckoutException('checkout_payment_pending', 'A payment is already pending for this order.', 409);
        } elseif (!in_array($order->getStatus(), CustomerOrderHistory::UNPAID, true)) throw $this->notPayable();
        if (CustomerOrderHistory::retryUntil($order) <= new \DateTimeImmutable()) throw $this->notPayable();

        return $order;
    }

    private function notPayable(): PaymentCheckoutException
    {
        return new PaymentCheckoutException('order_not_payable', 'This order can no longer be paid.', 409);
    }

    private function originalCart(CustomerOrder $order): ?ShoppingCart
    {
        $payment = $this->entityManager->getRepository(Payment::class)->findOneBy(['order' => $order], ['createdAt' => 'ASC']);

        return $payment?->getCheckoutCartId() === null ? null : $this->entityManager->find(ShoppingCart::class, $payment->getCheckoutCartId());
    }

    private static function code(?FeexPayInput $input): ?string
    {
        $code = preg_replace('/\s/', '', (string) $input?->code);

        return preg_match('/^\d{4,8}$/D', $code) === 1 ? $code : null;
    }

    /** @return array{code: string, name: string}|null */
    private function bank(?FeexPayInput $input): ?array
    {
        return $input?->channel === FeexPayProviderDefinition::PAY_WITH_BANK ? $this->nigeriaBanks->find((string) $input->bankCode) : null;
    }

    /** Checks the method and returns the number to charge, or null when the method needs none. */
    private function payer(?string $channel, ?FeexPayInput $input, string $contactPhone, ?array $bank, ?string $code): ?string
    {
        if (!in_array($channel, $this->commerce->feexPayChannels(), true)) {
            throw new PaymentCheckoutException('payment_method_unavailable', 'This payment method is not available.', 409);
        }
        if ($channel === FeexPayProviderDefinition::CARD) {
            return FeexPayProviderDefinition::normalizeCardPhone($contactPhone)
                ?? throw new PaymentCheckoutException('card_phone_invalid', 'Enter the contact phone with its country code, for example +229.', 422);
        }
        $network = FeexPayCatalog::network($channel);
        if ($channel === FeexPayProviderDefinition::PAY_WITH_BANK && $bank === null) {
            throw new PaymentCheckoutException('bank_invalid', 'Choose a bank from the list.', 422);
        }
        if ($network['currency'] === NairaRateService::CURRENCY) return null;
        $phone = FeexPayCatalog::normalizePhone($network['country'], (string) $input?->phone);
        if ($phone === null) {
            throw new PaymentCheckoutException('mobile_money_phone_invalid', sprintf('Enter a valid number of %s, for example %s.', FeexPayCatalog::country($network['country'])['name']['en'], FeexPayCatalog::country($network['country'])['example']), 422);
        }
        if ($network['flow'] === FeexPayCatalog::CODE && $code === null) {
            throw new PaymentCheckoutException('payment_code_invalid', 'Enter the code received after dialling the number shown.', 422);
        }

        return $phone;
    }

    /** @param array<string, mixed> $snapshot @return array{charge: int, rate: array{rate: int, date: \DateTimeImmutable}|null} the rate is null when it was not used */
    private function price(array $snapshot, ?string $channel): array
    {
        $total = $snapshot['totalsByCurrency'][0]['totalMinor'];
        $network = FeexPayCatalog::network($channel);
        $isNigeria = $network !== null && $network['currency'] === NairaRateService::CURRENCY;
        $rate = $isNigeria ? $this->nairaRate->current() : null;
        if ($isNigeria && $rate === null) throw new PaymentCheckoutException('payment_method_unavailable', 'This payment method is not available.', 409);
        $naira = $rate === null ? null : NairaRateService::cartTotal($snapshot, $rate['rate']);
        $charge = $naira['amount'] ?? $total;
        if ($network !== null && !FeexPayCatalog::acceptsAmount((string) $channel, $charge)) {
            throw new PaymentCheckoutException('payment_amount_out_of_range', 'This amount is outside the limits of the payment method.', 409);
        }
        if ($channel === FeexPayProviderDefinition::CARD && ($total < FeexPayProviderDefinition::MIN_AMOUNT || $total > FeexPayProviderDefinition::MAX_AMOUNT)) {
            throw new PaymentCheckoutException('payment_amount_out_of_range', 'Online payments must be between 100 and 2,000,000 XOF.', 409);
        }

        return ['charge' => $charge, 'rate' => ($naira['converted'] ?? false) ? $rate : null];
    }

    /** @param array{charge: int, rate: array{rate: int, date: \DateTimeImmutable}|null} $price @param array{code: string, name: string}|null $bank */
    private function newAttempt(CustomerOrder $order, string $provider, ?string $channel, ?string $payerPhone, array $price, ?array $bank, string $idempotencyKey, ?string $cartId): Payment
    {
        $network = FeexPayCatalog::network($channel);
        $isFeexPay = $provider === FeexPayProviderDefinition::CODE;
        $payment = new Payment($order, $provider, $price['charge'], $network['currency'] ?? $order->getCurrency());
        $payment->setOrderTotalMinor($order->getTotalMinor())->setExchangeRate($price['rate']['rate'] ?? null, $price['rate']['date'] ?? null)->setBankDetails($bank === null ? null : ['bankCode' => $bank['code'], 'bankName' => $bank['name']]);
        $payment->setIdempotencyKey($idempotencyKey)->setExpiresAt(new \DateTimeImmutable($isFeexPay && !in_array($network['flow'] ?? null, [FeexPayCatalog::REDIRECT, FeexPayCatalog::BANK_PAGE], true) ? '+15 minutes' : '+30 minutes'));
        if ($isFeexPay) $payment->setPayer($payerPhone, (string) $channel);

        return $payment->setCheckoutCartId($cartId);
    }

    /**
     * Called after the commit on purpose: the order must exist before the customer can be charged.
     *
     * @param array<string, mixed> $result
     *
     * @return array<string, mixed>
     */
    private function send(array $result, #[\SensitiveParameter] ?string $code): array
    {
        $payment = $this->feexPay->refresh($result['paymentId'], $code);
        $result['paymentStatus'] = $payment?->getStatus() ?? 'pending';
        $result['expiresAt'] = $payment?->getExpiresAt()?->format(DATE_ATOM);
        if ($payment?->getStatus() === 'pending' && $payment->getRedirectUrl() !== null) {
            $result['mode'] = 'redirect';
            $result['redirectUrl'] = $payment->getRedirectUrl();
        }

        return $result;
    }

    /** @return array<string, mixed> */
    private function widgetPayload(Payment $payment, string $provider): array
    {
        if ($payment->getProvider() !== $provider) throw new PaymentCheckoutException('payment_provider_unavailable', 'The payment provider does not match the saved payment.', 409);
        $gateway = $this->providers->gateway($provider);
        if (!$gateway instanceof PaymentGatewayInterface) throw new PaymentCheckoutException('payment_provider_unavailable', 'The selected provider cannot initiate a payment.', 409);
        $order = $payment->getOrder();
        $callback = rtrim($this->frontendUrl, '/').'/'.($order->getLocale()).'/checkout?payment=verification_pending&orderId='.rawurlencode($order->getId()).'&paymentId='.rawurlencode($payment->getId());
        $statusToken = rtrim(strtr(base64_encode(hash_hmac('sha256', $order->getId().':'.$payment->getId(), $this->statusTokenSecret, true)), '+/', '-_'), '=');
        if ($provider === FeexPayProviderDefinition::CODE) {
            return [
                'orderId' => $order->getId(),
                'orderNumber' => $order->getOrderNumber(),
                'paymentId' => $payment->getId(),
                'statusToken' => $statusToken,
                'provider' => $provider,
                'mode' => 'mobile_money',
                'redirectUrl' => null,
                'clientPayload' => [],
                'expiresAt' => $payment->getExpiresAt()?->format(DATE_ATOM),
            ];
        }
        $credentials = $this->commerce->credentialsForProvider($provider);
        $result = $provider === 'fedapay' && $gateway instanceof FedaPayProviderDefinition && $payment->getProviderReference() !== null
            ? $gateway->resume($payment->getProviderReference(), $credentials)
            : $gateway->initiate(new PaymentInitiationRequest(
                $order->getId(), $order->getOrderNumber(), $payment->getAmountMinor(), $payment->getCurrency(),
                $order->getEmail(), $callback, $payment->getIdempotencyKey() ?? '',
            ), $credentials);
        if ($result->providerReference !== null) {
            $payment->setProviderReference($result->providerReference);
            $this->entityManager->flush();
        }

        return [
            'orderId' => $order->getId(),
            'orderNumber' => $order->getOrderNumber(),
            'paymentId' => $payment->getId(),
            'statusToken' => $statusToken,
            'provider' => $provider,
            'mode' => $result->mode,
            'redirectUrl' => $result->redirectUrl,
            'clientPayload' => $result->clientPayload,
            'expiresAt' => $payment->getExpiresAt()?->format(DATE_ATOM),
        ];
    }

    /** @return array{recipientName:string, phone:string, countryCode:string, city:string, addressLine1:string, region:?string, addressLine2:?string, postalCode:?string} */
    private function resolveAddress(CreatePaymentIntentInput $input, ?User $user): array
    {
        if ($input->addressId !== null) {
            if (!$user instanceof User) throw new PaymentCheckoutException('address_not_found', 'A saved address requires an authenticated account.', 404);
            $address = $this->addresses->findOwnedById($user, strtolower($input->addressId));
            if (!$address instanceof Address) throw new PaymentCheckoutException('address_not_found', 'The selected address was not found.', 404);
            return $this->addressData($address);
        }
        if ($input->address === null) throw new PaymentCheckoutException('checkout_address_required', 'A delivery address is required.', 422);
        $address = $input->address;
        return [
            'recipientName' => trim($address->recipientName), 'phone' => trim($address->phone), 'countryCode' => strtoupper(trim($address->countryCode)),
            'city' => trim($address->city), 'addressLine1' => trim($address->addressLine1), 'region' => $this->nullable($address->region),
            'addressLine2' => $this->nullable($address->addressLine2), 'postalCode' => $this->nullable($address->postalCode),
        ];
    }

    /** @return array{recipientName:string, phone:string, countryCode:string, city:string, addressLine1:string, region:?string, addressLine2:?string, postalCode:?string} */
    private function addressData(Address $address): array
    {
        return [
            'recipientName' => $address->getRecipientName(), 'phone' => $address->getPhone(), 'countryCode' => $address->getCountryCode(),
            'city' => $address->getCity(), 'addressLine1' => $address->getAddressLine1(), 'region' => $address->getRegion(),
            'addressLine2' => $address->getAddressLine2(), 'postalCode' => $address->getPostalCode(),
        ];
    }

    private function nullable(?string $value): ?string
    {
        $value = $value === null ? null : trim($value);
        return $value === '' ? null : $value;
    }
}
