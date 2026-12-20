<?php

namespace App\Actions\Cart;

use App\Enums\ProductStatus;
use App\Exceptions\Domain\InsufficientStock;
use App\Models\ProductVariant;
use Illuminate\Database\Eloquent\ModelNotFoundException;

class ValidateCartVariant
{
    public function handle(ProductVariant $variant, int $quantity): void
    {
        if ($variant->status !== ProductStatus::Active
            || $variant->product?->status !== ProductStatus::Active
            || ! $variant->product->published_at?->isPast()) {
            throw (new ModelNotFoundException)->setModel(ProductVariant::class);
        }

        $available = $variant->inventoryItem?->availableQuantity() ?? 0;
        if ($variant->tracks_stock && ! $variant->allows_backorder && $quantity > $available) {
            throw new InsufficientStock($variant->public_id, $quantity, $available);
        }
    }
}
