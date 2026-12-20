<?php

namespace App\Http\Requests\Api\V1;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ListProductsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'search' => ['sometimes', 'string', 'max:100'],
            'category' => ['sometimes', 'string', 'max:255'],
            'province' => ['sometimes', 'string', 'max:100'],
            'variety' => ['sometimes', 'string', 'max:100'],
            'featured' => ['sometimes', 'boolean'],
            'sort' => ['sometimes', Rule::in(['newest', 'price_asc', 'price_desc', 'rating', 'name'])],
            'page' => ['sometimes', 'integer', 'min:1', 'max:1000000', 'prohibits:cursor'],
            'cursor' => ['sometimes', 'string', 'max:2048'],
            'facets' => ['sometimes', 'boolean'],
            'in_stock' => ['sometimes', 'boolean'],
            'discounted' => ['sometimes', 'boolean'],
            'weight_grams' => ['sometimes', 'integer', 'min:1', 'max:4294967295'],
            'max_price_rials' => ['sometimes', 'integer', 'min:0', 'max:9007199254740991'],
            'ids' => ['sometimes', 'array', 'list', 'min:1', 'max:50'],
            'ids.*' => ['required', 'ulid', 'distinct'],
            'related_to' => ['sometimes', 'string', 'max:255'],
            'limit' => ['sometimes', 'integer', 'min:1', 'max:50'],
        ];
    }
}
