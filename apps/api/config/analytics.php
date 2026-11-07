<?php

return [
    'enabled' => (bool) env('ANALYTICS_ENABLED', true),
    'timezone' => env('ANALYTICS_TIMEZONE', 'Asia/Tehran'),
    'raw_retention_days' => (int) env('ANALYTICS_RAW_RETENTION_DAYS', 90),
    'summary_retention_days' => (int) env('ANALYTICS_SUMMARY_RETENTION_DAYS', 730),
    'internal_hosts' => array_values(array_filter(array_map(
        trim(...),
        explode(',', (string) env('ANALYTICS_INTERNAL_HOSTS', 'localhost,127.0.0.1')),
    ))),
];
