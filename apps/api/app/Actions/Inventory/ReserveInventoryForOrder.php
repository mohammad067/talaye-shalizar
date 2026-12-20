<?php

namespace App\Actions\Inventory;

use App\Enums\InventoryMovementType;
use App\Enums\InventoryReservationStatus;
use App\Exceptions\Domain\InsufficientStock;
use App\Models\InventoryItem;
use App\Models\InventoryMovement;
use App\Models\InventoryReservation;
use App\Models\Order;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class ReserveInventoryForOrder
{
    /** @return Collection<int, InventoryReservation> */
    public function handle(Order $order): Collection
    {
        return DB::transaction(function () use ($order): Collection {
            $lockedOrder = Order::query()->lockForUpdate()->findOrFail($order->id);
            $reservedVariantIds = $lockedOrder->inventoryReservations()->pluck('product_variant_id');
            $orderItems = $lockedOrder->items()
                ->whereNotNull('product_variant_id')
                ->whereNotIn('product_variant_id', $reservedVariantIds)
                ->with('variant:id,public_id,tracks_stock')
                ->orderBy('product_variant_id')
                ->get()
                ->filter(fn ($item): bool => $item->variant?->tracks_stock === true)
                ->unique('product_variant_id');
            $inventory = InventoryItem::lockForVariants($orderItems->pluck('product_variant_id')->all());
            $reservations = [];
            $movements = [];

            foreach ($orderItems as $orderItem) {
                $variant = $orderItem->variant;
                $inventoryItem = $inventory->get($variant->id);
                if ($inventoryItem === null) {
                    throw new InsufficientStock($variant->public_id, $orderItem->quantity, 0);
                }

                // Keep the stock check in the write even on databases without row locks.
                $affectedRows = InventoryItem::query()
                    ->whereKey($inventoryItem->id)
                    ->whereRaw('on_hand >= reserved + ?', [$orderItem->quantity])
                    ->increment('reserved', $orderItem->quantity);

                if ($affectedRows !== 1) {
                    throw new InsufficientStock(
                        $variant->public_id,
                        $orderItem->quantity,
                        $inventoryItem->availableQuantity(),
                    );
                }

                $idempotencyKey = hash('sha256', "reserve:{$order->public_id}:{$variant->public_id}");

                $reservations[] = [
                    'public_id' => (string) Str::ulid(),
                    'order_id' => $lockedOrder->id,
                    'product_variant_id' => $variant->id,
                    'quantity' => $orderItem->quantity,
                    'status' => InventoryReservationStatus::Active,
                    'idempotency_key' => $idempotencyKey,
                    'expires_at' => $lockedOrder->expires_at ?? now()->addMinutes(20),
                ];

                $movements[] = [
                    'public_id' => (string) Str::ulid(),
                    'product_variant_id' => $variant->id,
                    'type' => InventoryMovementType::Reservation,
                    'on_hand_delta' => 0,
                    'reserved_delta' => $orderItem->quantity,
                    'balance_on_hand' => $inventoryItem->on_hand,
                    'balance_reserved' => $inventoryItem->reserved + $orderItem->quantity,
                    'idempotency_key' => $idempotencyKey,
                    'reference_type' => 'order',
                    'reference_id' => $lockedOrder->public_id,
                ];
            }

            if ($reservations !== []) {
                // Bulk inserts bypass the creating event, so each row above supplies its own public ID.
                InventoryReservation::query()->fillAndInsert($reservations);
                InventoryMovement::query()->fillAndInsert($movements);
            }

            return $lockedOrder->inventoryReservations()->get();
        }, attempts: 3);
    }
}
