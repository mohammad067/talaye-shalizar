<?php

namespace App\Providers;

use App\Models\Category;
use App\Models\Product;
use App\Models\ProductImage;
use App\Models\ProductVariant;
use App\Observers\CatalogObserver;
use App\Observers\ProductImageObserver;
use App\Support\ApiRateLimits;
use Illuminate\Cache\Events\CacheFailedOver;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Queue\Events\JobFailed;
use Illuminate\Queue\Events\QueueBusy;
use Illuminate\Queue\Events\QueueFailedOver;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(ApiRateLimits $limits): void
    {
        if (config('app.force_https')) {
            URL::forceScheme('https');
        }

        Model::preventLazyLoading(! $this->app->isProduction());
        ProductImage::observe(ProductImageObserver::class);
        foreach ([Product::class, ProductVariant::class, ProductImage::class, Category::class] as $model) {
            $model::observe(CatalogObserver::class);
        }

        Event::listen(function (CacheFailedOver $event): void {
            Log::warning('Cache store unavailable. Using fallback.', [
                'store' => $event->storeName, 'reason' => $event->exception::class,
            ]);
        });
        Event::listen(function (QueueFailedOver $event): void {
            Log::warning('Queue unavailable. Using fallback.', [
                'connection' => $event->connectionName, 'reason' => $event->exception::class,
            ]);
        });

        RateLimiter::for('storefront', $limits->storefront(...));
        RateLimiter::for('customer', $limits->customer(...));

        Queue::failing(function (JobFailed $event): void {
            Log::critical('A queued job permanently failed.', [
                'connection' => $event->connectionName,
                'queue' => $event->job->getQueue(),
                'job_id' => $event->job->getJobId(),
                'job_name' => $event->job->resolveName(),
                'attempts' => $event->job->attempts(),
                'exception_class' => $event->exception::class,
            ]);
        });

        Event::listen(function (QueueBusy $event): void {
            Log::warning('Queue backlog exceeded its configured threshold.', [
                'connection' => $event->connectionName,
                'queue' => $event->queue,
                'size' => $event->size,
            ]);
        });
    }
}
