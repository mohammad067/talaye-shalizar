<?php

use App\Jobs\AggregateAnalyticsJob;
use App\Jobs\ExpireUnpaidOrdersJob;
use App\Jobs\MarkAbandonedCartsJob;
use App\Jobs\PruneAnalyticsJob;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Schedule::job(new MarkAbandonedCartsJob, 'maintenance')
    ->name('carts:mark-abandoned')
    ->everyFifteenMinutes()
    ->withoutOverlapping(10)
    ->onOneServer();

Schedule::job(new ExpireUnpaidOrdersJob, 'maintenance')
    ->name('orders:expire-unpaid')
    ->everyMinute()
    ->withoutOverlapping(10)
    ->onOneServer();

Schedule::job(new AggregateAnalyticsJob, 'maintenance')
    ->name('analytics:aggregate')
    ->everyTenMinutes()
    ->withoutOverlapping(10)
    ->onOneServer();

Schedule::job(new PruneAnalyticsJob, 'maintenance')
    ->name('analytics:prune')
    ->dailyAt('04:30')
    ->withoutOverlapping(60)
    ->onOneServer();

$workers = match (config('queue.default')) {
    'storefront' => ['database', 'redis'],
    'redis' => ['redis'],
    default => ['database'],
};

foreach ($workers as $worker) {
    Schedule::command("queue:monitor {$worker}:maintenance,{$worker}:notifications,{$worker}:default --max=100")
        ->name($worker === 'database' ? 'queue:monitor' : 'queue:monitor:redis')
        ->everyMinute()
        ->withoutOverlapping(5)
        ->onOneServer();
}

Schedule::command('queue:prune-failed --hours=720')
    ->name('queue:prune-failed')
    ->dailyAt('04:00')
    ->withoutOverlapping(30)
    ->onOneServer();

Schedule::command('queue:prune-batches --hours=48 --unfinished=72 --cancelled=72')
    ->name('queue:prune-batches')
    ->dailyAt('04:15')
    ->withoutOverlapping(30)
    ->onOneServer();
