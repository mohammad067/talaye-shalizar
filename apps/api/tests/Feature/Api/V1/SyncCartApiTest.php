<?php

namespace Tests\Feature\Api\V1;

use App\Enums\CartStatus;
use App\Enums\ProductStatus;
use App\Models\Cart;
use App\Models\CartItem;
use App\Models\ProductVariant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

class SyncCartApiTest extends TestCase
{
    use RefreshDatabase;

    private const URL = '/api/v1/carts/sync';

    private function item(int $quantity = 1, int $available = 10): array
    {
        $variant = ProductVariant::factory()->create(['price_rials' => 100000]);
        $variant->inventoryItem()->create(['on_hand' => $available + 2, 'reserved' => 2]);

        return ['variantId' => $variant->public_id, 'quantity' => $quantity];
    }

    public function test_create_replace_repeat_and_clear_in_one_request_each(): void
    {
        $first = $this->item();
        $second = $this->item(2);
        $created = $this->putJson(self::URL, ['items' => [$first, $second], 'subtotalRials' => 1])
            ->assertCreated()->assertJsonPath('data.subtotalRials', 300000);
        $cartId = $created->json('data.id');
        $token = $created->json('meta.cartToken');
        $this->assertSame(hash('sha256', $token), Cart::sole()->access_token_hash);
        $headers = ['X-Cart-Token' => $token];
        $first['quantity'] = 3;
        $items = [$first, $this->item(4)];
        for ($attempt = 0; $attempt < 2; $attempt++) {
            $this->putJson(self::URL, compact('cartId', 'items'), $headers)
                ->assertOk()->assertJsonPath('data.id', $cartId)
                ->assertJsonMissingPath('meta.cartToken')
                ->assertJsonCount(2, 'data.items')->assertJsonPath('data.itemCount', 7)
                ->assertJsonPath('data.subtotalRials', 700000)
                ->assertJsonMissing(['variantId' => $second['variantId']]);
        }
        $this->assertDatabaseCount(Cart::class, 1);
        $this->assertDatabaseCount(CartItem::class, 2);
        $this->putJson(self::URL, ['cartId' => $cartId, 'items' => []], $headers)
            ->assertOk()->assertJsonPath('data.itemCount', 0);
        $this->assertDatabaseCount(CartItem::class, 0);
    }

    public function test_invalid_stock_rolls_back_creation_and_preserves_existing_items_and_abandonment(): void
    {
        $item = $this->item();
        $invalid = $this->item(3, 2);
        $this->putJson(self::URL, ['items' => [$item, $invalid]])
            ->assertConflict()->assertJsonPath('error.details.availableQuantity', 2);
        $this->assertDatabaseCount(Cart::class, 0);
        $cart = Cart::factory()->abandoned()->create(['access_token_hash' => hash('sha256', 'secret')]);
        $original = CartItem::factory()->create(['cart_id' => $cart->id, 'quantity' => 5]);
        $headers = ['X-Cart-Token' => 'secret'];
        $this->putJson(self::URL, ['cartId' => $cart->public_id, 'items' => [$item, $invalid]], $headers)
            ->assertConflict()->assertJsonPath('error.code', 'INSUFFICIENT_STOCK');
        $this->assertSame(CartStatus::Abandoned, $cart->fresh()->status);
        $this->assertSame($original->id, CartItem::sole()->id);
        $this->assertSame(5, $original->fresh()->quantity);
        $this->putJson(self::URL, ['cartId' => $cart->public_id, 'items' => [$item]], $headers)
            ->assertOk()->assertJsonPath('data.status', 'active');
        $this->assertNotNull($cart->fresh()->recovered_at);
        $this->assertSame([2, 2], DB::table('inventory_items')->pluck('reserved')->all());
    }

    public function test_wrong_credentials_and_late_writes_cannot_replace_an_ordered_cart(): void
    {
        $cart = Cart::factory()->create(['access_token_hash' => hash('sha256', 'secret')]);
        $payload = ['cartId' => $cart->public_id, 'items' => [$this->item()]];
        $this->putJson(self::URL, $payload)->assertNotFound();
        $this->putJson(self::URL, $payload, ['X-Cart-Token' => 'wrong'])->assertNotFound();
        $cart->update(['status' => CartStatus::Converted]);
        $this->putJson(self::URL, $payload, ['X-Cart-Token' => 'secret'])->assertConflict();
        $this->assertDatabaseCount(Cart::class, 1);
        $this->assertDatabaseCount(CartItem::class, 0);
    }

    public function test_expired_cart_is_replaced_with_fresh_credentials_and_empty_guest_sync_is_free(): void
    {
        $this->putJson(self::URL, ['items' => []])->assertOk()->assertJsonPath('data', null);
        $this->assertDatabaseCount(Cart::class, 0);
        $cart = Cart::factory()->create(['expires_at' => now()->subDay(), 'access_token_hash' => hash('sha256', 'old')]);
        $response = $this->putJson(self::URL, ['cartId' => $cart->public_id, 'items' => [$this->item()]], ['X-Cart-Token' => 'old'])
            ->assertCreated()->assertJsonPath('data.itemCount', 1);
        $this->assertNotSame($cart->public_id, $response->json('data.id'));
        $this->assertIsString($response->json('meta.cartToken'));
        $this->assertSame(0, $cart->items()->count());
    }

    public function test_rejects_malformed_duplicate_unpublished_and_unknown_items(): void
    {
        $item = $this->item();
        $this->putJson(self::URL, [])->assertUnprocessable();
        foreach ([[$item, $item], [null], array_fill(0, 51, $item), [['variantId' => 'bad', 'quantity' => 1]]] as $items) {
            $this->putJson(self::URL, compact('items'))->assertUnprocessable();
        }
        foreach ([0, -1, 100, '2', 1.5, true] as $quantity) {
            $this->putJson(self::URL, ['items' => [['quantity' => $quantity] + $item]])->assertUnprocessable();
        }
        $this->putJson(self::URL, ['items' => [['variantId' => (string) Str::ulid()] + $item]])->assertNotFound();
        $variant = ProductVariant::sole();
        $variant->product->update(['published_at' => now()->addDay()]);
        $this->putJson(self::URL, ['items' => [$item]])->assertNotFound();
        $variant->product->update(['published_at' => now()->subDay()]);
        $variant->update(['status' => ProductStatus::Archived]);
        $this->putJson(self::URL, ['items' => [$item]])->assertNotFound();
        $this->assertDatabaseCount(Cart::class, 0);
    }

    public function test_fifty_items_need_no_more_queries_than_one(): void
    {
        $items = array_map(fn () => $this->item(), range(1, 50));
        $counts = [];
        foreach ([1, 50] as $size) {
            DB::flushQueryLog();
            DB::enableQueryLog();
            $response = $this->putJson(self::URL, ['items' => array_slice($items, 0, $size)]);
            $counts[] = count(DB::getQueryLog());
            DB::disableQueryLog();
            $response->assertCreated()->assertJsonCount($size, 'data.items');
        }
        $this->assertLessThanOrEqual($counts[0], $counts[1]);
        $this->assertLessThanOrEqual(7, $counts[1]);
    }

    public function test_each_cart_item_keeps_its_own_first_image_after_sync_and_reload(): void
    {
        $items = [$this->item(), $this->item()];
        $expected = [];
        foreach (ProductVariant::with('product')->get() as $variant) {
            foreach ([2, 1] as $position) {
                $path = "https://example.test/{$variant->public_id}/{$position}.jpg";
                $variant->product->images()->create(['disk' => 'public', 'path' => $path, 'position' => $position]);
            }
            $expected[$variant->public_id] = $path;
        }

        $created = $this->putJson(self::URL, compact('items'))->assertCreated();
        $reloaded = $this->getJson('/api/v1/carts/'.$created->json('data.id'), [
            'X-Cart-Token' => $created->json('meta.cartToken'),
        ])->assertOk();
        foreach ([$created, $reloaded] as $response) {
            $this->assertEquals($expected, collect($response->json('data.items'))->pluck('product.image.url', 'variantId')->all());
        }
    }
}
