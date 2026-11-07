<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable([
    'session_hash', 'visitor_hash', 'user_id', 'landing_path', 'referrer_host',
    'traffic_channel', 'traffic_source', 'device_type', 'browser',
    'operating_system', 'is_bot', 'started_at', 'last_seen_at',
])]
class AnalyticsSession extends Model
{
    public function events(): HasMany
    {
        return $this->hasMany(AnalyticsEvent::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    protected function casts(): array
    {
        return [
            'is_bot' => 'boolean',
            'started_at' => 'datetime',
            'last_seen_at' => 'datetime',
        ];
    }
}
