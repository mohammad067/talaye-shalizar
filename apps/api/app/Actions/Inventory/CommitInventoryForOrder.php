<?php

namespace App\Actions\Inventory;

use App\Enums\InventoryMovementType;
use App\Enums\InventoryReservationStatus;
use App\Exceptions\Domain\InsufficientStock;
use App\Models\InventoryItem;
use App\Models\InventoryMovement;
use App\Models\InventoryReservation;
use App\Models\Order;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class CommitInventoryForOrder
{
    public function handle(Order $order): void
    {
        DB::transaction(function () use ($order): void {
            $lockedOrder = Order::query()->lockForUpdate()->findOrFail($order->id);
            $reservations = $lockedOrder->inventoryReservations()
                ->where('status', InventoryReservationStatus::Active->value)
                ->orderBy('product_variant_id')
                ->lockForUpdate()
                ->get();

            if ($reservations->isEmpty()) {
                return;
            }

            $inventory = InventoryItem::lockForVariants($reservations->pluck('product_variant_id')->all());
            $movements = [];
            foreach ($reservations as $reservation) {
                $inventoryItem = $inventory->get($reservation->product_variant_id);

                if ($inventoryItem === null
                    || $inventoryItem->on_hand < $reservation->quantity
                    || $inventoryItem->reserved < $reservation->quantity) {
                    throw new InsufficientStock(
                        $reservation->variant()->withTrashed()->firstOrFail(['public_id'])->public_id,
                        $reservation->quantity,
                        $inventoryItem?->availableQuantity() ?? 0,
                    );
                }

                $inventoryItem->on_hand -= $reservation->quantity;
                $inventoryItem->reserved -= $reservation->quantity;
                $inventoryItem->save();

                $movements[] = [
                    'public_id' => (string) Str::ulid(),
                    'product_variant_id' => $reservation->product_variant_id,
                    'type' => InventoryMovementType::Sale,
                    'on_hand_delta' => -$reservation->quantity,
                    'reserved_delta' => -$reservation->quantity,
                    'balance_on_hand' => $inventoryItem->on_hand,
                    'balance_reserved' => $inventoryItem->reserved,
                    'idempotency_key' => hash('sha256', "commit:{$reservation->idempotency_key}"),
                    'reference_type' => 'order',
                    'reference_id' => $lockedOrder->public_id,
                ];
            }

            InventoryMovement::query()->fillAndInsert($movements);
            InventoryReservation::query()
                ->whereKey($reservations->modelKeys())
                ->update([
                    'status' => InventoryReservationStatus::Committed,
                    'committed_at' => now(),
                ]);
        }, attempts: 3);
    }
}
