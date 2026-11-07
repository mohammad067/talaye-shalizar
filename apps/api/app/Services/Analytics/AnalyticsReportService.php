<?php

namespace App\Services\Analytics;

use App\Enums\AnalyticsEventType;
use App\Models\AnalyticsDailySummary;
use App\Models\AnalyticsEvent;
use App\Models\AnalyticsSession;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class AnalyticsReportService
{
    /** @return array<string, mixed> */
    public function dashboard(int $days = 7): array
    {
        $days = in_array($days, [7, 14, 30], true) ? $days : 7;
        $timezone = (string) config('analytics.timezone');
        $today = CarbonImmutable::now($timezone)->startOfDay();
        $fromDate = $today->subDays($days - 1)->toDateString();
        $toDate = $today->toDateString();
        $previousFrom = $today->subDays(($days * 2) - 1)->toDateString();
        $previousTo = $today->subDays($days)->toDateString();
        $todayViews = $this->humanPageViews($toDate, $toDate);
        $yesterday = $today->subDay()->toDateString();
        $periodViews = $this->humanPageViews($fromDate, $toDate);
        $previousViews = $this->humanPageViews($previousFrom, $previousTo);
        $uniqueVisitors = $this->uniqueVisitors($fromDate, $toDate);
        $botViews = $this->botPageViews($fromDate, $toDate);
        $allViews = $periodViews + $botViews;
        $friction = $this->frictionCount($fromDate, $toDate);
        $aiSessions = $this->sessionCount($fromDate, $toDate, 'ai');

        return [
            'days' => $days,
            'from' => $fromDate,
            'to' => $toDate,
            'cards' => [
                'today_views' => $todayViews,
                'today_unique' => $this->uniqueVisitors($toDate, $toDate),
                'today_change' => $this->change($todayViews, $this->humanPageViews($yesterday, $yesterday)),
                'period_views' => $periodViews,
                'period_unique' => $uniqueVisitors,
                'period_change' => $this->change($periodViews, $previousViews),
                'ai_sessions' => $aiSessions,
                'ai_share' => $this->percentage($aiSessions, max($this->humanSessions($fromDate, $toDate), 1)),
                'bot_views' => $botViews,
                'bot_share' => $this->percentage($botViews, max($allViews, 1)),
                'friction' => $friction,
                'friction_rate' => $this->percentage($friction, max($periodViews, 1)),
            ],
            'trend' => $this->trend($today->subDays(29)->toDateString(), $toDate),
            'sources' => $this->sourceBreakdown($fromDate, $toDate),
            'ai_sources' => $this->aiSourceBreakdown($fromDate, $toDate),
            'devices' => $this->deviceBreakdown($fromDate, $toDate),
            'top_pages' => $this->topPages($fromDate, $toDate),
            'searches' => $this->searchReport($fromDate, $toDate),
            'funnel' => $this->funnel($fromDate, $toDate),
            'friction' => $this->frictionReport($fromDate, $toDate),
            'last_calculated_at' => AnalyticsDailySummary::query()->max('calculated_at'),
        ];
    }

    private function humanPageViews(string $from, string $to): int
    {
        return $this->humanEvents($from, $to)
            ->where('analytics_events.event_type', AnalyticsEventType::PageView->value)
            ->count();
    }

    private function botPageViews(string $from, string $to): int
    {
        return AnalyticsEvent::query()
            ->join('analytics_sessions', 'analytics_sessions.id', '=', 'analytics_events.analytics_session_id')
            ->whereBetween('analytics_events.event_date', [$from, $to])
            ->where('analytics_events.event_type', AnalyticsEventType::PageView->value)
            ->where('analytics_sessions.is_bot', true)
            ->count();
    }

    private function uniqueVisitors(string $from, string $to, ?AnalyticsEventType $type = null): int
    {
        $query = $this->humanEvents($from, $to)
            ->when(
                $type,
                fn (Builder $query, AnalyticsEventType $type): Builder => $query->where('analytics_events.event_type', $type->value),
                fn (Builder $query): Builder => $query->where('analytics_events.event_type', AnalyticsEventType::PageView->value),
            );

        return $query->distinct()->count('analytics_sessions.visitor_hash');
    }

    private function frictionCount(string $from, string $to): int
    {
        return $this->humanEvents($from, $to)
            ->whereIn('analytics_events.event_type', $this->frictionTypes())
            ->count();
    }

    private function humanSessions(string $from, string $to): int
    {
        return $this->sessions($from, $to)->where('is_bot', false)->count();
    }

    private function sessionCount(string $from, string $to, string $channel): int
    {
        return $this->sessions($from, $to)
            ->where('is_bot', false)
            ->where('traffic_channel', $channel)
            ->count();
    }

    /** @return list<array{date: string, label: string, views: int, friction: int}> */
    private function trend(string $from, string $to): array
    {
        $rows = AnalyticsEvent::query()
            ->join('analytics_sessions', 'analytics_sessions.id', '=', 'analytics_events.analytics_session_id')
            ->whereBetween('analytics_events.event_date', [$from, $to])
            ->select('analytics_events.event_date')
            ->selectRaw(
                'SUM(CASE WHEN analytics_events.event_type = ? AND analytics_sessions.is_bot = ? THEN 1 ELSE 0 END) as views',
                [AnalyticsEventType::PageView->value, 0],
            )
            ->selectRaw(
                'SUM(CASE WHEN analytics_events.event_type IN (?, ?, ?) AND analytics_sessions.is_bot = ? THEN 1 ELSE 0 END) as friction',
                [...$this->frictionTypes(), 0],
            )
            ->groupBy('analytics_events.event_date')
            ->get()
            ->keyBy(fn (object $row): string => (string) $row->event_date);

        $cursor = CarbonImmutable::parse($from);
        $end = CarbonImmutable::parse($to);
        $result = [];

        while ($cursor->lte($end)) {
            $date = $cursor->toDateString();
            $row = $rows->get($date);
            $result[] = [
                'date' => $date,
                'label' => $cursor->format('m/d'),
                'views' => (int) ($row->views ?? 0),
                'friction' => (int) ($row->friction ?? 0),
            ];
            $cursor = $cursor->addDay();
        }

        return $result;
    }

    /** @return list<array{key: string, label: string, total: int, percent: float}> */
    private function sourceBreakdown(string $from, string $to): array
    {
        $labels = [
            'direct' => 'مستقیم', 'ai' => 'هوش مصنوعی', 'referral' => 'سایت‌های دیگر',
            'search' => 'موتور جست‌وجو', 'social' => 'شبکه اجتماعی',
        ];

        return $this->breakdown($from, $to, 'traffic_channel', $labels);
    }

    /** @return list<array{key: string, label: string, total: int, percent: float}> */
    private function aiSourceBreakdown(string $from, string $to): array
    {
        $query = $this->sessions($from, $to)
            ->where('is_bot', false)
            ->where('traffic_channel', 'ai');

        $total = (clone $query)->count();

        return $query->select('traffic_source', DB::raw('COUNT(*) as total'))
            ->groupBy('traffic_source')
            ->orderByDesc('total')
            ->get()
            ->map(fn (AnalyticsSession $row): array => [
                'key' => (string) ($row->traffic_source ?? 'other'),
                'label' => (string) ($row->traffic_source ?? 'سایر'),
                'total' => (int) $row->getAttribute('total'),
                'percent' => $this->percentage((int) $row->getAttribute('total'), max($total, 1)),
            ])->all();
    }

    /** @return list<array{key: string, label: string, total: int, percent: float}> */
    private function deviceBreakdown(string $from, string $to): array
    {
        return $this->breakdown($from, $to, 'device_type', [
            'desktop' => 'دسکتاپ', 'mobile' => 'موبایل', 'tablet' => 'تبلت',
        ]);
    }

    /** @param array<string, string> $labels
     * @return list<array{key: string, label: string, total: int, percent: float}>
     */
    private function breakdown(string $from, string $to, string $column, array $labels): array
    {
        $query = $this->sessions($from, $to)->where('is_bot', false);
        $total = (clone $query)->count();

        return $query->select($column, DB::raw('COUNT(*) as total'))
            ->groupBy($column)
            ->orderByDesc('total')
            ->get()
            ->map(fn (AnalyticsSession $row): array => [
                'key' => (string) $row->getAttribute($column),
                'label' => $labels[(string) $row->getAttribute($column)] ?? (string) $row->getAttribute($column),
                'total' => (int) $row->getAttribute('total'),
                'percent' => $this->percentage((int) $row->getAttribute('total'), max($total, 1)),
            ])->all();
    }

    /** @return list<array{path: string, total: int}> */
    private function topPages(string $from, string $to): array
    {
        return $this->humanEvents($from, $to)
            ->where('analytics_events.event_type', AnalyticsEventType::PageView->value)
            ->select('analytics_events.page_path', DB::raw('COUNT(*) as total'))
            ->groupBy('analytics_events.page_path')
            ->orderByDesc('total')
            ->limit(12)
            ->get()
            ->map(fn (AnalyticsEvent $row): array => [
                'path' => $row->page_path,
                'total' => (int) $row->getAttribute('total'),
            ])->all();
    }

    /** @return array<string, mixed> */
    private function searchReport(string $from, string $to): array
    {
        $searches = $this->humanEvents($from, $to)
            ->where('analytics_events.event_type', AnalyticsEventType::Search->value);
        $total = (clone $searches)->count();
        $zeroTotal = (clone $searches)->where('analytics_events.result_count', 0)->count();

        $terms = (clone $searches)
            ->where('analytics_events.result_count', 0)
            ->whereNotNull('analytics_events.search_query')
            ->select('analytics_events.search_query', DB::raw('COUNT(*) as total'), DB::raw('COUNT(DISTINCT analytics_sessions.visitor_hash) as visitors'), DB::raw('MAX(analytics_events.occurred_at) as last_seen_at'))
            ->groupBy('analytics_events.search_query')
            ->orderByDesc('total')
            ->limit(12)
            ->get()
            ->map(fn (AnalyticsEvent $row): array => [
                'query' => $row->search_query,
                'total' => (int) $row->getAttribute('total'),
                'visitors' => (int) $row->getAttribute('visitors'),
                'last_seen_at' => (string) $row->getAttribute('last_seen_at'),
            ])->all();

        $successful = (clone $searches)
            ->where('analytics_events.result_count', '>', 0)
            ->whereNotNull('analytics_events.search_query')
            ->select('analytics_events.search_query', DB::raw('COUNT(*) as total'), DB::raw('MAX(analytics_events.result_count) as result_count'))
            ->groupBy('analytics_events.search_query')
            ->orderByDesc('total')
            ->limit(8)
            ->get()
            ->map(fn (AnalyticsEvent $row): array => [
                'query' => $row->search_query,
                'total' => (int) $row->getAttribute('total'),
                'result_count' => (int) $row->getAttribute('result_count'),
            ])->all();

        return [
            'total' => $total,
            'zero_total' => $zeroTotal,
            'zero_rate' => $this->percentage($zeroTotal, max($total, 1)),
            'zero_terms' => $terms,
            'successful' => $successful,
        ];
    }

    /** @return list<array{key: string, label: string, visitors: int, rate: float}> */
    private function funnel(string $from, string $to): array
    {
        $steps = [
            AnalyticsEventType::PageView->value => 'بازدیدکننده',
            AnalyticsEventType::ProductView->value => 'مشاهده محصول',
            AnalyticsEventType::AddToCart->value => 'افزودن به سبد',
            AnalyticsEventType::CheckoutStarted->value => 'شروع ثبت سفارش',
            AnalyticsEventType::OrderCreated->value => 'ثبت سفارش',
        ];
        $base = max($this->uniqueVisitors($from, $to), 1);

        return collect($steps)->map(function (string $label, string $type) use ($from, $to, $base): array {
            $visitors = $this->uniqueVisitors($from, $to, AnalyticsEventType::from($type));

            return [
                'key' => $type,
                'label' => $label,
                'visitors' => $visitors,
                'rate' => $this->percentage($visitors, $base),
            ];
        })->values()->all();
    }

    /** @return array{counts: list<array{type: string, label: string, total: int}>, latest: Collection<int, AnalyticsEvent>} */
    private function frictionReport(string $from, string $to): array
    {
        $labels = [
            AnalyticsEventType::JavascriptError->value => 'خطای جاوااسکریپت',
            AnalyticsEventType::PageNotFound->value => 'صفحه ۴۰۴',
            AnalyticsEventType::RageClick->value => 'کلیک عصبی',
            AnalyticsEventType::CheckoutFailed->value => 'خطای ثبت سفارش',
        ];

        $counts = $this->humanEvents($from, $to)
            ->whereIn('analytics_events.event_type', array_keys($labels))
            ->select('analytics_events.event_type', DB::raw('COUNT(*) as total'))
            ->groupBy('analytics_events.event_type')
            ->orderByDesc('total')
            ->get()
            ->map(fn (AnalyticsEvent $row): array => [
                'type' => $row->event_type->value,
                'label' => $labels[$row->event_type->value],
                'total' => (int) $row->getAttribute('total'),
            ])->all();

        $latest = AnalyticsEvent::query()
            ->with('session:id,device_type')
            ->whereBetween('event_date', [$from, $to])
            ->whereIn('event_type', array_keys($labels))
            ->whereHas('session', fn (Builder $query): Builder => $query->where('is_bot', false))
            ->latest('occurred_at')
            ->limit(15)
            ->get();

        return compact('counts', 'latest');
    }

    private function humanEvents(string $from, string $to): Builder
    {
        return AnalyticsEvent::query()
            ->join('analytics_sessions', 'analytics_sessions.id', '=', 'analytics_events.analytics_session_id')
            ->whereBetween('analytics_events.event_date', [$from, $to])
            ->where('analytics_sessions.is_bot', false);
    }

    private function sessions(string $from, string $to): Builder
    {
        $timezone = (string) config('analytics.timezone');
        $start = CarbonImmutable::parse($from, $timezone)->startOfDay()->utc();
        $end = CarbonImmutable::parse($to, $timezone)->endOfDay()->utc();

        return AnalyticsSession::query()->whereBetween('started_at', [$start, $end]);
    }

    /** @return list<string> */
    private function frictionTypes(): array
    {
        return [
            AnalyticsEventType::JavascriptError->value,
            AnalyticsEventType::PageNotFound->value,
            AnalyticsEventType::RageClick->value,
        ];
    }

    private function percentage(int $part, int $total): float
    {
        return round(($part / max($total, 1)) * 100, 1);
    }

    private function change(int $current, int $previous): float
    {
        if ($previous === 0) {
            return $current === 0 ? 0.0 : 100.0;
        }

        return round((($current - $previous) / $previous) * 100, 1);
    }
}
