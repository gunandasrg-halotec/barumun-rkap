<?php

namespace App\Http\Controllers;

use App\Http\ApiResponse;
use App\Services\AnggaranTahunan;
use App\Services\LaporanRkap;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

// API-60..64, API-70, SRS-30/31/37.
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

    // API-70, SRS-37, FR-LAP-08.
    public function anggaranTahunan(Request $request, AnggaranTahunan $anggaran): JsonResponse
    {
        $d = $request->validate([
            'filter' => ['sometimes', 'required', 'string', 'regex:/^(semua|ho|ternak|(?:kebun|unit):[A-Z0-9_-]{1,40})$/iD'],
            'tampilan' => 'sometimes|required|in:pos,unit,bulan',
            'rinci' => ['sometimes', 'required', 'string', 'max:4'],
        ]);
        $filter = strtolower($d['filter'] ?? 'semua');
        $tampilan = $d['tampilan'] ?? 'pos';
        // SRS-37: kolom per unit hanya untuk konsolidasi atau satu kebun.
        abort_if($tampilan === 'unit' && ! ($filter === 'semua' || str_starts_with($filter, 'kebun:')), 422);

        return ApiResponse::success($anggaran->laporan($request, $this->tahun($request), $filter, $tampilan, $d['rinci'] ?? null));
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
