<?php

namespace App\Http\Controllers;

use App\Http\ApiResponse;
use App\Integrasi\McpClient;
use App\Models\McpCallLog;
use Illuminate\Http\JsonResponse;

// API-06, ENT-31, NFR-10
final class IntegrasiController
{
    public function status(): JsonResponse
    {
        $log = McpCallLog::where('server', McpClient::SERVER);
        $ok = (clone $log)->where('status', 'ok')->latest('pada')->first();
        $galat = $log->whereIn('status', ['galat', 'timeout'])->latest('pada')->first();

        return ApiResponse::success([[
            'server' => McpClient::SERVER,
            'terakhir_sukses_pada' => $ok?->pada->toISOString(),
            'galat_terakhir' => $galat?->pesan_galat,
        ]]);
    }
}
