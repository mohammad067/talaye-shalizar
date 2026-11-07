<?php

namespace App\Jobs;

use App\Actions\Analytics\AggregateAnalyticsDay;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

class AggregateAnalyticsJob implements ShouldBeUnique, ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public int $timeout = 120;

    public int $uniqueFor = 600;

    public function __construct()
    {
        $this->onQueue('maintenance');
    }

    /** @return list<int> */
    public function backoff(): array
    {
        return [30, 90, 180];
    }

    public function uniqueId(): string
    {
        return 'analytics:aggregate';
    }

    public function handle(AggregateAnalyticsDay $aggregate): void
    {
        $timezone = (string) config('analytics.timezone');
        $aggregate->handle(now($timezone)->toDateString());
        $aggregate->handle(now($timezone)->subDay()->toDateString());
    }
}
