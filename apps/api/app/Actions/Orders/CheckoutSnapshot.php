<?php

namespace App\Actions\Orders;

use App\Actions\Cart\SyncGuestCart;
use App\Exceptions\Domain\CheckoutConflict;
use App\Exceptions\Domain\EmptyCart;
use App\Models\Order;
use App\Models\ProductVariant;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * A browser may lose a response before receiving any cart cookies. Resolve
 * a retry by account and attempt before touching the cart or checking stock.
 */
final class CheckoutSnapshot
{
    public function __construct(
        private readonly SyncGuestCart $sync,
        private readonly PlaceGuestOrder $place,
    ) {}

    /** @return array{Order, bool} */
    public function handle(User $user, array $input, ?string $cartToken): array
    {
        return DB::transaction(function () use ($user, $input, $cartToken) {
            // Different carts for the same attempt must serialize as well.
            User::query()->whereKey($user)->lockForUpdate()->firstOrFail(['id']);
            $key = $input['_idempotency_key'];
            $hash = hash('sha256', "account-checkout:{$user->id}:{$key}");
            $previous = Order::query()->whereBelongsTo($user)
                ->where('checkout_idempotency_key', $hash)->first();
            if ($previous) {
                $this->assertSameRequest($previous->loadGuestDetails(), $input);

                return [$previous, false];
            }

            $credentials = $this->sync->handle($input['cartId'] ?? null, $cartToken, $input['items']);
            if (! $credentials) {
                throw new EmptyCart;
            }

            $result = $this->place->handle(
                $credentials->cart->public_id,
                $credentials->plainTextToken,
                $key,
                $user,
                $input,
                $hash,
            );

            return [$result->order, $result->created];
        }, attempts: 3);
    }

    private function assertSameRequest(Order $order, array $input): void
    {
        $address = $order->addresses->firstWhere('type', 'shipping');
        $shipping = $input['shippingAddress'];
        $ids = ProductVariant::withTrashed()->whereKey($order->items->pluck('product_variant_id'))
            ->pluck('public_id', 'id');
        $items = $order->items->mapWithKeys(fn ($item) => [
            $ids->get($item->product_variant_id) => (int) $item->quantity,
        ])->sortKeys()->all();

        if ($items !== collect($input['items'])->pluck('quantity', 'variantId')->sortKeys()->all()
            || $order->shipping_method_code !== $input['shippingMethod']
            || $order->customer_note !== ($input['customerNote'] ?? null)
            || $address?->recipient_name !== $input['customer']['name']
            || $address?->phone !== $input['customer']['phone']
            || $address?->province !== $shipping['province']
            || $address?->city !== $shipping['city']
            || $address?->address_line !== $shipping['addressLine']
            || $address?->postal_code !== ($shipping['postalCode'] ?? null)) {
            throw new CheckoutConflict;
        }
    }
}
