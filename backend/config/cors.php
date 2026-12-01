<?php

$base = trim((string) env('TENANCY_BASE_DOMAIN', ''), '.');

return [
    'paths' => ['api/*'],
    'allowed_methods' => ['GET', 'POST', 'PUT', 'PATCH', 'DELETE', 'OPTIONS'],
    'allowed_origins' => array_values(array_filter(array_map('trim', explode(',', (string) env('FRONTEND_URLS', 'http://localhost:5173'))))),
    // Tenant workspaces: https://<slug>.<base domain>
    'allowed_origins_patterns' => $base !== '' ? ['#^https://[a-z0-9-]+\.'.preg_quote($base, '#').'$#'] : [],
    'allowed_headers' => ['Authorization', 'Content-Type', 'Accept', 'X-Tenant', 'X-Request-Id', 'Idempotency-Key'],
    'exposed_headers' => ['X-Request-Id', 'Retry-After'],
    'max_age' => 600,
    // Bearer tokens only - browsers never send credentials (cookies) to the API.
    'supports_credentials' => false,
];
