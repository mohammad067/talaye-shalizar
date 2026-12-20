<?php

declare(strict_types=1);

namespace Tests\Integration\MySql;

use App\Actions\Cart\SyncGuestCart;
use App\Enums\CartStatus;
use App\Models\Cart;
use App\Models\Order;
use App\Models\ProductVariant;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Testing\DatabaseTruncation;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\Process\Process;
use Tests\TestCase;

class ConcurrentCheckoutTest extends TestCase
{
    // The other connections must see committed fixtures.
    use DatabaseTruncation;

    protected function beforeTruncatingDatabase(): void
    {
        if (DB::getDriverName() !== 'mysql') {
            $this->markTestSkipped('Concurrent checkout requires the isolated MySQL 8.4 suite.');
        }
    }

    public static function races(): array
    {
        return [
            'two customers compete for the last units' => [5, false, [201, 409]],
            'two customers can buy exactly the remaining stock' => [6, false, [201, 201]],
            'retry of the same checkout' => [6, true, [200, 201]],
            'snapshot competing for the last units' => [5, false, [201, 409], true],
            'snapshot retry with no cart cookies' => [3, true, [200, 201], true],
        ];
    }

    #[DataProvider('races')]
    public function test_simultaneous_orders(int $stock, bool $retry, array $statuses, bool $snapshot = false): void
    {
        $variant = ProductVariant::factory()->create();
        $inventory = $variant->inventoryItem()->create(['on_hand' => $stock, 'reserved' => 0]);
        $first = $this->checkout($variant);
        $second = $retry ? $first : $this->checkout($variant);
        $lock = $retry ? Cart::where('public_id', $first['body']['cartId'])->sole() : $inventory;
        if ($snapshot) {
            $first['body']['items'] = $second['body']['items'] = [['variantId' => $variant->public_id, 'quantity' => 3]];
            if ($retry) {
                // Both requests must reach the account lock before either can place the order.
                $lock = User::query()->sole();
                unset($first['body']['cartId'], $second['body']['cartId'], $first['cartToken'], $second['cartToken']);
            }
        }
        $responses = $this->race($lock, [$first, $second]);

        $this->assertEqualsCanonicalizing($statuses, array_column($responses, 'status'), json_encode($responses));
        if (in_array(409, $statuses, true)) {
            $this->assertContains('INSUFFICIENT_STOCK', array_column($responses, 'error'));
            $this->assertSame(1, Cart::where('status', CartStatus::Active)->count());
        }

        $orders = count(array_keys($statuses, 201, true));
        $ids = array_filter(array_column($responses, 'id'));
        $this->assertCount($retry ? 2 : $orders, $ids);
        $this->assertEqualsCanonicalizing(Order::pluck('public_id')->all(), array_values(array_unique($ids)));
        $this->assertSame($orders, Cart::where('status', CartStatus::Converted)->count());
        foreach (['orders', 'order_items', 'order_addresses', 'order_status_histories', 'inventory_reservations', 'inventory_movements'] as $table) {
            $this->assertDatabaseCount($table, $orders);
        }
        $this->assertSame($stock, $inventory->refresh()->on_hand);
        $this->assertSame($orders * 3, $inventory->reserved);
        $this->assertSame($stock - $orders * 3, $inventory->availableQuantity());
    }

    private function checkout(ProductVariant $variant): array
    {
        $user = User::factory()->create();
        $token = Str::random(64);
        $user->apiTokens()->create([
            'token_hash' => hash('sha256', $token),
            'expires_at' => now()->addHour(),
            'last_used_at' => now(),
        ]);
        $cart = app(SyncGuestCart::class)->handle(null, null, [
            ['variantId' => $variant->public_id, 'quantity' => 3],
        ]);

        return [
            'token' => $token,
            'cartToken' => $cart->plainTextToken,
            'key' => Str::random(48),
            'body' => [
                'cartId' => $cart->cart->public_id,
                'customer' => ['name' => 'مشتری آزمایشی', 'phone' => $user->phone],
                'shippingAddress' => ['province' => 'گیلان', 'city' => 'رشت', 'addressLine' => 'نشانی آزمایشی'],
                'shippingMethod' => 'standard',
            ],
        ];
    }

    private function race(Model $lock, array $requests): array
    {
        $workers = [];
        try {
            DB::transaction(function () use ($lock, $requests, &$workers): void {
                $lock->newQuery()->lockForUpdate()->findOrFail($lock->getKey());
                foreach ($requests as $input) {
                    $input['table'] = $lock->getTable();
                    $worker = new Process([PHP_BINARY, base_path('tests/Support/checkout_worker.php')]);
                    $worker->setInput(json_encode($input, JSON_THROW_ON_ERROR));
                    $worker->setTimeout(45)->start();
                    $workers[] = $worker;
                }

                foreach ($workers as $worker) {
                    while (! str_contains($worker->getOutput(), 'ready')) {
                        $worker->checkTimeout();
                        if (! $worker->isRunning()) {
                            $this->fail('Worker exited before the lock: '.$worker->getErrorOutput().$worker->getOutput());
                        }
                        usleep(10000);
                    }
                }
            });

            return array_map(function (Process $worker): array {
                $this->assertSame(0, $worker->wait(), $worker->getErrorOutput());
                $lines = explode("\n", trim($worker->getOutput()));

                return json_decode(end($lines), true, flags: JSON_THROW_ON_ERROR);
            }, $workers);
        } finally {
            foreach ($workers as $worker) {
                $worker->stop();
            }
        }
    }
}
