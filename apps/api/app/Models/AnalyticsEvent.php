<?php

namespace App\Models;

use App\Enums\AnalyticsEventType;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'analytics_session_id', 'event_hash', 'event_type', 'page_path',
    'subject_type', 'subject_id', 'search_query', 'result_count',
    'element_label', 'error_message', 'metadata', 'event_date', 'occurred_at',
])]
class AnalyticsEvent extends Model
{
    public const UPDATED_AT = null;

    public function session(): BelongsTo
    {
        return $this->belongsTo(AnalyticsSession::class, 'analytics_session_id');
    }

    protected function casts(): array
    {
        return [
            'event_type' => AnalyticsEventType::class,
            'metadata' => 'array',
            'occurred_at' => 'datetime',
        ];
    }
}
