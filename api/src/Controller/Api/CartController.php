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
use OpenApi\Attributes as OA;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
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
    public function __construct(
        private readonly Security $security,
        #[Autowire('%kernel.environment%')] private readonly string $environment,
    ) {}

    #[Route('', name: 'show', methods: ['GET'])]
    #[OA\Get(path: '/api/v1/cart', operationId: 'getCart', summary: 'Get the current cart and checkout readiness', tags: ['Cart'], security: [['Bearer'=>[]],['GuestCartCookie'=>[]]], parameters: [new OA\Parameter(name:'lang',in:'query',schema:new OA\Schema(type:'string',enum:['en','fr']))], responses:[new OA\Response(response:200,description:'Cart and checkout status')])]
    public function show(Request $request, CartService $carts, CommerceSettingsService $commerce, ApiResponseFactory $responses): JsonResponse
    {
        try { $session=$carts->getOrCreate($this->currentUser(),$carts->guestTokenFrom($request)); $cart=$carts->serializeForApi($session['cart'],$this->locale($request)); $response=$responses->success(['cart'=>$cart,'checkout'=>$this->checkout($cart,$commerce,$this->locale($request))]); return $this->applyCookie($response,$session['cart'],$session['cookieToken'],$session['clearGuestCookie'],$request); }
        catch(CartOperationException $e){return $this->cartError($responses,$e);}
    }

    #[Route('/checkout-quote',name:'checkout_quote',methods:['GET'])]
    #[OA\Get(path:'/api/v1/cart/checkout-quote',operationId:'getCartCheckoutQuote',summary:'Read a checkout quote without creating an order',tags:['Checkout'],security:[['Bearer'=>[]],['GuestCartCookie'=>[]]],responses:[new OA\Response(response:200,description:'Cart and checkout blockers')])]
    public function checkoutQuote(Request $request,CartService $carts,CommerceSettingsService $commerce,ApiResponseFactory $responses):JsonResponse
    {
        $entity=$carts->findCurrent($this->currentUser(),$carts->guestTokenFrom($request)); $cart=$entity===null?null:$carts->serializeForApi($entity,$this->locale($request));
        $response=$responses->success(['cart'=>$cart,'checkout'=>$this->checkout($cart,$commerce,$this->locale($request))]); $response->headers->set('Cache-Control','private, no-store'); return $response;
    }

    #[Route('/items',name:'add_item',methods:['POST'])]
    #[OA\Post(path:'/api/v1/cart/items',operationId:'addCartItem',summary:'Add a product to the cart',tags:['Cart'],security:[['Bearer'=>[]],['GuestCartCookie'=>[]]],requestBody:new OA\RequestBody(required:true,content:new OA\JsonContent(ref:'#/components/schemas/AddCartItemInput')),responses:[new OA\Response(response:200,description:'Updated cart'),new OA\Response(response:409,description:'Product unavailable or stock insufficient')])]
    public function addItem(Request $request,#[MapRequestPayload(acceptFormat:'json',validationFailedStatusCode:422)] AddCartItemInput $input,CartService $carts,ApiResponseFactory $responses):JsonResponse
    {
        $session=$carts->getOrCreate($this->currentUser(),$carts->guestTokenFrom($request));
        try{$carts->addItem($session['cart'],strtolower($input->productId),$input->quantity);$response=$responses->success(['cart'=>$carts->serializeForApi($session['cart'],$this->locale($request))]);}catch(CartOperationException $e){$response=$this->cartError($responses,$e);}
        return $this->applyCookie($response,$session['cart'],$session['cookieToken'],$session['clearGuestCookie'],$request);
    }

    #[Route('/items/{productId}',name:'update_item',requirements:['productId'=>'[0-9a-fA-F]{8}-(?:[0-9a-fA-F]{4}-){3}[0-9a-fA-F]{12}'],methods:['PUT'])]
    #[OA\Put(path:'/api/v1/cart/items/{productId}',operationId:'updateCartItem',summary:'Set a cart product quantity',tags:['Cart'],security:[['Bearer'=>[]],['GuestCartCookie'=>[]]],parameters:[new OA\Parameter(name:'productId',in:'path',required:true,schema:new OA\Schema(type:'string',format:'uuid'))],requestBody:new OA\RequestBody(required:true,content:new OA\JsonContent(ref:'#/components/schemas/UpdateCartItemInput')),responses:[new OA\Response(response:200,description:'Updated cart'),new OA\Response(response:404,description:'Cart item not found')])]
    public function updateItem(string $productId,Request $request,#[MapRequestPayload(acceptFormat:'json',validationFailedStatusCode:422)] UpdateCartItemInput $input,CartService $carts,ApiResponseFactory $responses):JsonResponse
    {
        $session=$carts->getOrCreate($this->currentUser(),$carts->guestTokenFrom($request)); try{$carts->updateItem($session['cart'],strtolower($productId),$input->quantity);$response=$responses->success(['cart'=>$carts->serializeForApi($session['cart'],$this->locale($request))]);}catch(CartOperationException $e){$response=$this->cartError($responses,$e);} return $this->applyCookie($response,$session['cart'],$session['cookieToken'],$session['clearGuestCookie'],$request);
    }

    #[Route('/items/{productId}',name:'remove_item',requirements:['productId'=>'[0-9a-fA-F]{8}-(?:[0-9a-fA-F]{4}-){3}[0-9a-fA-F]{12}'],methods:['DELETE'])]
    #[OA\Delete(path:'/api/v1/cart/items/{productId}',operationId:'removeCartItem',summary:'Remove a product from the cart',tags:['Cart'],security:[['Bearer'=>[]],['GuestCartCookie'=>[]]],parameters:[new OA\Parameter(name:'productId',in:'path',required:true,schema:new OA\Schema(type:'string',format:'uuid'))],responses:[new OA\Response(response:200,description:'Updated cart')])]
    public function removeItem(string $productId,Request $request,CartService $carts,ApiResponseFactory $responses):JsonResponse
    {
        $session=$carts->getOrCreate($this->currentUser(),$carts->guestTokenFrom($request));try{$carts->removeItem($session['cart'],strtolower($productId));$response=$responses->success(['cart'=>$carts->serializeForApi($session['cart'],$this->locale($request))]);}catch(CartOperationException $e){$response=$this->cartError($responses,$e);}return $this->applyCookie($response,$session['cart'],$session['cookieToken'],$session['clearGuestCookie'],$request);
    }

    #[Route('/coupon',name:'apply_coupon',methods:['POST'])]
    #[OA\Post(path:'/api/v1/cart/coupon',operationId:'applyCartCoupon',summary:'Apply a coupon to eligible cart lines',tags:['Cart'],security:[['Bearer'=>[]],['GuestCartCookie'=>[]]],requestBody:new OA\RequestBody(required:true,content:new OA\JsonContent(ref:'#/components/schemas/ApplyCartCouponInput')),responses:[new OA\Response(response:200,description:'Updated cart'),new OA\Response(response:422,description:'Coupon unavailable')])]
    public function applyCoupon(Request $request,#[MapRequestPayload(acceptFormat:'json',validationFailedStatusCode:422)] ApplyCartCouponInput $input,CartService $carts,ApiResponseFactory $responses):JsonResponse
    {
        $session=$carts->getOrCreate($this->currentUser(),$carts->guestTokenFrom($request));try{$carts->applyCoupon($session['cart'],$input->code);$response=$responses->success(['cart'=>$carts->serializeForApi($session['cart'],$this->locale($request))]);}catch(CartOperationException $e){$response=$this->cartError($responses,$e);}return $this->applyCookie($response,$session['cart'],$session['cookieToken'],$session['clearGuestCookie'],$request);
    }

    #[Route('/coupon',name:'remove_coupon',methods:['DELETE'])]
    #[OA\Delete(path:'/api/v1/cart/coupon',operationId:'removeCartCoupon',summary:'Remove the cart coupon',tags:['Cart'],security:[['Bearer'=>[]],['GuestCartCookie'=>[]]],responses:[new OA\Response(response:200,description:'Updated cart')])]
    public function removeCoupon(Request $request,CartService $carts,ApiResponseFactory $responses):JsonResponse
    {
        $session=$carts->getOrCreate($this->currentUser(),$carts->guestTokenFrom($request));try{$carts->removeCoupon($session['cart']);$response=$responses->success(['cart'=>$carts->serializeForApi($session['cart'],$this->locale($request))]);}catch(CartOperationException $e){$response=$this->cartError($responses,$e);}return $this->applyCookie($response,$session['cart'],$session['cookieToken'],$session['clearGuestCookie'],$request);
    }

    /** @param array<string,mixed>|null $cart @return array<string,mixed> */
    private function checkout(?array $cart,CommerceSettingsService $commerce,string $locale):array
    {
        $items=$cart['items']??[];$valid=$items!==[]&&array_filter($items,static fn(array $i):bool=>!$i['available'])===[];$blockers=[];
        if($cart===null)$blockers[]='cart_not_found';elseif($items===[])$blockers[]='cart_empty';if($items!==[]&&!$valid)$blockers[]='cart_item_unavailable';
        $blockers=array_merge($blockers,$commerce->checkoutBlockers());$methods=$commerce->publicPaymentOptions();if($methods!==[]&&count(array_filter($methods,static fn(array $m):bool=>in_array('XOF',$m['currencies'],true)))===0)$blockers[]='payment_currency_unsupported';
        $total=$cart['totalsByCurrency'][0]['totalMinor']??null;
        return ['available'=>$blockers===[],'itemsValid'=>$valid,'shipping'=>$commerce->shippingQuote(),'paymentMethods'=>array_map(static fn(array $m):array=>['code'=>$m['code'],'publicKey'=>$m['publicKey'],'sandbox'=>$m['sandbox'],'currencies'=>$m['currencies'],'channels'=>$m['channels']],$methods),'payCountries'=>$commerce->payCountries($total,$locale),'payableTotals'=>$cart===null?null:[['currency'=>'XOF','amountMinor'=>$total]],'blockers'=>array_values(array_unique($blockers))];
    }
    private function currentUser():?User{$u=$this->security->getUser();return $u instanceof User?$u:null;}
    private function locale(Request $r):string{return (string)$r->attributes->get('_api_locale','en');}
    private function cartError(ApiResponseFactory $r,CartOperationException $e):JsonResponse{return $r->failure([['status'=>(string)$e->httpStatus,'code'=>$e->errorCode,'message'=>$e->getMessage()]],$e->httpStatus);}
    private function applyCookie(JsonResponse $response,ShoppingCart $cart,?string $token,bool $clear,Request $request):JsonResponse
    {
        $secure = $request->isSecure() || $this->environment === 'prod';
        if($clear) $response->headers->setCookie(Cookie::create('cart_token','',1,'/api/v1',null,$secure,true,false,Cookie::SAMESITE_LAX));
        elseif($token!==null) $response->headers->setCookie(Cookie::create('cart_token',$token,$cart->getExpiresAt(),'/api/v1',null,$secure,true,false,Cookie::SAMESITE_LAX));
        $response->headers->set('Cache-Control','private, no-store');
        return $response;
    }
}
