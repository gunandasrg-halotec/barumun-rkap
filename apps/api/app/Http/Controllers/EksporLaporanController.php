<?php

namespace App\Http\Controllers;

use App\Http\ApiResponse;
use App\Http\Requests\BuatEksporRequest;
use App\Services\EksporLaporan;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\StreamedResponse;

// API-65, JOB-04.
final class EksporLaporanController
{
    public function __construct(private readonly EksporLaporan $ekspor) {}

    public function buat(BuatEksporRequest $request): JsonResponse
    {
        $id = $this->ekspor->buat($request, $request->validated());

        return ApiResponse::success($this->ekspor->status($request->user(), $id), null, 202);
    }

    public function status(Request $request, string $id): JsonResponse
    {
        return ApiResponse::success($this->ekspor->status($request->user(), $id));
    }

    public function unduh(Request $request, string $id): StreamedResponse
    {
        return $this->ekspor->unduh($request->user(), $id);
    }
}
