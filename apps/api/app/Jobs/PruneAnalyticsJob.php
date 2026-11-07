<?php

namespace App\Jobs;

use App\Actions\Analytics\PruneAnalyticsData;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

class PruneAnalyticsJob implements ShouldBeUnique, ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public int $timeout = 300;

    public int $uniqueFor = 3600;

    public function __construct()
    {
        $this->onQueue('maintenance');
    }

    public function backoff(): int
    {
        return 300;
    }

    public function uniqueId(): string
    {
        return 'analytics:prune';
    }

    public function handle(PruneAnalyticsData $prune): void
    {
        $prune->handle();
    }
}
