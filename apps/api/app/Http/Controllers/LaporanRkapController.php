<?php

namespace App\Http\Controllers;

use App\Http\ApiResponse;
use App\Services\LaporanRkap;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

// API-60..64, SRS-30/31.
final class LaporanRkapController
{
    public function __construct(private LaporanRkap $laporan) {}

    public function dasbor(Request $request): JsonResponse
    {
        return ApiResponse::success($this->laporan->dasbor($request, $this->tahun($request)));
    }

    public function serapan(Request $request): JsonResponse
    {
        $d = $request->validate(['unit' => 'sometimes|required|string|max:64']);

        return ApiResponse::success($this->laporan->serapan($request, $this->tahun($request), $d['unit'] ?? null, $this->bulan($request)));
    }

    public function produksi(Request $request): JsonResponse
    {
        $d = $request->validate(['unit' => 'required|string|max:64']);

        return ApiResponse::success($this->laporan->produksi($request, $this->tahun($request), $d['unit']));
    }

    public function arusKas(Request $request): JsonResponse
    {
        $d = $request->validate([
            'filter' => ['sometimes', 'required', 'string', 'regex:/^(semua|ho|(?:kebun|unit):[A-Z0-9_-]{1,40})$/iD'],
            'rinci_unit' => 'sometimes|required|boolean',
        ]);

        return ApiResponse::success($this->laporan->arusKas($request, $this->tahun($request), strtolower($d['filter'] ?? 'semua'),
            $this->bulan($request), (bool) ($d['rinci_unit'] ?? false)));
    }

    public function konsolidasi(Request $request): JsonResponse
    {
        $d = $request->validate(['tingkat' => 'sometimes|required|in:pusat,kategori,subkategori']);

        return ApiResponse::success($this->laporan->konsolidasi($request, $this->tahun($request), $d['tingkat'] ?? 'pusat'));
    }

    private function tahun(Request $request): int
    {
        return $request->validate(['tahun' => 'sometimes|required|integer|between:1900,9999'])['tahun']
            ?? DB::table('tahun_anggaran')->where('status', 'dibuka')->max('tahun') ?? now()->year;
    }

    private function bulan(Request $request): int
    {
        return $request->validate(['bulan_sd' => 'sometimes|required|integer|between:1,12'])['bulan_sd'] ?? now()->month;
    }
}
