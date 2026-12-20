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
use Tests\Support\AssertsQueryBudget;
use Tests\TestCase;

class AnalyticsIngestionTest extends TestCase
{
    use AssertsQueryBudget, RefreshDatabase;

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

    public function test_maximum_batch_uses_one_event_insert_and_ignores_duplicates_in_the_batch(): void
    {
        $this->freezeTime();
        $payload = $this->payload();
        $payload['events'] = array_map(fn () => $this->event(AnalyticsEventType::PageView), range(1, 24));
        $payload['events'][] = $payload['events'][0];

        $this->withinQueryBudget(3, fn () => $this->postJson('/api/v1/analytics/events', $payload))->assertAccepted();
        $this->assertDatabaseCount(AnalyticsEvent::class, 24);
    }

    public function test_grouped_reports_preserve_distinct_visitors_date_boundaries_and_bot_counts(): void
    {
        $this->freezeTime();
        $today = now((string) config('analytics.timezone'));
        $date = $today->toDateString();
        $visitor = $this->analyticsSession();
        $returning = $this->analyticsSession();
        $returning->update(['visitor_hash' => $visitor->visitor_hash, 'traffic_channel' => 'ai', 'traffic_source' => 'chatgpt']);
        $bot = $this->analyticsSession();
        $bot->update(['is_bot' => true]);
        foreach ([$visitor, $returning, $bot] as $session) {
            $this->storedEvent($session, AnalyticsEventType::PageView, $date, '/');
            $this->storedEvent($session, AnalyticsEventType::ProductView, $date, '/products/rice');
            $this->storedEvent($session, AnalyticsEventType::RageClick, $date, '/');
        }
        foreach ([1, 6, 7] as $daysAgo) {
            $this->storedEvent($visitor, AnalyticsEventType::PageView, $today->copy()->subDays($daysAgo)->toDateString(), '/');
        }
        $this->storedEvent($visitor, AnalyticsEventType::Search, $date, '/products', searchQuery: 'هاشمی', resultCount: 0);
        $this->storedEvent($visitor, AnalyticsEventType::Search, $date, '/products', searchQuery: 'طارم', resultCount: 2);

        $summary = $this->withinQueryBudget(8, fn () => app(AggregateAnalyticsDay::class)->handle($date));
        $report = $this->withinQueryBudget(15, fn () => app(AnalyticsReportService::class)->dashboard(7));
        $this->assertCount(2, $report['friction']['latest']);
        $this->assertSame(AnalyticsEventType::RageClick->value, $report['friction']['latest'][0]['type']);
        $this->assertSame($report, unserialize(serialize($report), ['allowed_classes' => false]));

        $this->assertSame(3, $summary->page_views);
        $this->assertSame(2, $summary->human_views);
        $this->assertSame(1, $summary->bot_views);
        $this->assertSame(1, $summary->unique_visitors);
        $this->assertSame(3, $summary->rage_clicks);
        $this->assertSame(2, $summary->searches);
        $this->assertSame(1, $summary->zero_result_searches);
        $this->assertSame(2, $report['cards']['today_views']);
        $this->assertSame(1, $report['cards']['today_unique']);
        $this->assertSame(100.0, $report['cards']['today_change']);
        $this->assertSame(4, $report['cards']['period_views']);
        $this->assertSame(1, $report['cards']['period_unique']);
        $this->assertSame(300.0, $report['cards']['period_change']);
        $this->assertSame(1, $report['cards']['bot_views']);
        $this->assertSame(2, $report['cards']['friction']);
        $this->assertSame(50.0, $report['cards']['ai_share']);
        $this->assertSame(50.0, $report['searches']['zero_rate']);
        $this->assertSame([1, 1, 0, 0, 0], array_column($report['funnel'], 'visitors'));
        $this->assertSame(5, app(AnalyticsReportService::class)->dashboard(30)['cards']['period_views']);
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
