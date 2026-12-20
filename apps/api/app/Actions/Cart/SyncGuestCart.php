<?php

namespace App\Actions\Cart;

use App\Data\Cart\GuestCartCredentials;
use App\Enums\CartStatus;
use App\Exceptions\Domain\CartUnavailable;
use App\Models\Cart;
use App\Models\CartItem;
use App\Models\ProductVariant;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\DB;

class SyncGuestCart
{
    public function __construct(
        private CreateGuestCart $createCart,
        private ValidateCartVariant $validateVariant,
    ) {}

    /** @param  list<array{variantId: string, quantity: int}>  $items */
    public function handle(?string $cartId, ?string $token, array $items): ?GuestCartCredentials
    {
        return DB::transaction(function () use ($cartId, $token, $items) {
            $credentials = $this->lockCart($cartId, $token);
            if ($credentials === null && $items === []) {
                return null;
            }

            $credentials ??= $this->createCart->handle();
            $cart = $credentials->cart;
            $this->replaceItems($cart, $items);

            if ($cart->status === CartStatus::Abandoned) {
                $cart->status = CartStatus::Active;
                $cart->recovered_at = now();
            }
            if (! $cart->wasRecentlyCreated) {
                $cart->last_activity_at = now();
                $cart->save();
            }

            return $credentials;
        }, attempts: 3);
    }

    private function lockCart(?string $cartId, ?string $token): ?GuestCartCredentials
    {
        if ($cartId === null && $token === null) {
            return null;
        }
        if ($cartId === null || blank($token)) {
            throw (new ModelNotFoundException)->setModel(Cart::class);
        }

        $cart = Cart::query()
            ->where('public_id', $cartId)
            ->where('access_token_hash', hash('sha256', $token))
            ->lockForUpdate()
            ->firstOrFail();

        // A late background sync must never reopen a checked-out cart.
        if ($cart->status === CartStatus::Converted) {
            throw new CartUnavailable;
        }
        if ($cart->status === CartStatus::Expired || $cart->expires_at?->isPast()) {
            return null;
        }

        return new GuestCartCredentials($cart, $token);
    }

    /** @param  list<array{variantId: string, quantity: int}>  $items */
    private function replaceItems(Cart $cart, array $items): void
    {
        if ($items === []) {
            $cart->items()->delete();
            $cart->setRelation('items', (new CartItem)->newCollection());

            return;
        }

        $variants = ProductVariant::query()
            ->with(['product.firstImage', 'inventoryItem'])
            ->whereIn('public_id', array_column($items, 'variantId'))
            ->get()->keyBy('public_id');
        $existing = $cart->wasRecentlyCreated
            ? []
            : $cart->items()->pluck('quantity', 'product_variant_id')->all();
        $changes = [];

        foreach ($items as $item) {
            $variant = $variants->get($item['variantId']);
            if ($variant === null) {
                throw (new ModelNotFoundException)->setModel(ProductVariant::class);
            }
            $this->validateVariant->handle($variant, $item['quantity']);
            if (($existing[$variant->id] ?? null) !== $item['quantity']) {
                $changes[] = [
                    'cart_id' => $cart->id,
                    'product_variant_id' => $variant->id,
                    'quantity' => $item['quantity'],
                ];
            }
            unset($existing[$variant->id]);
        }

        if ($existing !== []) {
            $cart->items()->whereIn('product_variant_id', array_keys($existing))->delete();
        }
        if ($changes !== []) {
            CartItem::query()->upsert($changes, ['cart_id', 'product_variant_id'], ['quantity']);
        }

        // Read the persisted item IDs and quantities, reusing the exact variants
        // and stock snapshot that passed validation in this transaction.
        $byId = $variants->keyBy('id');
        $cart->load('items');
        foreach ($cart->items as $item) {
            $item->setRelation('variant', $byId->get($item->product_variant_id));
        }
    }
}
