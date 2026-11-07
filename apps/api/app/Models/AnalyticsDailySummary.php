<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

#[Fillable([
    'summary_date', 'page_views', 'unique_visitors', 'human_views', 'bot_views',
    'searches', 'zero_result_searches', 'javascript_errors', 'rage_clicks',
    'not_found_views', 'cart_additions', 'checkout_starts', 'orders_created',
    'sources', 'devices', 'top_pages', 'calculated_at',
])]
class AnalyticsDailySummary extends Model
{
    public $incrementing = false;

    public $timestamps = false;

    protected $primaryKey = 'summary_date';

    protected $keyType = 'string';

    protected function casts(): array
    {
        return [
            'sources' => 'array',
            'devices' => 'array',
            'top_pages' => 'array',
            'calculated_at' => 'datetime',
        ];
    }
}
