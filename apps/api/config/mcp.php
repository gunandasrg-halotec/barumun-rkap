<?php

// SRS-20, MCP-01..03
return [
    'fake' => env('MCP_FAKE', false),
    'timeout' => (float) env('MCP_TIMEOUT', 8),
    'timeout_layar' => (float) env('MCP_TIMEOUT_LAYAR', 3),
    'pdo' => [
        'url' => env('MCP_PDO_URL'),
        'token' => env('MCP_PDO_TOKEN'),
    ],
];
