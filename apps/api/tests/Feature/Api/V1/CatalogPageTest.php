<?php

namespace Tests\Feature\Api\V1;

use App\Models\Product;
use App\Models\ProductVariant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CatalogPageTest extends TestCase
{
    use RefreshDatabase;

    private function offer(Product $product, int $grams, int $price, int $stock, array $extra = []): ProductVariant
    {
        $variant = ProductVariant::factory()->for($product)->create([
            'weight_grams' => $grams, 'price_rials' => $price, ...$extra,
        ]);
        $variant->inventoryItem()->create(['on_hand' => $stock, 'reserved' => 0]);

        return $variant;
    }

    public function test_paging_and_discovery_cover_more_than_fifty_published_products(): void
    {
        $first = Product::factory()->create([
            'name' => 'برنج دم‌سیاه کیاشهر', 'origin_province' => 'گیلان',
            'rice_variety' => 'دم‌سیاه', 'metadata' => ['rating' => 5],
            'published_at' => now()->subYear(),
        ]);
        $this->offer($first, 1250, 34000000, 7, ['compare_at_price_rials' => 36000000]);
        $products = Product::factory()->count(60)->create([
            'published_at' => now()->subMonth(), 'metadata' => ['rating' => 3],
            'origin_province' => 'مازندران', 'rice_variety' => 'طارم',
        ]);
        foreach ($products as $product) {
            $this->offer($product, 5000, 4300000, 1);
        }
        $this->offer(Product::factory()->draft()->create(), 1234, 80000000, 2);
        $seen = [];
        for ($i = 1; $i <= 6; $i++) {
            $response = $this->getJson("/api/v1/products?page={$i}&limit=12")
                ->assertOk()->assertJsonPath('meta.total', 61)->assertJsonPath('meta.last_page', 6);
            $seen = [...$seen, ...array_column($response->json('data'), 'id')];
        }
        $this->assertCount(61, array_unique($seen));
        $this->assertSame($first->public_id, end($seen));

        $this->getJson('/api/v1/products?page=1&facets=1&sort=rating')
            ->assertOk()->assertJsonPath('data.0.id', $first->public_id)
            ->assertJsonPath('facets.weights', [1250, 5000])
            ->assertJsonPath('facets.maxPriceRials', 34000000);

        foreach (['search' => 'گيلان كياشهر دم سیاه', 'weight_grams' => 1250, 'ids' => [$first->public_id]] as $key => $value) {
            $this->getJson('/api/v1/products?'.http_build_query(['page' => 1, $key => $value]))
                ->assertOk()->assertJsonPath('meta.total', 1)->assertJsonPath('data.0.id', $first->public_id);
        }
        $this->getJson('/api/v1/catalog/home')->assertOk()->assertJsonPath('groups.gilan', [$first->public_id])
            ->assertJsonPath('groups.sale', [$first->public_id])->assertJsonPath('groups.selected.0', $first->public_id)
            ->assertJsonCount(4, 'groups.mazandaran');
    }

    public function test_weight_price_and_stock_must_match_the_same_package(): void
    {
        $product = Product::factory()->create();
        $small = $this->offer($product, 500, 300000, 2);
        $small->inventoryItem->update(['reserved' => 2]);
        $large = $this->offer($product, 5000, 2500000, 6);
        $large->inventoryItem->update(['reserved' => 3]);
        $product->images()->create([
            'product_variant_id' => $small->id, 'disk' => 'public', 'path' => 'https://example.com/small.jpg',
        ]);

        $this->getJson('/api/v1/products?weight_grams=500&in_stock=1&page=1')->assertOk()->assertJsonCount(0, 'data');
        $this->getJson('/api/v1/products?max_price_rials=300000&in_stock=1&page=1')->assertOk()->assertJsonCount(0, 'data');
        $this->getJson('/api/v1/products?weight_grams=5000&in_stock=1&sort=price_asc&page=1')
            ->assertOk()->assertJsonCount(1, 'data.0.variants')
            ->assertJsonPath('data.0.variants.0.id', $large->public_id)
            ->assertJsonPath('data.0.variants.0.availableQuantity', 3)
            ->assertJsonPath('data.0.variants.0.priceRials', 2500000)
            ->assertJsonCount(0, 'data.0.images')
            ->assertJsonCount(0, 'data.0.variants.0.images');
        $this->getJson('/api/v1/products/'.$product->slug)->assertOk()
            ->assertJsonCount(2, 'data.variants')
            ->assertJsonPath('data.variants.0.inStock', false)
            ->assertJsonPath('data.variants.0.images.0.url', 'https://example.com/small.jpg');

        $other = Product::factory()->create();
        $this->offer($other, 1000, 1200000, 0, ['allows_backorder' => true]);
        $this->getJson('/api/v1/products?sort=price_asc&page=1')
            ->assertOk()->assertJsonPath('data.0.id', $other->public_id);
        $this->getJson('/api/v1/products?sort=price_desc&in_stock=1&page=1')
            ->assertOk()->assertJsonPath('data.0.id', $product->public_id)->assertJsonPath('meta.total', 2);
        $small->update(['tracks_stock' => false]);
        $this->getJson('/api/v1/products?weight_grams=500&in_stock=1')->assertOk()
            ->assertJsonPath('data.0.variants.0.availableQuantity', null)->assertJsonPath('data.0.variants.0.inStock', true);
    }

    public function test_search_wildcards_are_literals_and_invalid_parameters_are_rejected(): void
    {
        $this->offer(Product::factory()->create(), 1000, 1000000, 1);
        $this->getJson('/api/v1/products?page=1&search=%25')->assertOk()->assertJsonCount(0, 'data');
        $this->getJson('/api/v1/products?page=0&max_price_rials=-1&weight_grams=0&in_stock=text&ids[]=x')
            ->assertUnprocessable()->assertJsonValidationErrors(['page', 'max_price_rials', 'weight_grams', 'in_stock', 'ids.0']);
    }
}
