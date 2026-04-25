<?php

return [
    // Only apply CORS to API routes.
    'paths' => ['api/*'],

    'allowed_methods' => ['GET', 'POST', 'OPTIONS'],

    // Comma-separated list in .env (CORS_ALLOWED_ORIGINS). Falls back to the
    // main production website.
    'allowed_origins' => array_filter(array_map(
        'trim',
        explode(',', env('CORS_ALLOWED_ORIGINS', 'https://catcomputerpoint.com,https://www.catcomputerpoint.com'))
    )),

    'allowed_origins_patterns' => [],

    'allowed_headers' => ['Content-Type', 'Accept', 'Authorization', 'X-Requested-With', 'X-Admin-Token'],

    'exposed_headers' => [],

    'max_age' => 0,

    'supports_credentials' => false,
];
