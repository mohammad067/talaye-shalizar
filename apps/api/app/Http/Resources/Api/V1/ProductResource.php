<?php

namespace App\Http\Resources\Api\V1;

use App\Models\Product;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class ProductResource extends JsonResource
{
    public function __construct(Product $product, private readonly array $presentation)
    {
        parent::__construct($product);
    }

    public function toArray(Request $request): array
    {
        $variants = [];
        foreach ($this->variants as $variant) {
            $variants[] = [
                ...ProductVariantResource::make($variant)->resolve($request),
                'images' => $this->presentation['variantImages'][$variant->public_id] ?? [],
            ];
        }

        $category = $this->presentation['category'];

        return [
            'id' => $this->public_id,
            'slug' => $this->slug,
            'name' => $this->name,
            'summary' => $this->short_description,
            'description' => $this->description,
            'origin' => [
                'province' => $this->origin_province,
                'city' => $this->origin_city,
            ],
            'variety' => $this->rice_variety,
            'harvestYear' => $this->harvest_year,
            'featured' => $this->is_featured,
            'rating' => (float) data_get($this->metadata, 'rating', 0),
            'reviewsCount' => (int) data_get($this->metadata, 'reviews_count', 0),
            'aromaScore' => (float) data_get($this->metadata, 'aroma_score', 0),
            'lengthScore' => (float) data_get($this->metadata, 'length_score', 0),
            'category' => $category === null ? null : [
                'id' => $category['public_id'],
                'slug' => $category['slug'],
                'name' => $category['name'],
            ],
            'images' => $this->presentation['images'],
            'variants' => $variants,
            'publishedAt' => $this->published_at?->toIso8601String(),
        ];
    }
}
