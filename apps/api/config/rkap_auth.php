<?php

// SRS-05, PDO-API-01
return [
    'driver' => env('AUTH_DRIVER', 'pdo'),
    'access_token' => env('PDO_INTEGRASI_RKAP_TOKEN'),
    'pdo_url' => env('PDO_URL'),
    'fake_password' => env('AUTH_FAKE_PASSWORD'),
];
