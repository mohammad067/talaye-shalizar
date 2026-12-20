<?php

namespace Tests\Feature\Api\V1;

use App\Models\Cart;
use App\Models\ProductVariant;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

class ApiRateLimitTest extends TestCase
{
    use RefreshDatabase;

    public function test_catalog_shares_a_budget_across_slugs_and_recovers_after_the_window(): void
    {
        config(['rate_limits.products' => 2]);
        $this->freezeTime();

        $this->getJson('/api/v1/products')->assertOk()->assertHeader('X-RateLimit-Remaining', '1');
        $this->getJson('/api/v1/products/missing')->assertNotFound();

        DB::enableQueryLog();
        $response = $this->getJson('/api/v1/products/another-slug')
            ->assertTooManyRequests()
            ->assertJsonPath('error.code', 'RATE_LIMITED')
            ->assertHeader('X-RateLimit-Limit', '2')
            ->assertHeader('X-RateLimit-Remaining', '0')
            ->assertHeader('Retry-After', '60')
            ->assertHeader('X-RateLimit-Reset', (string) now()->addMinute()->timestamp);
        $this->assertStringContainsString('no-store', $response->headers->get('Cache-Control'));
        $this->assertSame([], DB::getQueryLog(), 'Blocked requests must skip product binding.');

        $this->postJson('/api/v1/carts')->assertCreated();
        $this->travel(61)->seconds();
        $this->getJson('/api/v1/products')->assertOk();
    }

    public function test_global_budget_ignores_forged_forwarded_headers_and_spans_endpoints(): void
    {
        config(['rate_limits.ip' => 1]);
        $this->withServerVariables(['REMOTE_ADDR' => '192.0.2.1']);
        $this->getJson('/api/v1/products', ['X-Forwarded-For' => '192.0.2.11'])->assertOk();
        $this->postJson('/api/v1/carts', [], ['X-Forwarded-For' => '192.0.2.12'])->assertTooManyRequests();
        $this->assertDatabaseCount(Cart::class, 0);

        $this->withServerVariables(['REMOTE_ADDR' => '192.0.2.2']);
        $this->postJson('/api/v1/carts')->assertCreated();
    }

    public function test_clients_behind_a_trusted_proxy_are_counted_separately(): void
    {
        config(['trustedproxy.proxies' => ['127.0.0.1'], 'rate_limits.products' => 1]);
        $this->withServerVariables(['REMOTE_ADDR' => '127.0.0.1']);
        $this->getJson('/api/v1/products', ['X-Forwarded-For' => '192.0.2.1'])->assertOk();
        $this->getJson('/api/v1/products', ['X-Forwarded-For' => '192.0.2.2'])->assertOk();
        $this->getJson('/api/v1/products', ['X-Forwarded-For' => '192.0.2.1'])->assertTooManyRequests();
    }

    public function test_cart_creation_and_initial_sync_share_a_limit_without_blocking_existing_carts(): void
    {
        config(['rate_limits.new_cart' => 1, 'rate_limits.cart' => 2]);
        $cart = $this->postJson('/api/v1/carts')->assertCreated();
        $variant = ProductVariant::factory()->create();
        $variant->inventoryItem()->create(['on_hand' => 10, 'reserved' => 0]);
        $items = [['variantId' => $variant->public_id, 'quantity' => 1]];
        $this->putJson('/api/v1/carts/sync', compact('items'))->assertTooManyRequests();
        $this->assertDatabaseCount(Cart::class, 1);

        $id = $cart->json('data.id');
        $headers = ['X-Cart-Token' => $cart->json('meta.cartToken')];
        $this->putJson('/api/v1/carts/sync', ['cartId' => $id, 'items' => $items], $headers)->assertOk();
        $this->deleteJson("/api/v1/carts/{$id}/items/{$variant->public_id}", [], $headers)->assertTooManyRequests();
        $this->assertDatabaseCount('cart_items', 1);
    }

    public function test_checkout_ip_limit_runs_before_token_lookup(): void
    {
        config(['rate_limits.checkout_ip' => 1]);
        $this->postJson('/api/v1/orders')->assertUnauthorized();
        DB::enableQueryLog();
        $this->postJson('/api/v1/orders', [], ['Authorization' => 'Bearer invalid'])->assertTooManyRequests();
        $this->assertSame([], DB::getQueryLog());
    }

    public function test_checkout_limit_follows_the_customer_across_tokens_and_ips(): void
    {
        config(['rate_limits.checkout_user' => 1]);
        $user = User::factory()->create();
        $first = $this->tokenFor($user);
        $second = $this->tokenFor($user);
        $this->postJson('/api/v1/orders', [], $first)->assertUnprocessable();
        $this->withServerVariables(['REMOTE_ADDR' => '192.0.2.4']);
        $this->postJson('/api/v1/orders', [], $second)->assertTooManyRequests();
        $this->postJson('/api/v1/orders', [], $this->tokenFor(User::factory()->create()))->assertUnprocessable();
        $this->getJson('/api/v1/account/orders', $second)->assertOk();
    }

    public function test_account_reads_and_writes_are_separate_and_per_customer(): void
    {
        config(['rate_limits.account_read' => 1, 'rate_limits.account_write' => 1]);
        $first = $this->tokenFor(User::factory()->create());
        $second = $this->tokenFor(User::factory()->create());
        $this->getJson('/api/v1/auth/me', $first)->assertOk();
        $this->getJson('/api/v1/account/profile', $first)->assertTooManyRequests();
        $this->getJson('/api/v1/account/profile', $second)->assertOk();
        $this->patchJson('/api/v1/account/profile', ['name' => 'مشتری اول'], $first)->assertOk();
        $this->postJson('/api/v1/account/addresses', [], $first)->assertTooManyRequests();
    }

    public function test_auth_budget_covers_invalid_requests_without_affecting_the_catalog(): void
    {
        for ($i = 0; $i < 6; $i++) {
            $this->postJson('/api/v1/auth/login')->assertUnprocessable();
        }
        $this->postJson('/api/v1/auth/register')->assertTooManyRequests();
        $this->getJson('/api/v1/products')->assertOk();
    }

    public function test_password_reset_budget_follows_the_number_without_exposing_account_existence(): void
    {
        $this->freezeTime();
        $url = '/api/v1/auth/password/request';
        for ($i = 1; $i <= 3; $i++) {
            $this->withServerVariables(['REMOTE_ADDR' => "192.0.2.{$i}"]);
            $this->postJson($url, ['phone' => '09121234567'])->assertAccepted();
        }
        $this->postJson($url, ['phone' => '09121234567'])->assertTooManyRequests()->assertHeader('Retry-After', '600');
        $this->postJson($url, ['phone' => '09121234568'])->assertAccepted();
        $this->postJson('/api/v1/auth/password/confirm', ['phone' => '09121234567'])->assertUnprocessable();
    }

    public function test_phone_verification_uses_separate_send_and_confirm_limits(): void
    {
        config(['rate_limits.otp_request' => 1, 'rate_limits.otp_confirm' => 1]);
        $this->freezeTime();
        $headers = $this->tokenFor(User::factory()->create(['phone_verified_at' => null]));
        $url = '/api/v1/account/phone-verification';
        $this->postJson("{$url}/request", [], $headers)->assertAccepted();
        $this->postJson("{$url}/request", [], $headers)->assertTooManyRequests()->assertHeader('Retry-After', '600');
        $this->postJson("{$url}/confirm", [], $headers)->assertUnprocessable();
        $this->postJson("{$url}/confirm", [], $headers)->assertTooManyRequests();
    }

    public function test_analytics_limit_survives_changes_to_visitor_and_user_agent(): void
    {
        config(['rate_limits.analytics' => 1]);
        $url = '/api/v1/analytics/events';
        $this->postJson($url, ['visitorId' => 'a'], ['User-Agent' => 'one'])->assertUnprocessable();
        $this->postJson($url, ['visitorId' => 'b'], ['User-Agent' => 'two'])->assertTooManyRequests();
    }

    /** @return array{Authorization: string} */
    private function tokenFor(User $user): array
    {
        $token = Str::random(32);
        $user->apiTokens()->create(['token_hash' => hash('sha256', $token), 'expires_at' => now()->addDay()]);

        return ['Authorization' => "Bearer {$token}"];
    }
}
