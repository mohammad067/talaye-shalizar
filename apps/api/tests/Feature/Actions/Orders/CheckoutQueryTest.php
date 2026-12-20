<?php

namespace Tests\Feature\Actions\Orders;

use App\Actions\Inventory\CommitInventoryForOrder;
use App\Actions\Inventory\ReleaseInventoryForOrder;
use App\Actions\Orders\PlaceGuestOrder;
use App\Enums\InventoryReservationStatus;
use App\Models\InventoryItem;
use App\Models\InventoryMovement;
use App\Models\ProductVariant;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\AssertsQueryBudget;
use Tests\TestCase;

class CheckoutQueryTest extends TestCase
{
    use AssertsQueryBudget, RefreshDatabase;

    public function test_only_stock_writes_scale_with_the_number_of_items(): void
    {
        $user = User::factory()->create(['phone' => '09121234567']);

        foreach ([1, 10, 50] as $size) {
            $variants = ProductVariant::factory()->count($size)->create();
            $items = [];
            foreach ($variants as $variant) {
                $variant->inventoryItem()->create(['on_hand' => 10, 'reserved' => 1]);
                $items[] = ['variantId' => $variant->public_id, 'quantity' => 2];
            }

            $cart = $this->putJson('/api/v1/carts/sync', compact('items'))->assertCreated();
            // Each tracked variant requires one conditional stock update.
            $result = $this->withinQueryBudget(21 + $size, fn () => app(PlaceGuestOrder::class)->handle(
                $cart->json('data.id'),
                $cart->json('meta.cartToken'),
                str_repeat('k', 32),
                $user,
                [
                    'shippingAddress' => ['province' => 'گیلان', 'city' => 'رشت', 'addressLine' => 'نشانی آزمایشی'],
                    'shippingMethod' => 'standard',
                    'customer' => ['name' => 'مشتری', 'phone' => '+989121234567'],
                ],
            ), maxReads: 13);

            $order = $result->order;
            $this->assertCount($size, $order->items);
            $this->assertFalse($order->relationLoaded('payments'));
            $this->assertSame($size, $order->inventoryReservations()->count());
            $movements = InventoryMovement::query()->where('reference_id', $order->public_id);
            $this->assertSame($size, (clone $movements)->where('balance_reserved', 3)->count());

            $commit = $size === 50;
            if ($commit) {
                $this->withinQueryBudget(5 + $size, fn () => app(CommitInventoryForOrder::class)->handle($order), maxReads: 3);
            } else {
                $this->withinQueryBudget(5 + $size, fn () => app(ReleaseInventoryForOrder::class)->handle($order), maxReads: 3);
            }

            $this->assertSame($size, InventoryItem::query()->whereIn('product_variant_id', $variants->modelKeys())
                ->where('reserved', 1)->where('on_hand', $commit ? 8 : 10)->count());
            $status = $commit ? InventoryReservationStatus::Committed : InventoryReservationStatus::Released;
            $this->assertSame($size, $order->inventoryReservations()->where('status', $status)->count());
            $this->assertSame(2 * $size, $movements->distinct()->count('public_id'));
            if (! $commit) {
                $this->assertSame($status->value, $movements->where('reserved_delta', -2)->firstOrFail()->metadata['final_status']);
            }
        }
    }
}
