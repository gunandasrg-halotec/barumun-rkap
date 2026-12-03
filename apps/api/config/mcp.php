<?php

// SRS-20, MCP-01..03, MCP-05..07
return [
    'fake' => env('MCP_FAKE', false),
    'timeout' => (float) env('MCP_TIMEOUT', 8),
    'timeout_layar' => (float) env('MCP_TIMEOUT_LAYAR', 3),
    'mekari' => ['url' => env('MCP_MEKARI_URL'), 'token' => env('MCP_MEKARI_TOKEN')],
    'pdo' => [
        'url' => env('MCP_PDO_URL'),
        'token' => env('MCP_PDO_TOKEN'),
    ],
    'panen' => [
        'url' => env('MCP_PANEN_URL'),
        'token' => env('MCP_PANEN_TOKEN'),
    ],
    'pmo' => [
        'url' => env('MCP_PMO_URL'),
        'token' => env('MCP_PMO_TOKEN'),
    ],
];
