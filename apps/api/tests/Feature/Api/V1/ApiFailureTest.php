<?php

namespace Tests\Feature\Api\V1;

use Illuminate\Log\Events\MessageLogged;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;
use RuntimeException;
use Tests\TestCase;

class ApiFailureTest extends TestCase
{
    public function test_debug_details_and_user_input_stay_out_of_failure_response_and_log(): void
    {
        config(['app.debug' => true]);
        $logs = [];
        Event::listen(MessageLogged::class, function (MessageLogged $event) use (&$logs) {
            $logs[] = [$event->message, $event->context];
        });
        Route::get('/api/probe', fn () => throw new RuntimeException('private-sql'))->name('test.probe');
        $id = (string) Str::uuid();
        $response = $this->getJson('/api/probe?phone=private-phone', [
            'X-Request-ID' => $id,
            'Authorization' => 'Bearer private-token',
        ])->assertStatus(500)->assertHeader('X-Request-ID', $id)
            ->assertJsonPath('error.requestId', $id)->assertJsonPath('error.code', 'SERVER_ERROR')
            ->assertJsonMissingPath('trace')->assertDontSee('private-');

        $this->assertStringContainsString('no-store', $response->headers->get('Cache-Control'));
        $this->assertSame('api.failure', $logs[0][0]);
        $this->assertSame($id, $logs[0][1]['request_id']);
        $this->assertSame('test.probe', $logs[0][1]['route']);
        $this->assertStringNotContainsString('private-', json_encode($logs));
    }

    public function test_slow_requests_are_logged_with_the_same_id_and_without_query_parameters(): void
    {
        config(['commerce.slow_request_ms' => 1]);
        $slow = [];
        Event::listen(MessageLogged::class, function (MessageLogged $event) use (&$slow) {
            if ($event->message === 'api.slow') {
                $slow[] = $event->context;
            }
        });
        Route::get('/api/slow', function () {
            usleep(3000);

            return response()->json(['data' => []]);
        })->name('test.slow');

        $response = $this->getJson('/api/slow?phone=private')->assertOk();
        $this->assertCount(1, $slow);
        $this->assertSame($response->headers->get('X-Request-ID'), $slow[0]['request_id']);
        $this->assertSame('test.slow', $slow[0]['route']);
        $this->assertSame(200, $slow[0]['status']);
        $this->assertGreaterThanOrEqual(1, $slow[0]['duration_ms']);
        $this->assertStringNotContainsString('private', json_encode($slow));
    }

    public function test_missing_routes_and_maintenance_responses_are_safe_and_correlated(): void
    {
        $response = $this->getJson('/api/missing', ['X-Request-ID' => 'untrusted-input'])
            ->assertNotFound()->assertJsonPath('error.code', 'NOT_FOUND');
        $this->assertTrue(Str::isUuid($response->json('error.requestId')));
        $response->assertHeader('X-Request-ID', $response->json('error.requestId'));

        Route::get('/api/maintenance', fn () => abort(503, 'private', ['Retry-After' => 60]));
        $this->getJson('/api/maintenance')->assertStatus(503)->assertHeader('Retry-After', '60')
            ->assertJsonPath('error.code', 'SERVICE_UNAVAILABLE')->assertDontSee('private');
    }
}
