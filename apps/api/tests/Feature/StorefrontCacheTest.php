<?php

namespace Tests\Feature;

use App\Jobs\AggregateAnalyticsJob;
use App\Jobs\PruneAnalyticsJob;
use App\Models\InventoryItem;
use App\Models\Product;
use App\Models\ProductImage;
use App\Models\ProductVariant;
use App\Services\Analytics\AnalyticsReportService;
use Illuminate\Cache\Events\CacheFailedOver;
use Illuminate\Cache\RateLimiter;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Queue\Events\QueueFailedOver;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class StorefrontCacheTest extends TestCase
{
    use RefreshDatabase;

    public function test_list_and_detail_share_images_but_never_cache_prices_or_reservations(): void
    {
        $product = Product::factory()->create();
        $variant = ProductVariant::factory()->for($product)->create(['price_rials' => 999_000]);
        $inventory = InventoryItem::create([
            'product_variant_id' => $variant->id, 'on_hand' => 4, 'reserved' => 1,
        ]);
        ProductImage::create([
            'product_id' => $product->id, 'product_variant_id' => $variant->id,
            'disk' => 'public', 'path' => 'https://example.com/rice.jpg', 'alt_text' => 'rice',
        ]);

        $list = '/api/v1/products?limit=50';
        $detail = "/api/v1/products/{$product->slug}";
        $this->getJson($list)->assertOk()
            ->assertJsonPath('data.0.variants.0.availableQuantity', 3)
            ->assertJsonPath('data.0.variants.0.priceRials', 999_000);

        // Query builder updates bypass model observers, just like reservations.
        $variant->newQuery()->whereKey($variant)->update(['price_rials' => 812_000]);
        $inventory->increment('reserved', 3);

        foreach ([$detail => 'data', $list => 'data.0'] as $url => $path) {
            DB::flushQueryLog();
            DB::enableQueryLog();
            $this->getJson($url)->assertOk()
                ->assertJsonPath("{$path}.variants.0.priceRials", 812_000)
                ->assertJsonPath("{$path}.variants.0.availableQuantity", 0)
                ->assertJsonPath("{$path}.variants.0.inStock", false)
                ->assertJsonPath("{$path}.variants.0.images.0.altText", 'rice')
                ->assertJsonMissingPath("{$path}.variants.0.costPriceRials");
            DB::disableQueryLog();
            $queries = implode("\n", array_column(DB::getQueryLog(), 'query'));
            $this->assertStringNotContainsString('product_images', $queries);
            $this->assertStringNotContainsString('categories', $queries);
            $this->assertStringContainsString('inventory_items', $queries);
        }
    }

    public function test_catalog_edits_invalidate_only_after_commit_and_deletes_remove_images(): void
    {
        $product = Product::factory()->create();
        ProductVariant::factory()->for($product)->create();
        $image = $product->images()->create(['disk' => 'public', 'path' => 'https://example.com/old.jpg']);
        $url = '/api/v1/products';
        $this->getJson($url)->assertOk()->assertJsonCount(1, 'data.0.images');
        $revision = Cache::get('catalog:revision');

        DB::beginTransaction();
        $product->category->update(['name' => 'rolled back']);
        $this->assertSame($revision, Cache::get('catalog:revision'));
        DB::rollBack();
        $this->assertSame($revision, Cache::get('catalog:revision'));

        DB::transaction(fn () => $product->category->update(['name' => 'new category']));
        $this->assertNotSame($revision, Cache::get('catalog:revision'));
        $this->getJson($url)->assertOk()->assertJsonPath('data.0.category.name', 'new category');
        $image->update(['alt_text' => 'updated']);
        $this->getJson($url)->assertOk()->assertJsonPath('data.0.images.0.altText', 'updated');
        $image->delete();
        $this->getJson($url)->assertOk()->assertJsonCount(0, 'data.0.images');
    }

    public function test_dashboard_reuses_a_report_only_for_its_period_and_ttl(): void
    {
        $this->freezeTime();
        config(['cache.report_ttl' => 30]);
        $reports = app(AnalyticsReportService::class);
        $first = $reports->dashboard(7);
        DB::flushQueryLog();
        DB::enableQueryLog();
        $this->assertSame($first, $reports->dashboard(7));
        $this->assertEmpty(DB::getQueryLog());
        $this->assertSame(14, $reports->dashboard(14)['days']);
        $this->assertNotEmpty(DB::getQueryLog());
        $this->travel(31)->seconds();
        DB::flushQueryLog();
        $reports->dashboard(7);
        $this->assertNotEmpty(DB::getQueryLog());
        DB::disableQueryLog();
    }

    public function test_unavailable_redis_falls_back_to_database_for_cache_limits_and_queue(): void
    {
        // Never connect to the developer's running instance, including during CI.
        foreach (['default', 'cache', 'throttle'] as $connection) {
            config(["database.redis.{$connection}" => [
                'host' => '127.0.0.1', 'port' => 1, 'timeout' => 0.1, 'max_retries' => 0,
            ]]);
        }
        config(['cache.storefront' => 'storefront']);
        Event::fake([CacheFailedOver::class, QueueFailedOver::class]);

        $product = Product::factory()->create();
        ProductVariant::factory()->for($product)->create();
        $this->getJson('/api/v1/products')->assertOk()->assertJsonPath('data.0.id', $product->public_id);
        $this->getJson('/api/v1/products')->assertOk()->assertJsonPath('data.0.id', $product->public_id);
        $this->assertTrue(DB::table('cache')->where('key', 'like', '%catalog:v2:%')->exists());

        $limiter = new RateLimiter(Cache::store('shared-limits'));
        $limiter->hit('outage', 60);
        $limiter->hit('outage', 60);
        $this->assertTrue($limiter->tooManyAttempts('outage', 2));
        $this->assertEquals(2, Cache::store('database')->get('outage'));

        Queue::connection('storefront')->pushOn('probe', new AggregateAnalyticsJob);
        $this->assertDatabaseCount('jobs', 1);
        $this->assertDatabaseHas('jobs', ['queue' => 'probe']);
        Event::assertDispatched(CacheFailedOver::class, fn ($event) => $event->storeName === 'redis');
        Event::assertDispatched(CacheFailedOver::class, fn ($event) => $event->storeName === 'throttle');
        Event::assertDispatched(QueueFailedOver::class, fn ($event) => $event->connectionName === 'redis');
    }

    public function test_retry_window_exceeds_the_longest_maintenance_job(): void
    {
        foreach (['redis', 'database'] as $connection) {
            $this->assertGreaterThan((new PruneAnalyticsJob)->timeout, config("queue.connections.{$connection}.retry_after"));
        }
    }
}
