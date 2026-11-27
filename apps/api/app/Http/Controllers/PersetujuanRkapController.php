<?php

namespace App\Http\Controllers;

use App\Http\ApiResponse;
use App\Http\Requests\TolakRkapRequest;
use App\Services\PersetujuanRkap;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

// API-50..53, FR-APR-01..03.
final class PersetujuanRkapController
{
    public function __construct(private PersetujuanRkap $persetujuan) {}

    public function daftar(Request $request): JsonResponse
    {
        return ApiResponse::success($this->persetujuan->daftar($request));
    }

    public function ajukan(Request $request, string $versi): JsonResponse
    {
        return ApiResponse::success($this->persetujuan->transisi($request, $versi, 'ajukan'));
    }

    public function setujui(Request $request, string $versi): JsonResponse
    {
        return ApiResponse::success($this->persetujuan->transisi($request, $versi, 'setuju'));
    }

    public function tolak(TolakRkapRequest $request, string $versi): JsonResponse
    {
        return ApiResponse::success($this->persetujuan->transisi($request, $versi, 'tolak', $request->validated('alasan')));
    }

    public function riwayat(Request $request, string $versi): JsonResponse
    {
        return ApiResponse::success($this->persetujuan->riwayat($request, $versi));
    }
}
