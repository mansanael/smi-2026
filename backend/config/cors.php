<?php

return [
    'paths' => ['api/*'],
    'allowed_methods' => ['*'],
    'allowed_origins' => array_values(array_filter(array_merge(
        [env('FRONTEND_URL')],
        explode(',', (string) env('CORS_ORIGINES_SUPPLEMENTAIRES', '')),
        env('APP_ENV') === 'local' ? ['http://localhost:5173', 'http://127.0.0.1:5173'] : []
    ))),
    'allowed_origins_patterns' => [],
    'allowed_headers' => ['*'],
    'exposed_headers' => ['Content-Disposition'],
    'max_age' => 3600,
    'supports_credentials' => false,
];
