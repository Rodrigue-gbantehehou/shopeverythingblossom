<?php

namespace App\Controller\Api;

use App\Dto\AddCartItemInput;
use App\Dto\ApplyCartCouponInput;
use App\Dto\UpdateCartItemInput;
use App\Entity\ShoppingCart;
use App\Entity\User;
use App\Exception\CartOperationException;
use App\Service\ApiResponseFactory;
use App\Service\CartService;
use App\Service\CommerceSettingsService;
use App\Service\SalesMarketManagementService;
use OpenApi\Attributes as OA;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\HttpFoundation\Cookie;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\MapRequestPayload;
use Symfony\Component\Routing\Attribute\Route;

#[Route('/api/v1/cart', name: 'api_v1_cart_')]
final class CartController
{
    public function __construct(private readonly Security $security)
    {
    }

    #[Route('', name: 'show', methods: ['GET'])]
    #[OA\Get(
        path: '/api/v1/cart',
        operationId: 'getCart',
        summary: 'Get the current customer or guest cart',
        tags: ['Cart'],
        security: [['Bearer' => []], ['GuestCartCookie' => []]],
        parameters: [new OA\Parameter(name: 'lang', in: 'query', schema: new OA\Schema(type: 'string', enum: ['en', 'fr'])), new OA\Parameter(name: 'market', in: 'query', description: 'Selected active sales market UUID', schema: new OA\Schema(type: 'string', format: 'uuid'))],
        responses: [new OA\Response(response: 200, description: 'Current cart and totals grouped by currency')],
    )]
    public function show(Request $request, CartService $carts, SalesMarketManagementService $markets, ApiResponseFactory $responses): JsonResponse
    {
        try {
        $session = $carts->getOrCreate($this->currentUser(), $this->guestToken($request), $this->selectedMarket($request, $markets));
        $locale = (string) $request->attributes->get('_api_locale', 'en');
        $response = $responses->success($carts->serializeForApi($session['cart'], $locale));

        return $this->applyCookie($response, $session['cart'], $session['cookieToken'], $session['clearGuestCookie']);
        } catch (CartOperationException $exception) { return $this->cartError($responses, $exception); }
    }

    #[Route('/checkout-quote', name: 'checkout_quote', methods: ['GET'])]
    #[OA\Get(
        path: '/api/v1/cart/checkout-quote',
        operationId: 'getCartCheckoutQuote',
        summary: 'Read a checkout quote from the current cart without creating an order or payment',
        tags: ['Checkout'],
        security: [['Bearer' => []], ['GuestCartCookie' => []]],
        parameters: [new OA\Parameter(name: 'lang', in: 'query', schema: new OA\Schema(type: 'string', enum: ['en', 'fr']))],
        responses: [new OA\Response(response: 200, description: 'Cart snapshot and unresolved checkout blockers')],
    )]
    public function checkoutQuote(Request $request, CartService $carts, CommerceSettingsService $commerce, ApiResponseFactory $responses): JsonResponse
    {
        $cartEntity = $carts->findCurrent($this->currentUser(), $this->guestToken($request));
        $cart = $cartEntity === null ? null : $carts->serializeForApi($cartEntity, (string) $request->attributes->get('_api_locale', 'en'));
        $items = $cart['items'] ?? [];
        $itemsValid = $items !== [] && array_filter($items, static fn (array $item): bool => !$item['available']) === [];
        $blockers = [];
        if ($cart === null) {
            $blockers[] = 'cart_not_found';
        } elseif ($items === []) {
            $blockers[] = 'cart_empty';
        }
        if ($items !== [] && !$itemsValid) {
            $blockers[] = 'cart_item_unavailable';
        }
        if (count($cart['totalsByCurrency'] ?? []) > 1) {
            $blockers[] = 'cart_multiple_currencies';
        }
        $marketId = $cartEntity?->getMarket()?->getId();
        $shipping = $commerce->shippingQuote();
        $blockers = array_merge($blockers, $commerce->checkoutBlockers($marketId));
        $paymentMethods = $commerce->publicPaymentOptions();
        if (count($cart['totalsByCurrency'] ?? []) === 1) {
            $currency = $cart['totalsByCurrency'][0]['currency'];
            if ($paymentMethods !== [] && count(array_filter($paymentMethods, static fn (array $method): bool => in_array($currency, $method['currencies'], true))) === 0) {
                $blockers[] = 'payment_currency_unsupported';
            }
        }

        $payableTotals = null;
        if ($cart !== null && count($cart['totalsByCurrency'] ?? []) === 1) {
            $total = $cart['totalsByCurrency'][0];
            $payableTotals = [['currency' => $total['currency'], 'amountMinor' => $total['totalMinor']]];
        }

        $response = $responses->success([
            'cart' => $cart,
            'checkout' => [
                'available' => $blockers === [],
                'itemsValid' => $itemsValid,
                'shipping' => $shipping,
                'paymentMethods' => array_map(static fn (array $method): array => ['code' => $method['code'], 'publicKey' => $method['publicKey'], 'sandbox' => $method['sandbox'], 'currencies' => $method['currencies']], $paymentMethods),
                'payableTotals' => $payableTotals,
                'blockers' => array_values(array_unique($blockers)),
            ],
        ]);
        $response->headers->set('Cache-Control', 'private, no-store');

        return $response;
    }

    #[Route('/items', name: 'add_item', methods: ['POST'])]
    #[OA\Post(
        path: '/api/v1/cart/items',
        operationId: 'addCartItem',
        summary: 'Add a product variant to the current cart',
        tags: ['Cart'],
        security: [['Bearer' => []], ['GuestCartCookie' => []]],
        parameters: [new OA\Parameter(name: 'lang', in: 'query', schema: new OA\Schema(type: 'string', enum: ['en', 'fr'])), new OA\Parameter(name: 'market', in: 'query', description: 'Selected active sales market UUID', schema: new OA\Schema(type: 'string', format: 'uuid'))],
        requestBody: new OA\RequestBody(required: true, content: new OA\JsonContent(ref: '#/components/schemas/AddCartItemInput')),
        responses: [new OA\Response(response: 200, description: 'Updated cart'), new OA\Response(response: 409, description: 'Variant unavailable or stock insufficient'), new OA\Response(response: 422, description: 'Validation errors')],
    )]
    public function addItem(
        Request $request,
        #[MapRequestPayload(acceptFormat: 'json', validationFailedStatusCode: Response::HTTP_UNPROCESSABLE_ENTITY)] AddCartItemInput $input,
        CartService $carts,
        SalesMarketManagementService $markets,
        ApiResponseFactory $responses,
    ): JsonResponse {
        try {
            $session = $carts->getOrCreate($this->currentUser(), $this->guestToken($request), $this->selectedMarket($request, $markets));
            $carts->addItem($session['cart'], strtolower($input->variantId), $input->quantity);
            $response = $responses->success($carts->serializeForApi($session['cart'], (string) $request->attributes->get('_api_locale', 'en')));
        } catch (CartOperationException $exception) {
            $response = $this->cartError($responses, $exception);
        }

        return $this->applyCookie($response, $session['cart'], $session['cookieToken'], $session['clearGuestCookie']);
    }

    #[Route('/items/{variantId}', name: 'update_item', requirements: ['variantId' => '[0-9a-fA-F]{8}-(?:[0-9a-fA-F]{4}-){3}[0-9a-fA-F]{12}'], methods: ['PUT'])]
    #[OA\Put(
        path: '/api/v1/cart/items/{variantId}',
        operationId: 'updateCartItem',
        summary: 'Set the quantity for a variant already in the cart',
        tags: ['Cart'],
        security: [['Bearer' => []], ['GuestCartCookie' => []]],
        parameters: [
            new OA\Parameter(name: 'variantId', in: 'path', required: true, schema: new OA\Schema(type: 'string', format: 'uuid')),
            new OA\Parameter(name: 'lang', in: 'query', schema: new OA\Schema(type: 'string', enum: ['en', 'fr'])),
            new OA\Parameter(name: 'market', in: 'query', description: 'Selected active sales market UUID', schema: new OA\Schema(type: 'string', format: 'uuid')),
        ],
        requestBody: new OA\RequestBody(required: true, content: new OA\JsonContent(ref: '#/components/schemas/UpdateCartItemInput')),
        responses: [new OA\Response(response: 200, description: 'Updated cart'), new OA\Response(response: 404, description: 'Cart item not found'), new OA\Response(response: 409, description: 'Variant unavailable or stock insufficient'), new OA\Response(response: 422, description: 'Validation errors')],
    )]
    public function updateItem(
        string $variantId,
        Request $request,
        #[MapRequestPayload(acceptFormat: 'json', validationFailedStatusCode: Response::HTTP_UNPROCESSABLE_ENTITY)] UpdateCartItemInput $input,
        CartService $carts,
        SalesMarketManagementService $markets,
        ApiResponseFactory $responses,
    ): JsonResponse {
        try {
            $session = $carts->getOrCreate($this->currentUser(), $this->guestToken($request), $this->selectedMarket($request, $markets));
            $carts->updateItem($session['cart'], strtolower($variantId), $input->quantity);
            $response = $responses->success($carts->serializeForApi($session['cart'], (string) $request->attributes->get('_api_locale', 'en')));
        } catch (CartOperationException $exception) {
            $response = $this->cartError($responses, $exception);
        }

        return $this->applyCookie($response, $session['cart'], $session['cookieToken'], $session['clearGuestCookie']);
    }

    #[Route('/items/{variantId}', name: 'remove_item', requirements: ['variantId' => '[0-9a-fA-F]{8}-(?:[0-9a-fA-F]{4}-){3}[0-9a-fA-F]{12}'], methods: ['DELETE'])]
    #[OA\Delete(
        path: '/api/v1/cart/items/{variantId}',
        operationId: 'removeCartItem',
        summary: 'Remove a product variant from the current cart',
        tags: ['Cart'],
        security: [['Bearer' => []], ['GuestCartCookie' => []]],
        parameters: [
            new OA\Parameter(name: 'variantId', in: 'path', required: true, schema: new OA\Schema(type: 'string', format: 'uuid')),
            new OA\Parameter(name: 'lang', in: 'query', schema: new OA\Schema(type: 'string', enum: ['en', 'fr'])),
            new OA\Parameter(name: 'market', in: 'query', description: 'Selected active sales market UUID', schema: new OA\Schema(type: 'string', format: 'uuid')),
        ],
        responses: [new OA\Response(response: 200, description: 'Updated cart')],
    )]
    public function removeItem(string $variantId, Request $request, CartService $carts, SalesMarketManagementService $markets, ApiResponseFactory $responses): JsonResponse
    {
        try {
        $session = $carts->getOrCreate($this->currentUser(), $this->guestToken($request), $this->selectedMarket($request, $markets));
        $carts->removeItem($session['cart'], strtolower($variantId));
        $response = $responses->success($carts->serializeForApi($session['cart'], (string) $request->attributes->get('_api_locale', 'en')));

        return $this->applyCookie($response, $session['cart'], $session['cookieToken'], $session['clearGuestCookie']);
        } catch (CartOperationException $exception) { return $this->cartError($responses, $exception); }
    }

    #[Route('/coupon', name: 'apply_coupon', methods: ['POST'])]
    #[OA\Post(
        path: '/api/v1/cart/coupon',
        operationId: 'applyCartCoupon',
        summary: 'Validate and apply a coupon to the current cart',
        tags: ['Cart'],
        security: [['Bearer' => []], ['GuestCartCookie' => []]],
        parameters: [new OA\Parameter(name: 'lang', in: 'query', schema: new OA\Schema(type: 'string', enum: ['en', 'fr'])), new OA\Parameter(name: 'market', in: 'query', description: 'Selected active sales market UUID', schema: new OA\Schema(type: 'string', format: 'uuid'))],
        requestBody: new OA\RequestBody(required: true, content: new OA\JsonContent(ref: '#/components/schemas/ApplyCartCouponInput')),
        responses: [new OA\Response(response: 200, description: 'Updated cart with the calculated coupon discount'), new OA\Response(response: 422, description: 'Coupon invalid or unavailable')],
    )]
    public function applyCoupon(
        Request $request,
        #[MapRequestPayload(acceptFormat: 'json', validationFailedStatusCode: Response::HTTP_UNPROCESSABLE_ENTITY)] ApplyCartCouponInput $input,
        CartService $carts,
        SalesMarketManagementService $markets,
        ApiResponseFactory $responses,
    ): JsonResponse {
        try {
            $session = $carts->getOrCreate($this->currentUser(), $this->guestToken($request), $this->selectedMarket($request, $markets));
            $carts->applyCoupon($session['cart'], $input->code);
            $response = $responses->success($carts->serializeForApi($session['cart'], (string) $request->attributes->get('_api_locale', 'en')));
        } catch (CartOperationException $exception) {
            $response = $this->cartError($responses, $exception);
            if (!isset($session)) {
                return $response;
            }
        }

        return $this->applyCookie($response, $session['cart'], $session['cookieToken'], $session['clearGuestCookie']);
    }

    #[Route('/coupon', name: 'remove_coupon', methods: ['DELETE'])]
    #[OA\Delete(
        path: '/api/v1/cart/coupon',
        operationId: 'removeCartCoupon',
        summary: 'Remove the coupon from the current cart',
        tags: ['Cart'],
        security: [['Bearer' => []], ['GuestCartCookie' => []]],
        parameters: [new OA\Parameter(name: 'lang', in: 'query', schema: new OA\Schema(type: 'string', enum: ['en', 'fr'])), new OA\Parameter(name: 'market', in: 'query', description: 'Selected active sales market UUID', schema: new OA\Schema(type: 'string', format: 'uuid'))],
        responses: [new OA\Response(response: 200, description: 'Updated cart without a coupon')],
    )]
    public function removeCoupon(Request $request, CartService $carts, SalesMarketManagementService $markets, ApiResponseFactory $responses): JsonResponse
    {
        try {
            $session = $carts->getOrCreate($this->currentUser(), $this->guestToken($request), $this->selectedMarket($request, $markets));
            $carts->removeCoupon($session['cart']);
            $response = $responses->success($carts->serializeForApi($session['cart'], (string) $request->attributes->get('_api_locale', 'en')));
        } catch (CartOperationException $exception) {
            $response = $this->cartError($responses, $exception);
            if (!isset($session)) {
                return $response;
            }
        }

        return $this->applyCookie($response, $session['cart'], $session['cookieToken'], $session['clearGuestCookie']);
    }

    private function currentUser(): ?User
    {
        $user = $this->security->getUser();
        return $user instanceof User ? $user : null;
    }

    private function guestToken(Request $request): ?string
    {
        $token = $request->cookies->get('cart_token');
        return is_string($token) && $token !== '' ? $token : null;
    }

    private function selectedMarket(Request $request, SalesMarketManagementService $markets): ?\App\Entity\SalesMarket
    {
        $id = $request->query->get('market');
        if (!is_string($id) || $id === '') return null;
        $market = $markets->getActive(strtolower($id));
        if ($market === null) throw new CartOperationException('market_not_found', 'The selected market is unavailable.', 404);
        return $market;
    }

    private function cartError(ApiResponseFactory $responses, CartOperationException $exception): JsonResponse
    {
        return $responses->failure([[
            'status' => (string) $exception->httpStatus,
            'code' => $exception->errorCode,
            'message' => $exception->getMessage(),
        ]], $exception->httpStatus);
    }

    /** @param array{cart: ShoppingCart, cookieToken: ?string, clearGuestCookie: bool} $session */
    private function applyCookie(JsonResponse $response, ShoppingCart $cart, ?string $cookieToken, bool $clearGuestCookie): JsonResponse
    {
        if ($clearGuestCookie) {
            $response->headers->setCookie(Cookie::create('cart_token', '', 1, '/api/v1', null, true, true, false, Cookie::SAMESITE_LAX));
        } elseif ($cookieToken !== null) {
            $response->headers->setCookie(Cookie::create('cart_token', $cookieToken, $cart->getExpiresAt(), '/api/v1', null, true, true, false, Cookie::SAMESITE_LAX));
        }

        $response->headers->set('Cache-Control', 'private, no-store');
        return $response;
    }
}
