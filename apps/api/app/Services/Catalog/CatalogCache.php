<?php

namespace App\Services\Catalog;

use App\Http\Resources\Api\V1\ProductImageResource;
use App\Http\Resources\Api\V1\ProductResource;
use App\Models\Product;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

final class CatalogCache
{
    private const REVISION = 'catalog:revision';

    // In production the default cache is the shared MySQL store. A write during
    // a Redis outage must obsolete entries on both sides of the failover.
    public static function invalidate(): void
    {
        Cache::forever(self::REVISION, (string) Str::uuid());
    }

    /** @param Collection<int, Product> $products */
    public function resources(Collection $products): array
    {
        if ($products->isEmpty()) {
            return [];
        }

        $revision = Cache::rememberForever(self::REVISION, fn () => (string) Str::uuid());
        $keys = [];
        foreach ($products as $product) {
            // A concurrent edit can commit between the listing query and this read.
            $selection = [$product->category_id, $product->variants->modelKeys()];
            $keys[$product->id] = "catalog:v2:{$revision}:{$product->public_id}:".hash('xxh128', serialize($selection));
        }

        $store = Cache::store(config('cache.storefront'));
        $ttl = config('cache.catalog_ttl');
        $hits = $ttl > 0 ? $store->many(array_values($keys)) : [];
        $missing = $products->reject(fn (Product $product) => isset($hits[$keys[$product->id]]));
        $fresh = [];

        if ($missing->isNotEmpty()) {
            $missing->load(['category:id,public_id,name,slug', 'images']);
            foreach ($missing as $product) {
                $byVariant = $product->images->groupBy('product_variant_id');
                $images = [];
                foreach ($product->variants as $variant) {
                    $images[$variant->public_id] = ProductImageResource::collection($byVariant->get($variant->id, []))->resolve();
                }

                $fresh[$keys[$product->id]] = [
                    'category' => $product->category?->only(['public_id', 'name', 'slug']),
                    'images' => ProductImageResource::collection($product->images->whereNull('product_variant_id')->values())->resolve(),
                    'variantImages' => $images,
                ];
            }

            if ($ttl > 0) {
                $store->putMany($fresh, $ttl);
            }
        }

        $resources = [];
        foreach ($products as $product) {
            $key = $keys[$product->id];
            $resources[$product->id] = new ProductResource($product, $hits[$key] ?? $fresh[$key]);
        }

        return $resources;
    }
}
