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
        $events = AnalyticsEvent::query()->where('event_date', $date);

        $pageViews = (clone $events)->where('event_type', AnalyticsEventType::PageView->value)->count();
        $humanViews = $this->pageViewsByBot($date, false);
        $botViews = $this->pageViewsByBot($date, true);

        return AnalyticsDailySummary::query()->updateOrCreate(
            ['summary_date' => $date],
            [
                'page_views' => $pageViews,
                'unique_visitors' => $this->uniqueVisitors($date),
                'human_views' => $humanViews,
                'bot_views' => $botViews,
                'searches' => $this->count($events, AnalyticsEventType::Search),
                'zero_result_searches' => (clone $events)
                    ->where('event_type', AnalyticsEventType::Search->value)
                    ->where('result_count', 0)
                    ->count(),
                'javascript_errors' => $this->count($events, AnalyticsEventType::JavascriptError),
                'rage_clicks' => $this->count($events, AnalyticsEventType::RageClick),
                'not_found_views' => $this->count($events, AnalyticsEventType::PageNotFound),
                'cart_additions' => $this->count($events, AnalyticsEventType::AddToCart),
                'checkout_starts' => $this->count($events, AnalyticsEventType::CheckoutStarted),
                'orders_created' => $this->count($events, AnalyticsEventType::OrderCreated),
                'sources' => $this->breakdown($date, 'traffic_channel'),
                'devices' => $this->breakdown($date, 'device_type'),
                'top_pages' => $this->topPages($date),
                'calculated_at' => now(),
            ],
        );
    }

    private function count(Builder $events, AnalyticsEventType $type): int
    {
        return (clone $events)->where('event_type', $type->value)->count();
    }

    private function pageViewsByBot(string $date, bool $isBot): int
    {
        return AnalyticsEvent::query()
            ->join('analytics_sessions', 'analytics_sessions.id', '=', 'analytics_events.analytics_session_id')
            ->where('analytics_events.event_date', $date)
            ->where('analytics_events.event_type', AnalyticsEventType::PageView->value)
            ->where('analytics_sessions.is_bot', $isBot)
            ->count();
    }

    private function uniqueVisitors(string $date): int
    {
        return AnalyticsEvent::query()
            ->join('analytics_sessions', 'analytics_sessions.id', '=', 'analytics_events.analytics_session_id')
            ->where('analytics_events.event_date', $date)
            ->where('analytics_events.event_type', AnalyticsEventType::PageView->value)
            ->where('analytics_sessions.is_bot', false)
            ->distinct()
            ->count('analytics_sessions.visitor_hash');
    }

    /** @return array<string, int> */
    private function breakdown(string $date, string $column): array
    {
        return AnalyticsEvent::query()
            ->join('analytics_sessions', 'analytics_sessions.id', '=', 'analytics_events.analytics_session_id')
            ->where('analytics_events.event_date', $date)
            ->where('analytics_events.event_type', AnalyticsEventType::PageView->value)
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
        return AnalyticsEvent::query()
            ->join('analytics_sessions', 'analytics_sessions.id', '=', 'analytics_events.analytics_session_id')
            ->where('analytics_events.event_date', $date)
            ->where('analytics_events.event_type', AnalyticsEventType::PageView->value)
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
