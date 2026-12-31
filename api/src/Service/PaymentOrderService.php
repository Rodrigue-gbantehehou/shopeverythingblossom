<?php

namespace App\Service;

use App\Dto\CreatePaymentIntentInput;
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
        $code = preg_replace('/\s/', '', (string) $input->feexPay?->code);
        if (preg_match('/^\d{4,8}$/D', $code) !== 1) $code = null;
        // Read before the transaction: no row stays locked while FeexPay answers.
        $bank = $input->feexPay?->channel === FeexPayProviderDefinition::PAY_WITH_BANK ? $this->nigeriaBanks->find((string) $input->feexPay->bankCode) : null;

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
            if ($isFeexPay && !in_array($channel, $this->commerce->feexPayChannels(), true)) {
                throw new PaymentCheckoutException('payment_method_unavailable', 'This payment method is not available.', 409);
            }
            $isCard = $channel === FeexPayProviderDefinition::CARD;
            $network = FeexPayCatalog::network($channel);
            $isNigeria = $network !== null && $network['currency'] === NairaRateService::CURRENCY;
            if ($channel === FeexPayProviderDefinition::PAY_WITH_BANK && $bank === null) {
                throw new PaymentCheckoutException('bank_invalid', 'Choose a bank from the list.', 422);
            }
            $payerPhone = match (true) {
                $isNigeria => null,
                $isCard => FeexPayProviderDefinition::normalizeCardPhone($address['phone']),
                $network !== null => FeexPayCatalog::normalizePhone($network['country'], (string) $input->feexPay?->phone),
                default => null,
            };
            if ($isCard && $payerPhone === null) {
                throw new PaymentCheckoutException('card_phone_invalid', 'Enter the contact phone with its country code, for example +229.', 422);
            }
            if ($isFeexPay && !$isNigeria && $payerPhone === null) {
                throw new PaymentCheckoutException('mobile_money_phone_invalid', sprintf('Enter a valid number of %s, for example %s.', FeexPayCatalog::country($network['country'])['name']['en'], FeexPayCatalog::country($network['country'])['example']), 422);
            }

            if ($network !== null && $network['flow'] === FeexPayCatalog::CODE && $code === null) {
                throw new PaymentCheckoutException('payment_code_invalid', 'Enter the code received after dialling the number shown.', 422);
            }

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
            $rate = $isNigeria ? $this->nairaRate->current() : null;
            if ($isNigeria && $rate === null) throw new PaymentCheckoutException('payment_method_unavailable', 'This payment method is not available.', 409);
            $charge = $rate === null ? $total : NairaRateService::convert($total, $rate['rate']);
            if ($network !== null && !FeexPayCatalog::acceptsAmount((string) $channel, $charge)) {
                throw new PaymentCheckoutException('payment_amount_out_of_range', 'This amount is outside the limits of the payment method.', 409);
            }
            if ($isCard && ($total < FeexPayProviderDefinition::MIN_AMOUNT || $total > FeexPayProviderDefinition::MAX_AMOUNT)) {
                throw new PaymentCheckoutException('payment_amount_out_of_range', 'Online payments must be between 100 and 2,000,000 XOF.', 409);
            }

            $orderNumber = 'EB-'.(new \DateTimeImmutable())->format('ymd').'-'.strtoupper(bin2hex(random_bytes(4)));
            $order = new CustomerOrder($orderNumber, $email, $currency, $regularSubtotal, $total, $user, $locale);
            $order->setDiscountMinor($discount)->setShippingMinor($shippingMinor);
            $historyNote = $locale === 'fr'
                ? 'En attente de la vérification du paiement. Le client sera contacté pour convenir de la livraison et de son montant ; aucun frais de livraison n’a été encaissé.'
                : 'Awaiting verified payment. The customer will be contacted to agree on delivery and its cost; no delivery fee was charged.';
            $order->addStatusHistory(new OrderStatusHistory('pending', $historyNote));
            foreach ($orderItems as $orderItem) $order->addItem($orderItem);
            $order->addAddress(new OrderAddress('shipping', $address['recipientName'], $address['phone'], $address['countryCode'], $address['city'], $address['addressLine1'], $address['region'], $address['addressLine2'], $address['postalCode']));

            $payment = new Payment($order, $input->provider, $charge, $network['currency'] ?? $currency);
            $payment->setExchangeRate($rate['rate'] ?? null, $rate['date'] ?? null)->setBankDetails($bank === null ? null : ['bankCode' => $bank['code'], 'bankName' => $bank['name']]);
            $payment->setIdempotencyKey($idempotencyKey)->setExpiresAt(new \DateTimeImmutable($isFeexPay && !in_array($network['flow'] ?? null, [FeexPayCatalog::REDIRECT, FeexPayCatalog::BANK_PAGE], true) ? '+15 minutes' : '+30 minutes'));
            if ($isFeexPay) $payment->setPayer($payerPhone, (string) $channel);
            $payment->setCheckoutCartId($lockedCart->getId());
            $lockedCart->setActiveCheckoutOrderId($order->getId());
            $entityManager->persist($order);
            $entityManager->persist($payment);
            $entityManager->flush();

            return $this->widgetPayload($payment, $input->provider);
        });

        if ($input->provider === FeexPayProviderDefinition::CODE) {
            // Called after the commit on purpose: the order must exist before the customer can be charged.
            $payment = $this->feexPay->refresh($result['paymentId'], $code);
            $result['paymentStatus'] = $payment?->getStatus() ?? 'pending';
            $result['expiresAt'] = $payment?->getExpiresAt()?->format(DATE_ATOM);
            if ($payment?->getStatus() === 'pending' && $payment->getRedirectUrl() !== null) {
                $result['mode'] = 'redirect';
                $result['redirectUrl'] = $payment->getRedirectUrl();
            }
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
