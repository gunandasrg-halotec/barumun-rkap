<?php

namespace App\Http\Controllers;

use App\Domain\UnitRkap;
use App\Http\ApiResponse;
use App\Integrasi\GalatMcp;
use App\Integrasi\McpClient;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

// API-04/05, SRS-07, MCP-01..03
final class ReferensiController
{
    // API-07, ENT-01
    public function tahun(): JsonResponse
    {
        return ApiResponse::success(DB::table('tahun_anggaran')->orderByDesc('tahun')->get(['tahun', 'status']));
    }

    public function unit(Request $request, McpClient $mcp): JsonResponse
    {
        try {
            $unit = $mcp->panggil('list_units');
            $kebun = $mcp->panggil('list_estates');
        } catch (GalatMcp $e) {
            return $this->galat($e);
        }

        $pengguna = $request->user();
        // K-44: unit PDO yang bukan unit RKAP (SS-RPL) tidak ditawarkan di mana pun.
        $rkap = fn (array $row): bool => UnitRkap::dipakaiRkap($row['code']);
        $units = array_values(array_filter($unit['data'], $rkap));
        $estates = array_values(array_filter(array_map(fn (array $estate): array => [
            ...$estate, 'units' => array_values(array_filter($estate['units'], $rkap)),
        ], $kebun['data']), fn (array $estate): bool => $estate['units'] !== []));
        if (! $pengguna->punyaAksesSemuaUnit()) {
            $boleh = fn (array $row): bool => in_array($row['id'], $pengguna->unit_refs, true);
            $units = array_values(array_filter($units, $boleh));
            $estates = array_values(array_filter(array_map(fn (array $estate): array => [
                ...$estate, 'units' => array_values(array_filter($estate['units'], $boleh)),
            ], $estates), fn (array $estate): bool => $estate['units'] !== []));
        }

        // Jika kedua tool basi, tampilkan waktu paling lama agar tidak melebih-lebihkan kesegaran.
        $basi = array_filter([$unit['sumber_basi'], $kebun['sumber_basi']]);
        usort($basi, fn (array $a, array $b): int => strcmp($a['terakhir_sukses_pada'], $b['terakhir_sukses_pada']));

        return $this->sukses(['unit' => $units, 'kebun' => $estates], $basi[0] ?? null);
    }

    public function subkategori(Request $request, McpClient $mcp): JsonResponse
    {
        $nilai = $request->query('include_inactive');
        if ($nilai === 'true' || $nilai === 'false') {
            $request->merge(['include_inactive' => $nilai === 'true']);
        }
        $request->validate(['include_inactive' => 'sometimes|boolean']);
        try {
            $hasil = $mcp->panggil('list_subcategories', ['include_inactive' => $request->boolean('include_inactive')]);
        } catch (GalatMcp $e) {
            return $this->galat($e);
        }

        return $this->sukses($hasil['data'], $hasil['sumber_basi']);
    }

    private function sukses(array $data, ?array $basi): JsonResponse
    {
        $response = ApiResponse::success($data);
        if ($basi) {
            $response->setData([...$response->getData(true), 'meta' => ['sumber_basi' => $basi]]);
        }

        return $response;
    }

    private function galat(GalatMcp $e): JsonResponse
    {
        return ApiResponse::error($e->http === 502 ? 'ERR-MCP-02' : 'ERR-MCP-01', $e->getMessage(), $e->http);
    }
}
