<?php

namespace App\Http\Controllers;

use App\Http\ApiResponse;
use App\Http\Requests\BandingVersiRequest;
use App\Http\Requests\BuatRevisiRequest;
use App\Services\RevisiRkap;
use Illuminate\Http\JsonResponse;

// API-54/55, BR-REV-01/02.
final class RevisiRkapController
{
    public function buat(BuatRevisiRequest $request, string $versi, RevisiRkap $service): JsonResponse
    {
        return ApiResponse::success($service->buat($request, $versi, $request->validated('alasan')), null, 201);
    }

    public function banding(BandingVersiRequest $request, string $a, string $b, RevisiRkap $service): JsonResponse
    {
        return ApiResponse::success($service->banding($request, $a, $b, $request->validated('tingkat', 'pusat')));
    }
}
