<?php

namespace App\Http\Controllers;

use App\Http\ApiResponse;
use App\Integrasi\GalatMcp;
use App\Services\PemetaanDraf;
use App\Services\PemetaanSubkategori;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

// API-33..35, SRS-38, FR-PDO-06, BR-PGU-05, K-39.
final class PemetaanController
{
    public function __construct(private PemetaanSubkategori $pemetaan, private PemetaanDraf $draf) {}

    // API-33
    public function index(Request $request): JsonResponse
    {
        $data = $request->validate([
            'tahun' => 'required|integer|between:1900,9999',
            'unit' => 'required|string|max:64',
        ]);

        return $this->jalankan(fn (): array => $this->pemetaan->layar($request, $data['tahun'], $data['unit']));
    }

    // API-35
    public function dampak(Request $request, string $id): JsonResponse
    {
        $data = $request->validate(['subkategori_ref' => 'required|uuid']);

        return $this->jalankan(fn (): array => $this->pemetaan->dampak($request, $id, $data['subkategori_ref']));
    }

    // API-34
    public function pindahkan(Request $request, string $id): JsonResponse
    {
        $data = $request->validate([
            'subkategori_ref' => 'required|uuid',
            'alasan' => 'required|string|max:1000',
        ]);

        return $this->jalankan(
            fn (): array => $this->pemetaan->pindahkan($request, $id, $data['subkategori_ref'], $data['alasan']),
            'Pemetaan tersimpan; pagu sudah dihitung ulang.',
        );
    }

    // FR-IMP-05 — pemetaan pada versi draf, per kebun.
    public function draf(Request $request): JsonResponse
    {
        $data = $request->validate(['tahun' => 'required|integer|between:1900,9999', 'kebun' => 'nullable|string|max:64']);

        return $this->jalankan(fn (): array => $this->draf->layar($request, $data['tahun'], $data['kebun'] ?? null));
    }

    public function simpanDraf(Request $request): JsonResponse
    {
        $data = $request->validate(['baris' => 'required|array|min:1', 'baris.*' => 'uuid', 'subkategori_ref' => 'required|uuid']);

        return $this->jalankan(fn (): array => $this->draf->simpan($request, $data['baris'], $data['subkategori_ref']), 'Pemetaan tersimpan.');
    }

    /** @param callable():array<string,mixed> $aksi */
    private function jalankan(callable $aksi, ?string $pesan = null): JsonResponse
    {
        try {
            return ApiResponse::success($aksi(), $pesan);
        } catch (GalatMcp $e) {
            return ApiResponse::error($e->http === 502 ? 'ERR-MCP-02' : 'ERR-MCP-01', $e->getMessage(), $e->http);
        }
    }
}
