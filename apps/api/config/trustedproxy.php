<?php

return [
    // Only the immediate, controlled proxies may supply the client IP.
    'proxies' => array_values(array_filter(
        array_map('trim', explode(',', (string) env('TRUSTED_PROXIES', ''))),
        static fn (string $ip): bool => filter_var($ip, FILTER_VALIDATE_IP) !== false,
    )),
];
