<?php

$defaultOrigins = ['http://localhost:9000', 'http://localhost:9201'];
$rawOrigins = (string) env('LARISSAMA_CORS_ALLOWED_ORIGINS', '');
$additionalOrigins = array_filter(array_map(
    static fn (string $origin): string => trim($origin),
    explode(',', $rawOrigins),
));

$allowedOrigins = array_values(array_unique(array_merge($defaultOrigins, $additionalOrigins)));

return [
    'paths' => ['api/*', 'sanctum/csrf-cookie'],
    'allowed_methods' => ['GET', 'POST', 'PATCH', 'OPTIONS'],
    'allowed_origins' => $allowedOrigins,
    'allowed_origins_patterns' => [],
    'allowed_headers' => ['Accept', 'Authorization', 'Content-Type', 'Idempotency-Key'],
    'exposed_headers' => ['Date'],
    'max_age' => 600,
    'supports_credentials' => false,
];
