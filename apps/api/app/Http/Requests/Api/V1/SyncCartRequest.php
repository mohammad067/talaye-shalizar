<?php

namespace App\Http\Requests\Api\V1;

use Illuminate\Foundation\Http\FormRequest;

class SyncCartRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'cartId' => ['sometimes', 'required', 'string', 'ulid'],
            ...self::itemRules(),
        ];
    }

    public static function itemRules(bool $checkout = false): array
    {
        return [
            'items' => $checkout
                ? ['sometimes', 'required', 'array', 'list', 'min:1', 'max:50']
                : ['present', 'array', 'list', 'max:50'],
            'items.*' => ['required', 'array:variantId,quantity'],
            'items.*.variantId' => ['required', 'string', 'ulid', 'uppercase', 'distinct:strict'],
            'items.*.quantity' => ['required', 'integer:strict', 'min:1', 'max:99'],
        ];
    }
}
