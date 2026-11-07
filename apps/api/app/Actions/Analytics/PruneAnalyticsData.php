<?php

namespace App\Actions\Analytics;

use App\Models\AnalyticsDailySummary;
use App\Models\AnalyticsEvent;
use App\Models\AnalyticsSession;

class PruneAnalyticsData
{
    /** @return array{events: int, sessions: int, summaries: int} */
    public function handle(): array
    {
        $events = AnalyticsEvent::query()
            ->where('occurred_at', '<', now()->subDays((int) config('analytics.raw_retention_days')))
            ->delete();

        $sessions = AnalyticsSession::query()
            ->where('last_seen_at', '<', now()->subDays((int) config('analytics.raw_retention_days')))
            ->whereDoesntHave('events')
            ->delete();

        $summaries = AnalyticsDailySummary::query()
            ->where('summary_date', '<', now()->subDays((int) config('analytics.summary_retention_days'))->toDateString())
            ->delete();

        return compact('events', 'sessions', 'summaries');
    }
}
