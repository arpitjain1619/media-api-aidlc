<?php

$rawOrigins = env('CORS_ALLOWED_ORIGINS', '');

if ($rawOrigins !== '') {
    $allowedOrigins = array_filter(array_map('trim', explode(',', $rawOrigins)));
} elseif (env('APP_ENV', 'production') === 'local') {
    // Local default — fail-open for developer convenience (BR-05)
    $allowedOrigins = ['http://localhost', 'http://127.0.0.1', 'http://localhost:8080'];
} else {
    // Production fail-closed — no cross-origin requests permitted (BR-05, SECURITY-08)
    $allowedOrigins = [];
}

return [
    'paths'                    => ['api/*', 'v1/*', 'docs/*'],
    'allowed_methods'          => ['GET', 'POST', 'OPTIONS'],
    'allowed_origins'          => array_values($allowedOrigins),
    'allowed_origins_patterns' => [],
    'allowed_headers'          => ['Content-Type', 'Authorization', 'X-Request-ID'],
    'exposed_headers'          => ['X-Request-ID'],
    'max_age'                  => 86400,
    'supports_credentials'     => false,
];
