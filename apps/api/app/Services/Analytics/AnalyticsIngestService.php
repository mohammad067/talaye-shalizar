<?php

namespace App\Services\Analytics;

use App\Enums\AnalyticsEventType;
use App\Models\AnalyticsEvent;
use App\Models\AnalyticsSession;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Throwable;

class AnalyticsIngestService
{
    public function __construct(
        private readonly TrafficClassifier $trafficClassifier,
        private readonly UserAgentClassifier $userAgentClassifier,
    ) {}

    /**
     * @param  array{visitorId: string, sessionId: string, referrer?: ?string, events: list<array<string, mixed>>}  $payload
     */
    public function ingest(array $payload, Request $request): int
    {
        if (! config('analytics.enabled')) {
            return 0;
        }

        return DB::transaction(function () use ($payload, $request): int {
            $session = $this->resolveSession($payload, $request);
            $rows = [];

            foreach ($payload['events'] as $event) {
                $properties = is_array($event['properties'] ?? null) ? $event['properties'] : [];
                $occurredAt = $this->occurredAt((string) $event['occurredAt']);
                $eventType = AnalyticsEventType::from((string) $event['type']);
                $searchQuery = $eventType === AnalyticsEventType::Search
                    ? $this->searchQuery($properties['searchQuery'] ?? null)
                    : null;
                $eventIdentity = $searchQuery === null
                    ? (string) $event['id']
                    : 'search:'.Str::lower($searchQuery).':'.(((int) ($properties['resultCount'] ?? 0)) === 0 ? 'empty' : 'success');

                $rows[] = [
                    'analytics_session_id' => $session->id,
                    'event_hash' => $this->hash($payload['sessionId'].':'.$eventIdentity),
                    'event_type' => $eventType->value,
                    'page_path' => $this->path((string) $event['path']),
                    'subject_type' => $this->plainText($properties['subjectType'] ?? null, 30),
                    'subject_id' => $this->plainText($properties['subjectId'] ?? null, 64),
                    'search_query' => $searchQuery,
                    'result_count' => isset($properties['resultCount']) ? (int) $properties['resultCount'] : null,
                    'element_label' => Str::limit($this->safeError($properties['elementLabel'] ?? null) ?? '', 200, '') ?: null,
                    'error_message' => $this->safeError($properties['errorMessage'] ?? null),
                    'metadata' => $this->metadata($properties),
                    'event_date' => $occurredAt->setTimezone((string) config('analytics.timezone'))->toDateString(),
                    'occurred_at' => $occurredAt,
                    'created_at' => now(),
                ];
            }

            $inserted = AnalyticsEvent::query()->insertOrIgnore($rows);
            $session->forceFill(['last_seen_at' => now()])->save();

            return $inserted;
        });
    }

    /** @param array{visitorId: string, sessionId: string, referrer?: ?string, events: list<array<string, mixed>>} $payload */
    private function resolveSession(array $payload, Request $request): AnalyticsSession
    {
        $firstEvent = $payload['events'][0];
        $traffic = $this->trafficClassifier->classify($payload['referrer'] ?? null);
        $userAgent = $this->userAgentClassifier->classify($request->userAgent());

        return AnalyticsSession::query()->firstOrCreate(
            ['session_hash' => $this->hash($payload['sessionId'])],
            [
                'visitor_hash' => $this->hash($payload['visitorId']),
                'landing_path' => $this->path((string) $firstEvent['path']),
                'referrer_host' => $traffic['host'],
                'traffic_channel' => $traffic['channel'],
                'traffic_source' => $traffic['source'],
                'device_type' => $userAgent['device'],
                'browser' => $userAgent['browser'],
                'operating_system' => $userAgent['os'],
                'is_bot' => $userAgent['is_bot'],
                'started_at' => now(),
                'last_seen_at' => now(),
            ],
        );
    }

    private function occurredAt(string $value): CarbonImmutable
    {
        try {
            $occurredAt = CarbonImmutable::parse($value)->utc();
        } catch (Throwable) {
            return CarbonImmutable::now('UTC');
        }

        if ($occurredAt->isBefore(now()->subDay()) || $occurredAt->isAfter(now()->addMinutes(5))) {
            return CarbonImmutable::now('UTC');
        }

        return $occurredAt;
    }

    private function path(string $value): string
    {
        $path = parse_url($value, PHP_URL_PATH);

        return Str::limit(is_string($path) && str_starts_with($path, '/') ? $path : '/', 500, '');
    }

    private function searchQuery(mixed $value): ?string
    {
        $query = $this->plainText($value, 150);

        if ($query === null
            || preg_match('/[\pL\pN._%+-]+@[\pL\pN.-]+\.[A-Za-z]{2,}/u', $query) === 1
            || preg_match('/\d{7,}/', $query) === 1) {
            return null;
        }

        return str_replace(['ي', 'ك'], ['ی', 'ک'], $query);
    }

    private function safeError(mixed $value): ?string
    {
        $message = $this->plainText($value, 1000);

        if ($message === null) {
            return null;
        }

        $message = preg_replace('/[\pL\pN._%+-]+@[\pL\pN.-]+\.[A-Za-z]{2,}/u', '[email]', $message) ?? $message;
        $message = preg_replace('/\d{7,}/', '[number]', $message) ?? $message;
        $message = preg_replace('/https?:\/\/\S+/i', '[url]', $message) ?? $message;

        return Str::limit($message, 500, '');
    }

    private function plainText(mixed $value, int $limit): ?string
    {
        if (! is_string($value)) {
            return null;
        }

        $value = trim(preg_replace('/\s+/u', ' ', strip_tags($value)) ?? '');

        return $value === '' ? null : Str::limit($value, $limit, '');
    }

    /** @param array<string, mixed> $properties */
    private function metadata(array $properties): ?string
    {
        $metadata = array_filter([
            'click_count' => isset($properties['clickCount']) ? (int) $properties['clickCount'] : null,
            'x_percent' => isset($properties['xPercent']) ? round((float) $properties['xPercent'], 1) : null,
            'y_percent' => isset($properties['yPercent']) ? round((float) $properties['yPercent'], 1) : null,
            'viewport_width' => isset($properties['viewportWidth']) ? (int) $properties['viewportWidth'] : null,
            'viewport_height' => isset($properties['viewportHeight']) ? (int) $properties['viewportHeight'] : null,
        ], static fn (mixed $value): bool => $value !== null);

        return $metadata === [] ? null : json_encode($metadata, JSON_THROW_ON_ERROR);
    }

    private function hash(string $value): string
    {
        return hash_hmac('sha256', $value, (string) config('app.key'));
    }
}
