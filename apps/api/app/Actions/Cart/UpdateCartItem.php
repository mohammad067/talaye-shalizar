<?php

namespace App\Actions\Cart;

use App\Enums\CartStatus;
use App\Models\Cart;
use App\Models\ProductVariant;
use DomainException;
use Illuminate\Support\Facades\DB;

class UpdateCartItem
{
    public function __construct(private ValidateCartVariant $validateVariant) {}

    public function handle(Cart $cart, ProductVariant $variant, int $quantity): Cart
    {
        return DB::transaction(function () use ($cart, $variant, $quantity): Cart {
            $lockedCart = Cart::query()->lockForUpdate()->findOrFail($cart->id);

            if ($lockedCart->status !== CartStatus::Active || $lockedCart->expires_at?->isPast()) {
                throw new DomainException('The cart is not active.');
            }

            $variant->loadMissing(['product', 'inventoryItem']);

            $this->validateVariant->handle($variant, $quantity);

            $lockedCart->items()->updateOrCreate(
                ['product_variant_id' => $variant->id],
                ['quantity' => $quantity],
            );
            $lockedCart->update(['last_activity_at' => now()]);

            return $lockedCart->loadStorefrontDetails();
        }, attempts: 3);
    }
}
