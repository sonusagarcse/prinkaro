<?php

$envOrigins = array_values(array_filter(array_map('trim', explode(',', (string) env('CORS_ALLOWED_ORIGINS', '')))));

if (empty($envOrigins)) {
    $appUrl = (string) env('APP_URL', 'http://localhost');
    $parsed = parse_url($appUrl);
    $scheme = $parsed['scheme'] ?? 'https';
    $host = $parsed['host'] ?? 'localhost';
    $port = isset($parsed['port']) ? ':' . $parsed['port'] : '';

    $envOrigins = array_values(array_unique(array_filter([
        "{$scheme}://{$host}{$port}",
        str_starts_with($host, 'www.') ? "{$scheme}://" . substr($host, 4) . "{$port}" : "{$scheme}://www.{$host}{$port}",
        'http://localhost',
        'http://127.0.0.1',
    ])));
}

return [
    'paths' => ['api/*', 'sanctum/csrf-cookie'],

    'allowed_methods' => ['GET', 'POST', 'PUT', 'PATCH', 'DELETE', 'OPTIONS'],

    'allowed_origins' => $envOrigins,

    'allowed_origins_patterns' => [
        '#^http://(localhost|127\.0\.0\.1)(:\d+)?$#',
    ],

    'allowed_headers' => ['*'],

    'exposed_headers' => [],

    'max_age' => 3600,

    'supports_credentials' => false,
];
