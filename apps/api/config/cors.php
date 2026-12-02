<?php

// SRS-35: same-origin tidak perlu CORS; lintas origin hanya origin web RKAP.
$origin = trim((string) env('RKAP_WEB_ORIGIN', ''));

return [
    'paths' => ['api/v1/*'],
    'allowed_methods' => ['GET', 'POST', 'PUT', 'DELETE', 'OPTIONS', 'HEAD'],
    'allowed_origins' => [],
    'allowed_origins_patterns' => preg_match('~^https?://[a-z0-9.-]+(?::[0-9]+)?$~iD', $origin)
        ? ['~^'.preg_quote($origin, '~').'$~D'] : [],
    'allowed_headers' => ['Accept', 'Authorization', 'Content-Type'],
    'exposed_headers' => ['Content-Disposition'],
    'max_age' => 0,
    'supports_credentials' => false,
];
