<?php

namespace App\Observers;

use App\Services\Catalog\CatalogCache;
use Illuminate\Contracts\Events\ShouldHandleEventsAfterCommit;

final class CatalogObserver implements ShouldHandleEventsAfterCommit
{
    public function saved(): void
    {
        CatalogCache::invalidate();
    }

    public function deleted(): void
    {
        CatalogCache::invalidate();
    }
}
