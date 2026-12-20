<?php

namespace App\Http\Controllers\Api\V1;

use App\Actions\Orders\CheckoutSnapshot;
use App\Actions\Orders\PlaceGuestOrder;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\PlaceGuestOrderRequest;
use App\Http\Resources\Api\V1\OrderResource;
use App\Models\Order;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class OrderController extends Controller
{
    public function store(
        PlaceGuestOrderRequest $request,
        PlaceGuestOrder $placeGuestOrder,
        CheckoutSnapshot $checkout,
    ): JsonResponse {
        $validated = $request->validated();
        $user = $request->user();

        abort_unless($user instanceof User, 401);

        $cartToken = $request->header('X-Cart-Token');
        if (isset($validated['items'])) {
            [$order, $created] = $checkout->handle($user, $validated, $cartToken);
        } else {
            // Preserve the cart-only API used by existing clients.
            $result = $placeGuestOrder->handle(
                $validated['cartId'], $cartToken, $validated['_idempotency_key'], $user, $validated,
            );
            $order = $result->order;
            $created = $result->created;
        }

        return OrderResource::make($order)
            ->response()
            ->setStatusCode($created ? 201 : 200)
            ->header('Cache-Control', 'no-store');
    }

    public function show(
        string $order,
        Request $request,
    ): OrderResource {
        $user = $request->user();

        abort_unless($user instanceof User, 401);

        return OrderResource::make(
            Order::query()
                ->where('public_id', $order)
                ->whereBelongsTo($user)
                ->firstOrFail()
                ->loadGuestDetails(),
        );
    }

    public function showByNumber(string $orderNumber, Request $request): OrderResource
    {
        $user = $request->user();

        abort_unless($user instanceof User, 401);

        return OrderResource::make(
            Order::query()
                ->where('order_number', $orderNumber)
                ->whereBelongsTo($user)
                ->firstOrFail()
                ->loadGuestDetails(),
        );
    }
}
