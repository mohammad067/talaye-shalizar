<?php

namespace App\Actions\Catalog;

use App\Actions\Inventory\AdjustInventory;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\User;
use DomainException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class SaveProductVariant
{
    public function __construct(private readonly AdjustInventory $inventory) {}

    /** @param array<string, mixed> $data */
    public function handle(Product $product, array $data, ?User $actor, ?ProductVariant $record = null): ProductVariant
    {
        return DB::transaction(function () use ($product, $data, $actor, $record): ProductVariant {
            $variant = $record
                ? $product->variants()->lockForUpdate()->findOrFail($record->getKey())
                : $product->variants()->make();

            $stock = (int) $data['stock_on_hand'];
            $original = $data['original_stock'] ?? null;
            unset($data['product_id'], $data['stock_on_hand'], $data['original_stock']);
            $variant->fill($data)->save();

            // A price-only edit must not undo a stock movement made since opening the form.
            if ($record && $original !== null) {
                if ($stock === (int) $original) {
                    return $variant;
                }
                $current = $variant->inventoryItem()->lockForUpdate()->first();
                if ((int) $current?->on_hand !== (int) $original) {
                    throw ValidationException::withMessages([
                        'data.stock_on_hand' => 'موجودی تغییر کرده است. فرم را دوباره باز کنید.',
                    ]);
                }
            }

            try {
                $this->inventory->handle($variant, $stock, $actor);
            } catch (DomainException) {
                throw ValidationException::withMessages([
                    'data.stock_on_hand' => 'موجودی نمی‌تواند کمتر از تعداد رزروشده باشد.',
                ]);
            }

            return $variant;
        });
    }
}
