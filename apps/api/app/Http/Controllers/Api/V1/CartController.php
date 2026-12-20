<?php

namespace App\Http\Controllers\Api\V1;

use App\Actions\Cart\CreateGuestCart;
use App\Actions\Cart\ResolveGuestCart;
use App\Actions\Cart\SyncGuestCart;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\SyncCartRequest;
use App\Http\Resources\Api\V1\CartResource;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class CartController extends Controller
{
    public function sync(SyncCartRequest $request, SyncGuestCart $sync): JsonResponse
    {
        $data = $request->validated();
        $credentials = $sync->handle(
            $data['cartId'] ?? null,
            $request->header('X-Cart-Token'),
            $data['items'],
        );

        if ($credentials === null) {
            return response()->json(['data' => null])->header('Cache-Control', 'no-store');
        }

        $resource = CartResource::make($credentials->cart);
        if ($credentials->cart->wasRecentlyCreated) {
            $resource->additional(['meta' => ['cartToken' => $credentials->plainTextToken]]);
        }

        return $resource->response()->header('Cache-Control', 'no-store');
    }

    public function store(CreateGuestCart $createGuestCart): JsonResponse
    {
        $credentials = $createGuestCart->handle();

        return CartResource::make($credentials->cart->loadStorefrontDetails())
            ->additional(['meta' => ['cartToken' => $credentials->plainTextToken]])
            ->response()
            ->setStatusCode(201)
            ->header('Cache-Control', 'no-store');
    }

    public function show(
        string $cart,
        Request $request,
        ResolveGuestCart $resolveGuestCart,
    ): CartResource {
        $resolvedCart = $resolveGuestCart->handle($cart, $request->header('X-Cart-Token'));

        return CartResource::make($resolvedCart->loadStorefrontDetails());
    }
}
