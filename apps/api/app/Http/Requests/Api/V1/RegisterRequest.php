<?php

namespace App\Http\Requests\Api\V1;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class RegisterRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'phone' => ['required', 'string', 'regex:/^09\d{9}$/', Rule::unique('users', 'phone')],
            'password' => ['required', 'string', 'min:8', 'max:255', 'confirmed'],
        ];
    }

    public function messages(): array
    {
        return [
            'phone.regex' => 'شمارهٔ موبایل را کامل وارد کنید.',
            'phone.unique' => 'این شماره قبلاً ثبت شده است. وارد حساب شوید یا رمزتان را بازیابی کنید.',
            'name.required' => 'نام و نام خانوادگی را وارد کنید.',
            'password.confirmed' => 'رمز عبور با تکرار آن یکسان نیست.',
            'password.min' => 'رمز عبور باید حداقل ۸ نویسه داشته باشد.',
        ];
    }
}
