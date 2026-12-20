<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\ProductStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\ListProductsRequest;
use App\Http\Resources\Api\V1\ProductResource;
use App\Models\Product;
use App\Services\Catalog\CatalogCache;
use App\Services\Catalog\StorefrontCatalog;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class ProductController extends Controller
{
    public function __construct(
        private readonly CatalogCache $cache,
        private readonly StorefrontCatalog $catalog,
    ) {}

    public function index(ListProductsRequest $request): AnonymousResourceCollection
    {
        $filters = $request->validated();
        $query = $this->catalog->products($filters);
        $limit = (int) ($filters['limit'] ?? 12);
        // Keep cursor links for API consumers. Numbered pages carry total counts.
        $products = isset($filters['page'])
            ? $query->paginate($limit, page: (int) $filters['page'])
            : $query->cursorPaginate($limit);
        $products->withQueryString();
        $resources = $this->cache->resources($products->getCollection());
        $products->through(fn (Product $product) => $resources[$product->id]);

        $response = ProductResource::collection($products);
        if ($request->boolean('facets')) {
            $response->additional(['facets' => $this->catalog->facets()]);
        }

        return $response;
    }

    public function home(): AnonymousResourceCollection
    {
        $groups = [];
        foreach ([
            'selected' => ['sort' => 'rating', 'in_stock' => true],
            'sale' => ['discounted' => true, 'in_stock' => true],
            'gilan' => ['province' => 'گیلان', 'in_stock' => true],
            'mazandaran' => ['province' => 'مازندران'],
        ] as $key => $filters) {
            $groups[$key] = $this->catalog->products($filters)->limit(4)->pluck('products.public_id')->all();
        }

        // Load shared products, stock and images once for all four rails.
        $ids = array_unique(array_merge(...array_values($groups)));
        $products = $this->catalog->products(['ids' => $ids])->get();

        return ProductResource::collection(array_values($this->cache->resources($products)))
            ->additional(['groups' => $groups]);
    }

    public function show(Product $product): ProductResource
    {
        abort_unless($product->status === ProductStatus::Active && $product->published_at?->isPast(), 404);

        $product->load($this->catalog->variants());
        abort_if($product->variants->isEmpty(), 404);

        return $this->cache->resources(new Collection([$product]))[$product->id];
    }
}
