<?php

namespace Tests\Support;

use Closure;
use Illuminate\Support\Facades\DB;

trait AssertsQueryBudget
{
    /**
     * @template T
     *
     * @param  Closure(): T  $action
     * @return T
     */
    private function withinQueryBudget(int $maxQueries, Closure $action, ?int $maxReads = null): mixed
    {
        DB::flushQueryLog();
        DB::enableQueryLog();
        try {
            $result = $action();
            $queries = collect(DB::getQueryLog());
        } finally {
            DB::disableQueryLog();
            DB::flushQueryLog();
        }

        if ($maxReads !== null) {
            $reads = $queries->filter(fn (array $entry) => str_starts_with($entry['query'], 'select'));
            $this->assertLessThanOrEqual($maxReads, $reads->count(), 'Too many SELECT statements.');
        }
        $this->assertLessThanOrEqual($maxQueries, $queries->count(), 'Too many database queries.');

        return $result;
    }
}
