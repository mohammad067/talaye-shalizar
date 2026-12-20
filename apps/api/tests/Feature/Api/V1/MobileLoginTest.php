<?php

namespace Tests\Feature\Api\V1;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class MobileLoginTest extends TestCase
{
    use RefreshDatabase;

    public function test_international_phone_registers_once_and_session_works_across_formats(): void
    {
        $input = [
            'name' => 'آزمایش ورود موبایل',
            'phone' => "\u{200E}+۹۸ (۹۱۲) ۰۱۲-۳۴۵۶",
            'password' => 'local-test-password',
            'password_confirmation' => 'local-test-password',
        ];
        $response = $this->postJson('/api/v1/auth/register', $input)->assertCreated()
            ->assertJsonPath('data.phone', '09120123456');
        $this->assertDatabaseHas('users', ['phone' => '09120123456']);
        $headers = ['Authorization' => 'Bearer '.$response->json('meta.token')];
        $this->getJson('/api/v1/auth/me', $headers)->assertOk()->assertJsonPath('data.phone', '09120123456');
        $this->postJson('/api/v1/auth/logout', [], $headers)->assertNoContent();
        $this->getJson('/api/v1/auth/me', $headers)->assertUnauthorized();
        $this->postJson('/api/v1/auth/register', [...$input, 'phone' => '09120123456'])
            ->assertUnprocessable()->assertJsonValidationErrors('phone');
        $this->assertDatabaseCount('users', 1);
        $loggedIn = $this->postJson('/api/v1/auth/login', [
            'phone' => '٠٠٩٨ ٩١٢ ٠١٢ ٣٤٥٦', 'password' => $input['password'],
        ])->assertOk()->assertJsonPath('data.id', $response->json('data.id'));
        $this->assertNotNull(User::sole()->last_login_at);
        $this->postJson('/api/v1/account/addresses', [
            'recipientName' => 'گیرنده', 'phone' => '+98 912 012 3456',
            'province' => 'گیلان', 'city' => 'رشت', 'addressLine' => 'خیابان بهار',
        ], ['Authorization' => 'Bearer '.$loggedIn->json('meta.token')])
            ->assertCreated()->assertJsonPath('data.phone', '09120123456');
    }

    public function test_malformed_and_foreign_phones_are_rejected_without_writing_a_user(): void
    {
        foreach (['+9891201234567', '+449120123456', '0912a0123456', '+98912'] as $invalid) {
            $this->postJson('/api/v1/auth/register', [
                'name' => 'آزمون', 'phone' => $invalid,
                'password' => 'test-password', 'password_confirmation' => 'test-password',
            ])->assertUnprocessable()->assertJsonValidationErrors('phone');
        }
        $this->assertDatabaseCount('users', 0);
    }
}
