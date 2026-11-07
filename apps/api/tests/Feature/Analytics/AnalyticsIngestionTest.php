<?php

namespace Tests\Feature\Analytics;

use App\Actions\Analytics\AggregateAnalyticsDay;
use App\Actions\Analytics\PruneAnalyticsData;
use App\Enums\AnalyticsEventType;
use App\Models\AnalyticsDailySummary;
use App\Models\AnalyticsEvent;
use App\Models\AnalyticsSession;
use App\Models\User;
use App\Services\Analytics\AnalyticsReportService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class AnalyticsIngestionTest extends TestCase
{
    use RefreshDatabase;

    public function test_it_stores_anonymous_events_with_hashed_identifiers_and_classification(): void
    {
        $visitorId = (string) Str::uuid();
        $sessionId = (string) Str::uuid();

        $this->withHeader('User-Agent', 'Mozilla/5.0 (Linux; Android 14) AppleWebKit Chrome/122 Mobile')
            ->postJson('/api/v1/analytics/events', $this->payload(
                visitorId: $visitorId,
                sessionId: $sessionId,
                referrer: 'https://chatgpt.com/c/example',
            ))
            ->assertAccepted();

        $session = AnalyticsSession::query()->sole();
        $event = AnalyticsEvent::query()->sole();

        $this->assertNotSame($visitorId, $session->visitor_hash);
        $this->assertNotSame($sessionId, $session->session_hash);
        $this->assertSame('ai', $session->traffic_channel);
        $this->assertSame('chatgpt', $session->traffic_source);
        $this->assertSame('mobile', $session->device_type);
        $this->assertFalse($session->is_bot);
        $this->assertSame(AnalyticsEventType::PageView, $event->event_type);
        $this->assertSame('/products/rice', $event->page_path);
    }

    public function test_retrying_the_same_batch_does_not_duplicate_events(): void
    {
        $payload = $this->payload();

        $this->postJson('/api/v1/analytics/events', $payload)->assertAccepted();
        $this->postJson('/api/v1/analytics/events', $payload)->assertAccepted();

        $this->assertDatabaseCount('analytics_sessions', 1);
        $this->assertDatabaseCount('analytics_events', 1);
    }

    public function test_sensitive_search_queries_are_not_stored(): void
    {
        $payload = $this->payload();
        $payload['events'] = [
            $this->event(AnalyticsEventType::Search, [
                'searchQuery' => 'test@example.com',
                'resultCount' => 0,
            ]),
            $this->event(AnalyticsEventType::Search, [
                'searchQuery' => 'برنج كیفی',
                'resultCount' => 4,
            ]),
        ];

        $this->postJson('/api/v1/analytics/events', $payload)->assertAccepted();

        $this->assertNull(AnalyticsEvent::query()->oldest('id')->value('search_query'));
        $this->assertSame('برنج کیفی', AnalyticsEvent::query()->latest('id')->value('search_query'));
    }

    public function test_invalid_or_oversized_batches_are_rejected(): void
    {
        $payload = $this->payload();
        $payload['events'] = array_fill(0, 26, $this->event(AnalyticsEventType::PageView));

        $this->postJson('/api/v1/analytics/events', $payload)
            ->assertUnprocessable()
            ->assertJsonValidationErrors('events');

        $this->assertDatabaseCount('analytics_events', 0);
    }

    public function test_daily_aggregation_and_reporting_include_store_metrics(): void
    {
        $session = $this->analyticsSession();
        $date = now((string) config('analytics.timezone'))->toDateString();

        $this->storedEvent($session, AnalyticsEventType::PageView, $date, '/');
        $this->storedEvent($session, AnalyticsEventType::ProductView, $date, '/products/rice');
        $this->storedEvent($session, AnalyticsEventType::Search, $date, '/products', searchQuery: 'طارم', resultCount: 0);
        $this->storedEvent($session, AnalyticsEventType::AddToCart, $date, '/products/rice');
        $this->storedEvent($session, AnalyticsEventType::OrderCreated, $date, '/checkout');

        $summary = app(AggregateAnalyticsDay::class)->handle($date);
        $report = app(AnalyticsReportService::class)->dashboard(7);

        $this->assertSame(1, $summary->page_views);
        $this->assertSame(1, $summary->unique_visitors);
        $this->assertSame(1, $summary->zero_result_searches);
        $this->assertSame('/', $report['top_pages'][0]['path']);
        $this->assertSame('طارم', $report['searches']['zero_terms'][0]['query']);
        $this->assertSame(1, collect($report['funnel'])->firstWhere('key', 'order_created')['visitors']);
    }

    public function test_old_raw_data_is_pruned_while_recent_summaries_remain(): void
    {
        config()->set('analytics.raw_retention_days', 90);
        config()->set('analytics.summary_retention_days', 730);

        $session = $this->analyticsSession(now()->subDays(100));
        $this->storedEvent($session, AnalyticsEventType::PageView, now()->subDays(100)->toDateString(), '/', now()->subDays(100));
        AnalyticsDailySummary::query()->create([
            'summary_date' => now()->subDays(100)->toDateString(),
            'calculated_at' => now()->subDays(100),
        ]);

        $result = app(PruneAnalyticsData::class)->handle();

        $this->assertSame(1, $result['events']);
        $this->assertSame(1, $result['sessions']);
        $this->assertSame(0, $result['summaries']);
        $this->assertDatabaseCount('analytics_daily_summaries', 1);
    }

    public function test_an_admin_can_open_the_analytics_dashboard(): void
    {
        $this->actingAs(User::factory()->admin()->create())
            ->get('/admin/analytics-dashboard')
            ->assertOk()
            ->assertSee('آمار و رفتار کاربران');
    }

    /** @return array<string, mixed> */
    private function payload(?string $visitorId = null, ?string $sessionId = null, ?string $referrer = null): array
    {
        return [
            'visitorId' => $visitorId ?? (string) Str::uuid(),
            'sessionId' => $sessionId ?? (string) Str::uuid(),
            'referrer' => $referrer,
            'events' => [$this->event(AnalyticsEventType::PageView)],
        ];
    }

    /** @param array<string, mixed> $properties
     * @return array<string, mixed>
     */
    private function event(AnalyticsEventType $type, array $properties = []): array
    {
        return [
            'id' => (string) Str::uuid(),
            'type' => $type->value,
            'occurredAt' => now()->toIso8601String(),
            'path' => '/products/rice',
            'properties' => $properties,
        ];
    }

    private function analyticsSession(mixed $startedAt = null): AnalyticsSession
    {
        return AnalyticsSession::query()->create([
            'session_hash' => hash('sha256', (string) Str::uuid()),
            'visitor_hash' => hash('sha256', (string) Str::uuid()),
            'landing_path' => '/',
            'traffic_channel' => 'direct',
            'device_type' => 'desktop',
            'browser' => 'Chrome',
            'operating_system' => 'Windows',
            'is_bot' => false,
            'started_at' => $startedAt ?? now(),
            'last_seen_at' => $startedAt ?? now(),
        ]);
    }

    private function storedEvent(
        AnalyticsSession $session,
        AnalyticsEventType $type,
        string $date,
        string $path,
        mixed $occurredAt = null,
        ?string $searchQuery = null,
        ?int $resultCount = null,
    ): AnalyticsEvent {
        return AnalyticsEvent::query()->create([
            'analytics_session_id' => $session->id,
            'event_hash' => hash('sha256', (string) Str::uuid()),
            'event_type' => $type,
            'page_path' => $path,
            'search_query' => $searchQuery,
            'result_count' => $resultCount,
            'event_date' => $date,
            'occurred_at' => $occurredAt ?? now(),
        ]);
    }
}
