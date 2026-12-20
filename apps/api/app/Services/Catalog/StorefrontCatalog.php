<?php

namespace App\Services\Catalog;

use App\Enums\ProductStatus;
use App\Models\Product;
use App\Models\ProductVariant;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\DB;

final class StorefrontCatalog
{
    private const AVAILABLE = '(product_variants.tracks_stock = 0 OR product_variants.allows_backorder = 1 OR stock.on_hand > stock.reserved)';

    private function published(): Builder
    {
        return Product::query()
            ->where('products.status', ProductStatus::Active->value)
            ->where('products.published_at', '<=', now());
    }

    /** @param array<string, mixed> $filters */
    public function products(array $filters = []): Builder
    {
        $query = $this->published()->with($this->variants($filters));
        foreach (['variety' => 'rice_variety', 'province' => 'origin_province', 'featured' => 'is_featured'] as $key => $column) {
            if (isset($filters[$key])) {
                $query->where($column, $filters[$key]);
            }
        }
        if (isset($filters['category'])) {
            $query->whereHas('category', fn (Builder $category) => $category
                ->where('slug', $filters['category'])->where('is_active', true));
        }
        if (isset($filters['ids'])) {
            $query->whereIn('products.public_id', $filters['ids']);
        }
        if (isset($filters['related_to'])) {
            $slug = $filters['related_to'];
            $query->where('products.slug', '<>', $slug)
                ->where('origin_province', $this->published()->select('origin_province')->where('slug', $slug));
        }
        if (isset($filters['search'])) {
            $this->search($query, $filters['search']);
        }

        return $this->orderProducts($query, $filters)->orderByDesc('id');
    }

    private function orderProducts(Builder $query, array $filters): Builder
    {
        $sort = $filters['sort'] ?? 'newest';
        if (in_array($sort, ['price_asc', 'price_desc'], true)) {
            // Match the card's lowest purchasable package, falling back to the
            // lowest listed price only if every matching package is sold out.
            $prices = ProductVariant::query()->select('product_variants.product_id')
                ->selectRaw('COALESCE(MIN(CASE WHEN '.self::AVAILABLE.' THEN price_rials END), MIN(price_rials)) AS minimum_price')
                ->groupBy('product_variants.product_id');
            $this->matchVariants($prices, $filters, true);

            return $query->joinSub($prices, 'prices', 'prices.product_id', '=', 'products.id')
                ->select('products.*', 'prices.minimum_price')
                ->orderBy('minimum_price', $sort === 'price_asc' ? 'asc' : 'desc');
        }

        $query->whereHas('variants', fn (Builder $variants) => $this->matchVariants($variants, $filters));

        return match ($sort) {
            'rating' => $this->orderByRating($query),
            'name' => $query->orderBy('name'),
            default => $query->orderByDesc('published_at'),
        };
    }

    private function orderByRating(Builder $query): Builder
    {
        $grammar = $query->getQuery()->getGrammar();
        $query->select('products.*');
        foreach (['rating', 'reviews_count'] as $key) {
            $value = $grammar->wrap("products.metadata->{$key}");
            $query->selectRaw("CAST(COALESCE({$value}, 0) AS DECIMAL(15, 4)) AS sort_{$key}")
                ->orderByDesc("sort_{$key}");
        }

        return $query;
    }

    /** The same constraints apply to qualification, sort price and displayed offers. */
    private function matchVariants(Builder|HasMany $variants, array $filters, bool $loadStock = false): void
    {
        $variants->where('product_variants.status', ProductStatus::Active->value);
        if ($loadStock || ! empty($filters['in_stock'])) {
            $variants->leftJoin('inventory_items as stock', 'stock.product_variant_id', '=', 'product_variants.id');
        }
        if (! empty($filters['in_stock'])) {
            $variants->whereRaw(self::AVAILABLE);
        }
        if (! empty($filters['discounted'])) {
            $variants->whereColumn('compare_at_price_rials', '>', 'price_rials');
        }
        if (isset($filters['weight_grams'])) {
            $variants->where('weight_grams', $filters['weight_grams']);
        }
        if (isset($filters['max_price_rials'])) {
            $variants->where('price_rials', '<=', $filters['max_price_rials']);
        }
    }

    public function variants(array $filters = []): array
    {
        return ['variants' => function (HasMany $variants) use ($filters): void {
            $this->matchVariants($variants, $filters, true);
            $variants->select(['product_variants.*', 'stock.on_hand', 'stock.reserved'])
                ->reorder('product_variants.position')->orderBy('product_variants.id');
        }];
    }

    /** Options cover the whole published catalog, even on an empty result page. */
    public function facets(): array
    {
        $groups = $this->published()
            ->join('product_variants as packages', 'packages.product_id', '=', 'products.id')
            ->whereNull('packages.deleted_at')
            ->where('packages.status', ProductStatus::Active->value)
            ->groupBy('rice_variety', 'origin_province', 'packages.weight_grams')
            ->toBase()->get([
                'rice_variety', 'origin_province', 'packages.weight_grams',
                DB::raw('MAX(packages.price_rials) as maximum'),
            ]);
        $options = fn (string $key): array => $groups->pluck($key)->filter()->unique()->sort()->values()->all();

        return [
            'varieties' => $options('rice_variety'),
            'provinces' => $options('origin_province'),
            'weights' => array_map('intval', $options('weight_grams')),
            'maxPriceRials' => (int) $groups->max('maximum'),
        ];
    }

    private function search(Builder $products, string $search): void
    {
        $text = strtr($search, ['ي' => 'ی', 'ك' => 'ک', 'ى' => 'ی', '‌' => ' ']);
        foreach (preg_split('/\s+/u', trim($text), 6, PREG_SPLIT_NO_EMPTY) as $term) {
            $like = '%'.strtr($term, ['!' => '!!', '%' => '!%', '_' => '!_']).'%';
            $products->where(function (Builder $query) use ($like): void {
                foreach (['name', 'rice_variety', 'origin_province', 'origin_city', 'short_description', 'description'] as $column) {
                    $query->orWhereRaw("REPLACE(REPLACE(REPLACE(products.{$column}, 'ي', 'ی'), 'ك', 'ک'), 'ى', 'ی') LIKE ? ESCAPE '!'", [$like]);
                }
            });
        }
    }
}
