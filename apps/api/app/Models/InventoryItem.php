<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['product_variant_id', 'on_hand', 'reserved'])]
class InventoryItem extends Model
{
    /**
     * Lock stock in a consistent order inside the caller's transaction.
     *
     * @param  list<int>  $variantIds
     * @return Collection<int, self>
     */
    public static function lockForVariants(array $variantIds): Collection
    {
        if ($variantIds === []) {
            return new Collection;
        }

        return self::query()
            ->whereIn('product_variant_id', $variantIds)
            ->orderBy('product_variant_id')
            ->lockForUpdate()
            ->get()
            ->keyBy('product_variant_id');
    }

    public function variant(): BelongsTo
    {
        return $this->belongsTo(ProductVariant::class, 'product_variant_id');
    }

    public function availableQuantity(): int
    {
        return max(0, $this->on_hand - $this->reserved);
    }

    protected function casts(): array
    {
        return [
            'on_hand' => 'integer',
            'reserved' => 'integer',
        ];
    }
}
