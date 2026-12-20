<?php

namespace App\Actions\Analytics;

use App\Enums\AnalyticsEventType;
use App\Models\AnalyticsDailySummary;
use App\Models\AnalyticsEvent;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

class AggregateAnalyticsDay
{
    public function handle(string $date): AnalyticsDailySummary
    {
        $counts = AnalyticsEvent::query()
            ->where('event_date', $date)
            ->select('event_type')
            ->selectRaw('COUNT(*) as total')
            ->groupBy('event_type')
            ->toBase()
            ->pluck('total', 'event_type');
        $count = static fn (AnalyticsEventType $type): int => (int) $counts->get($type->value, 0);
        $views = $this->pageViews($date)
            ->selectRaw('COUNT(*) as total')
            ->selectRaw('COUNT(CASE WHEN analytics_sessions.is_bot = 0 THEN 1 END) as human_views')
            ->selectRaw('COUNT(DISTINCT CASE WHEN analytics_sessions.is_bot = 0 THEN analytics_sessions.visitor_hash END) as visitors')
            ->toBase()
            ->first();

        return AnalyticsDailySummary::query()->updateOrCreate(
            ['summary_date' => $date],
            [
                'page_views' => (int) $views->total,
                'unique_visitors' => (int) $views->visitors,
                'human_views' => (int) $views->human_views,
                'bot_views' => (int) $views->total - (int) $views->human_views,
                'searches' => $count(AnalyticsEventType::Search),
                'zero_result_searches' => AnalyticsEvent::query()
                    ->where('event_date', $date)
                    ->where('event_type', AnalyticsEventType::Search->value)
                    ->where('result_count', 0)
                    ->count(),
                'javascript_errors' => $count(AnalyticsEventType::JavascriptError),
                'rage_clicks' => $count(AnalyticsEventType::RageClick),
                'not_found_views' => $count(AnalyticsEventType::PageNotFound),
                'cart_additions' => $count(AnalyticsEventType::AddToCart),
                'checkout_starts' => $count(AnalyticsEventType::CheckoutStarted),
                'orders_created' => $count(AnalyticsEventType::OrderCreated),
                'sources' => $this->breakdown($date, 'traffic_channel'),
                'devices' => $this->breakdown($date, 'device_type'),
                'top_pages' => $this->topPages($date),
                'calculated_at' => now(),
            ],
        );
    }

    private function pageViews(string $date): Builder
    {
        return AnalyticsEvent::query()
            ->join('analytics_sessions', 'analytics_sessions.id', '=', 'analytics_events.analytics_session_id')
            ->where('analytics_events.event_date', $date)
            ->where('analytics_events.event_type', AnalyticsEventType::PageView->value);
    }

    /** @return array<string, int> */
    private function breakdown(string $date, string $column): array
    {
        return $this->pageViews($date)
            ->where('analytics_sessions.is_bot', false)
            ->select("analytics_sessions.{$column}", DB::raw('COUNT(*) as total'))
            ->groupBy("analytics_sessions.{$column}")
            ->pluck('total', $column)
            ->map(fn (mixed $value): int => (int) $value)
            ->all();
    }

    /** @return array<string, int> */
    private function topPages(string $date): array
    {
        return $this->pageViews($date)
            ->where('analytics_sessions.is_bot', false)
            ->select('analytics_events.page_path', DB::raw('COUNT(*) as total'))
            ->groupBy('analytics_events.page_path')
            ->orderByDesc('total')
            ->limit(20)
            ->pluck('total', 'page_path')
            ->map(fn (mixed $value): int => (int) $value)
            ->all();
    }
}
