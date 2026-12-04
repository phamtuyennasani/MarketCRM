<?php

declare(strict_types=1);

$officeOrigins = env('OFFICE_SPA_ORIGINS', 'http://localhost:5173,http://127.0.0.1:5173,http://localhost:3000');

return [
    'paths' => ['api/office/*', 'sanctum/csrf-cookie'],

    'allowed_methods' => ['*'],

    'allowed_origins' => array_values(array_filter(array_map('trim', explode(',', is_string($officeOrigins) ? $officeOrigins : '')))),

    'allowed_origins_patterns' => [],

    'allowed_headers' => ['*'],

    'exposed_headers' => ['X-Request-ID', 'X-Content-SHA256', 'Retry-After'],

    'max_age' => 0,

    'supports_credentials' => true,
];
