<?php

namespace App\Http\Controllers;

use App\Domain\Hitung\KalenderKerja;
use App\Http\ApiResponse;
use App\Http\Requests\SimpanArealRequest;
use App\Integrasi\McpClient;
use App\Models\TahunAnggaran;
use App\Otorisasi\AksesRkap;
use App\Services\ArealStatemen;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

// API-10/11/15, FR-DAT-02/03/08, MCP-05/06
final class ArealKalenderController
{
    public function __construct(private McpClient $mcp, private ArealStatemen $areal) {}

    public function areal(Request $request, int $tahun): JsonResponse
    {
        $unit = strtolower($request->validate(['unit' => 'required|uuid'])['unit']);
        $hasil = $this->blok($request, $tahun, $unit);

        return $this->tampilan(TahunAnggaran::idUntuk($tahun), $unit, $hasil);
    }

    public function simpan(SimpanArealRequest $request, int $tahun, string $unit): JsonResponse
    {
        $unit = strtolower($unit);
        $hasil = $this->blok($request, $tahun, $unit, true);
        $id = TahunAnggaran::idUntuk($tahun);
        $data = $request->validated();
        $this->areal->simpan($id, $unit, $data['blok'], $data['luas_non_tanaman'], $hasil['data'], $request->user()->pdo_user_id, $request->ip());

        return $this->tampilan($id, $unit, $hasil);
    }

    public function salin(Request $request, int $tahun, string $unit, int $tahunLalu): JsonResponse
    {
        $unit = strtolower($unit);
        $hasil = $this->blok($request, $tahun, $unit, true);
        if ($tahunLalu !== $tahun - 1) {
            throw ValidationException::withMessages(['tahunLalu' => 'Sumber harus tahun anggaran sebelumnya.']);
        }
        $id = TahunAnggaran::idUntuk($tahun);
        $asal = TahunAnggaran::idUntuk($tahunLalu);
        $fase = [];
        foreach ($this->areal->baris('areal_statemen', $asal, $unit) as $row) {
            $fase[$row['blok_ref']] ??= ['blok_ref' => $row['blok_ref'], 'komposisi' => []];
            $fase[$row['blok_ref']]['komposisi'][] = [
                'tahun_tanam' => (int) $row['tahun_tanam'], 'fase' => $row['fase'],
                'luas_ha' => $row['luas_ha'], 'pokok' => (int) $row['pokok'],
            ];
        }
        $fase = array_values($fase);
        if ($fase === []) {
            throw ValidationException::withMessages(['blok' => 'Tidak ada fase blok di tahun sebelumnya.']);
        }
        $this->areal->simpan($id, $unit, $fase, null, $hasil['data'], $request->user()->pdo_user_id, $request->ip());

        return $this->tampilan($id, $unit, $hasil);
    }

    public function kalender(Request $request, int $tahun): JsonResponse
    {
        $nilai = $request->validate(['unit' => 'sometimes|required|uuid', 'segarkan' => 'sometimes|boolean']);
        $unit = isset($nilai['unit']) ? strtolower($nilai['unit']) : null;
        if ($unit !== null) {
            $this->unit($request, $unit);
        }
        TahunAnggaran::idUntuk($tahun);
        $hasil = $this->mcp->panggilPanen('list_hari_libur', ['tahun' => $tahun], $request->boolean('segarkan'));

        return $this->respons([
            'hari_libur' => $hasil['data'],
            'bulan' => KalenderKerja::perBulan($tahun, $hasil['data']),
        ], $hasil['sumber_basi']);
    }

    private function blok(Request $request, int $tahun, string $unit, bool $ubah = false): array
    {
        $referensi = $this->unit($request, $unit, $ubah);
        $hasil = $this->mcp->panggilPanen('list_blok', ['unit' => $referensi['unit']['code']]);
        $hasil['sumber_basi'] ??= $referensi['sumber_basi'];
        if ($ubah && $hasil['sumber_basi']) {
            throw new HttpResponseException(ApiResponse::error('ERR-MCP-01', 'Referensi masih basi. Coba kembali setelah sumber tersedia.', 503));
        }

        return $hasil;
    }

    private function unit(Request $request, string $unit, bool $ubah = false): array
    {
        if (! AksesRkap::boleh($request->user(), 'baca', $unit)) {
            throw new HttpResponseException(ApiResponse::error('ERR-AUTH-03', 'Unit di luar cakupan pengguna.', 403));
        }
        abort_if($ubah && ! AksesRkap::boleh($request->user(), 'areal', $unit), 403);
        $hasil = $this->mcp->panggil('list_units');
        $ref = collect($hasil['data'])->first(fn (array $row): bool => $row['id'] === $unit && $row['is_active']);
        abort_if(! $ref, 404);

        return ['unit' => $ref, 'sumber_basi' => $hasil['sumber_basi']];
    }

    private function tampilan(string $tahunId, string $unit, array $hasil): JsonResponse
    {
        // ENT-15: satu blok dapat memuat beberapa tahun tanam, masing-masing dengan fasenya.
        $komposisi = [];
        foreach ($this->areal->baris('areal_statemen', $tahunId, $unit) as $row) {
            $komposisi[$row['blok_ref']][] = [
                'tahun_tanam' => (int) $row['tahun_tanam'], 'fase' => $row['fase'],
                'luas_ha' => $row['luas_ha'], 'pokok' => (int) $row['pokok'],
            ];
        }
        foreach ($komposisi as &$bagian) {
            usort($bagian, static fn (array $a, array $b): int => $a['tahun_tanam'] <=> $b['tahun_tanam']);
        }
        unset($bagian);
        $luas = array_map(fn (array $row): array => [
            'jenis' => $row['jenis'], 'luas_ha' => $row['luas_ha'],
        ], $this->areal->baris('luas_non_tanaman', $tahunId, $unit));
        $blok = array_map(fn (array $row): array => [...$row, 'komposisi' => $komposisi[$row['id']] ?? []], $hasil['data']);

        return $this->respons(['blok' => $blok, 'luas_non_tanaman' => $luas], $hasil['sumber_basi']);
    }

    private function respons(array $data, ?array $basi): JsonResponse
    {
        $respons = ApiResponse::success($data);
        if ($basi !== null) {
            $respons->setData([...$respons->getData(true), 'meta' => ['sumber_basi' => $basi]]);
        }

        return $respons;
    }
}
