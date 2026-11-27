<?php

namespace App\Http\Controllers;

use App\Http\ApiResponse;
use App\Http\Requests\KonfirmasiImporRequest;
use App\Http\Requests\UnggahImporRequest;
use App\Services\AlurImpor;
use App\Services\Impor\TemplatExcel;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;

// API-40..44, FR-IMP-01..07
final class ImporExcelController
{
    public function __construct(private readonly AlurImpor $alur) {}

    public function templat(string $jenis, TemplatExcel $templat): BinaryFileResponse|StreamedResponse
    {
        return $templat->unduh($jenis);
    }

    public function unggah(UnggahImporRequest $request, string $versi, string $unit): JsonResponse
    {
        return ApiResponse::success($this->alur->unggah($request, $versi, $unit), status: 202);
    }

    public function riwayat(Request $request, string $versi, string $unit): JsonResponse
    {
        return ApiResponse::success($this->alur->riwayat($request, $versi, $unit));
    }

    public function pratinjau(Request $request, string $batch): JsonResponse
    {
        return ApiResponse::success($this->alur->pratinjau($request, $batch));
    }

    public function unduh(Request $request, string $batch): StreamedResponse
    {
        return $this->alur->unduh($request, $batch);
    }

    public function konfirmasi(KonfirmasiImporRequest $request, string $batch): JsonResponse
    {
        return ApiResponse::success($this->alur->konfirmasi($request, $batch, $request->validated()));
    }

    public function simpan(Request $request, string $batch): JsonResponse
    {
        return ApiResponse::success($this->alur->simpan($request, $batch));
    }

    public function batalkan(Request $request, string $batch): JsonResponse
    {
        return ApiResponse::success($this->alur->batalkan($request, $batch));
    }
}
