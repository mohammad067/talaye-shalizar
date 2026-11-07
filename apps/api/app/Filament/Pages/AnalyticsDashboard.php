<?php

namespace App\Filament\Pages;

use App\Services\Analytics\AnalyticsReportService;
use BackedEnum;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use UnitEnum;

class AnalyticsDashboard extends Page
{
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedPresentationChartLine;

    protected static ?string $navigationLabel = 'آمار و رفتار کاربران';

    protected static ?string $title = 'آمار و رفتار کاربران';

    protected static ?string $slug = 'analytics-dashboard';

    protected static string|UnitEnum|null $navigationGroup = 'گزارش‌ها';

    protected static ?int $navigationSort = 60;

    protected string $view = 'filament.pages.analytics-dashboard';

    public int $days = 7;

    public function updatedDays(mixed $value): void
    {
        $days = (int) $value;
        $this->days = in_array($days, [7, 14, 30], true) ? $days : 7;
    }

    /** @return array<string, mixed> */
    protected function getViewData(): array
    {
        return [
            'report' => app(AnalyticsReportService::class)->dashboard($this->days),
        ];
    }
}
