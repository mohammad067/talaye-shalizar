<?php

namespace App\Http\Requests\Api\V1;

use App\Support\IranianMobile;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class PlaceGuestOrderRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            '_idempotency_key' => ['required', 'string', 'min:32', 'max:255'],
            'cartId' => ['required_without:items', 'string', 'ulid'],
            ...SyncCartRequest::itemRules(checkout: true),
            'customer' => ['required', 'array:name,phone,email'],
            'customer.name' => ['required', 'string', 'max:255'],
            'customer.phone' => ['required', 'string', 'regex:/^\+989\d{9}$/'],
            'customer.email' => ['nullable', 'email:rfc', 'max:255'],
            'shippingAddress' => ['required', 'array:province,city,postalCode,addressLine'],
            'shippingAddress.province' => ['required', 'string', 'max:100'],
            'shippingAddress.city' => ['required', 'string', 'max:100'],
            'shippingAddress.postalCode' => ['nullable', 'string', 'regex:/^\d{10}$/'],
            'shippingAddress.addressLine' => ['required', 'string', 'max:1000'],
            'shippingMethod' => [
                'required',
                'string',
                Rule::in(array_keys(config('commerce.checkout.shipping_methods'))),
            ],
            'customerNote' => ['nullable', 'string', 'max:1000'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            '_idempotency_key.required' => 'هدر X-Idempotency-Key الزامی است.',
            'cartId.required_without' => 'شناسه سبد خرید الزامی است.',
            'customer.name.required' => 'نام تحویل‌گیرنده الزامی است.',
            'customer.phone.regex' => 'شماره موبایل معتبر ایرانی وارد کنید.',
            'shippingAddress.addressLine.required' => 'نشانی تحویل الزامی است.',
        ];
    }

    protected function prepareForValidation(): void
    {
        $phone = data_get($this->all(), 'customer.phone');
        $postalCode = data_get($this->all(), 'shippingAddress.postalCode');

        $this->merge([
            '_idempotency_key' => $this->header('X-Idempotency-Key'),
            'customer' => array_replace((array) $this->input('customer', []), [
                'phone' => is_string($phone) ? IranianMobile::international($phone) : null,
            ]),
            'shippingAddress' => array_replace((array) $this->input('shippingAddress', []), [
                'postalCode' => is_string($postalCode) ? IranianMobile::digits($postalCode) : $postalCode,
            ]),
        ]);
    }
}
