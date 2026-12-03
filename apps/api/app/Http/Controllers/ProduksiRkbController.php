<?php

namespace App\Http\Controllers;

use App\Domain\Hitung\KalenderKerja;
use App\Domain\Hitung\MesinAnggaran;
use App\Http\ApiResponse;
use App\Integrasi\GalatMcp;
use App\Integrasi\McpClient;
use App\Otorisasi\AksesRkap;
use App\Services\AuditLog;
use App\Services\KonteksRkap;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

// API-26/27, ENT-17..19, CALC-06/07
final class ProduksiRkbController
{
    public function __construct(private KonteksRkap $konteks, private McpClient $mcp) {}

    public function produksi(Request $request, string $versi, string $unit): JsonResponse
    {
        $u = $this->konteks->unit($request, $versi, $unit);
        abort_unless($u->jenis === 'kebun', 404);

        return ApiResponse::success($this->dataProduksi($u));
    }

    public function simpanProduksi(Request $request, string $versi, string $unit): JsonResponse
    {
        $input = $request->validate([
            'target_kg_ha' => 'required|numeric|decimal:0,6|min:0|max:99999999999999',
            'bjr' => 'required|numeric|decimal:0,6|gt:0|max:99999999999999',
            'sebaran' => 'sometimes|array|list|size:12',
            'sebaran.*' => 'required|numeric|decimal:0,2|min:0|max:100',
        ]);
        $awal = $this->konteks->unit($request, $versi, $unit);
        abort_unless($awal->jenis === 'kebun' && AksesRkap::boleh($request->user(), 'susun', $awal->unit_ref), 403);
        $libur = $this->mcp->panggilPanen('list_hari_libur', ['tahun' => (int) $awal->tahun]);
        $hasil = DB::transaction(function () use ($request, $versi, $unit, $input, $libur): array {
            $u = $this->konteks->unit($request, $versi, $unit, true);
            $luas = $this->luasTm($u);
            $sebaran = $input['sebaran'] ?? $this->sebaranHistori($u) ?? [];
            $kalender = KalenderKerja::perBulan((int) $u->tahun, $libur['data']);
            $rencana = MesinAnggaran::produksi($input['target_kg_ha'], $luas, $input['bjr'], $sebaran, $kalender);
            $oleh = $request->user()->pdo_user_id;
            $query = DB::table('produksi_rencana')->where('rkap_unit_id', $u->id);
            $lama = $query->get()->map(fn ($row) => (array) $row)->all();
            $query->delete();
            $rows = array_map(fn (array $b): array => [
                ...KonteksRkap::kolom($oleh), ...$b,
                'sebaran_persen' => $sebaran[$b['bulan'] - 1],
                'rkap_unit_id' => $u->id, 'target_kg_ha' => $input['target_kg_ha'],
                'bjr' => $input['bjr'], 'luas_tm' => $luas,
            ], $rencana['bulan']);
            DB::table('produksi_rencana')->insert($rows);
            KonteksRkap::tandaiDrafUnit($u->id);
            AuditLog::append('produksi_rencana', $u->id, 'simpan', $lama, $rows, $oleh, $request->ip());

            return $this->dataProduksi($u);
        });

        return $this->respons($hasil, $libur['sumber_basi']);
    }

    private function dataProduksi(object $u): array
    {
        $bulan = DB::table('produksi_rencana')->where('rkap_unit_id', $u->id)->orderBy('bulan')->get();
        $harga = DB::table('asumsi_tahunan')->where('tahun_anggaran_id', $u->tahun_anggaran_id)
            ->where('kebun_kode', $u->kebun_kode)->where('kunci', 'harga_tbs')->value('nilai');
        $pendapatan = MesinAnggaran::pendapatan($bulan->pluck('kg')->all(), $harga);
        $awal = $bulan->first();

        return [
            'target_kg_ha' => $awal?->target_kg_ha,
            'bjr' => $awal?->bjr,
            'luas_tm' => $awal?->luas_tm ?? $this->luasTm($u),
            'harga_tbs' => $harga,
            'bulan' => $bulan->map(fn (object $b, int $i): array => [
                'bulan' => $b->bulan, 'kg' => $b->kg, 'tandan' => $b->tandan,
                'hari_panen' => $b->hari_panen, 'sebaran_persen' => $b->sebaran_persen, 'pendapatan' => $pendapatan[$i] ?? null,
            ])->all(),
            'kg_setahun' => $bulan->sum('kg'),
            'histori' => $this->histori($u)->get(['tahun', 'bulan', 'kg', 'sumber']),
            'sebaran_default' => $this->sebaranHistori($u),
            'peringatan' => $harga === null ? 'ERR-PND-01' : null,
        ];
    }

    private function histori(object $u): Builder
    {
        return DB::table('produksi_histori')->where('unit_ref', $u->unit_ref)->where('tahun', '<', $u->tahun)->orderBy('tahun')->orderBy('bulan');
    }

    private function sebaranHistori(object $u): ?array
    {
        $histori = $this->histori($u)->where('tahun', $u->tahun - 1)->pluck('kg', 'bulan')->all();
        if (array_sum($histori) <= 0) {
            return null;
        }
        $bobot = array_map(fn (int $b) => $histori[$b] ?? 0, range(1, 12));

        return array_map(fn ($basis) => $basis / 100, array_values(MesinAnggaran::fasing(10000, 'produksi', $bobot)));
    }

    private function luasTm(object $u): mixed
    {
        return DB::table('areal_statemen')->where('tahun_anggaran_id', $u->tahun_anggaran_id)
            ->where('unit_ref', $u->unit_ref)->where('fase', 'TM')->sum('luas_ha');
    }

    public function rkb(Request $request, string $versi, string $unit): JsonResponse
    {
        $u = $this->konteks->unit($request, $versi, $unit);
        abort_unless($u->jenis === 'kebun', 404);

        // PNN-K-05: LPH mencakup seluruh periode rencana, bukan alokasi bulanan.
        $baris = $this->barisRkb($u);
        try {
            $hasil = $this->mcp->panggilPanen('get_pemeliharaan_vs_rencana', [
                'kebun' => $u->unit_kode, 'start_date' => $u->tahun.'-01-01', 'end_date' => $u->tahun.'-12-31',
            ]);

            return $this->respons(['baris' => $baris, 'realisasi' => $hasil['data'], 'realisasi_basi' => $hasil['sumber_basi'] !== null], $hasil['sumber_basi']);
        } catch (GalatMcp) {
            return ApiResponse::success(['baris' => $baris, 'realisasi' => null]);
        }
    }

    public function simpanRkb(Request $request, string $versi, string $unit): JsonResponse
    {
        $data = $request->validate([
            'baris' => 'present|array|list|max:2500',
            'baris.*' => 'required|array:kegiatan_id,blok_ref,bulan,volume',
            'baris.*.kegiatan_id' => 'required|uuid|exists:kegiatan,id',
            'baris.*.blok_ref' => 'required|string|max:255',
            'baris.*.bulan' => 'required|integer|between:1,12',
            'baris.*.volume' => 'required|numeric|decimal:0,6|min:0|max:99999999999999',
        ]);

        return DB::transaction(function () use ($request, $versi, $unit, $data): JsonResponse {
            $u = $this->konteks->unit($request, $versi, $unit, true);
            abort_unless($u->jenis === 'kebun' && AksesRkap::boleh($request->user(), 'rkb', $u->unit_ref), 403);
            $blok = DB::table('areal_statemen')->where('tahun_anggaran_id', $u->tahun_anggaran_id)
                ->where('unit_ref', $u->unit_ref)->pluck('blok_ref')->map(fn ($ref) => (string) $ref)->all();
            $kunci = [];
            $oleh = $request->user()->pdo_user_id;
            $baru = [];
            foreach ($data['baris'] as $row) {
                $key = json_encode([$row['kegiatan_id'], $row['blok_ref'], (int) $row['bulan']]);
                if (isset($kunci[$key]) || ! in_array($row['blok_ref'], $blok, true)) {
                    throw ValidationException::withMessages(['baris' => 'Baris ganda atau blok bukan anggota areal statemen unit.']);
                }
                $kunci[$key] = true;
                $baru[] = [...KonteksRkap::kolom($oleh), ...$row, 'rkap_unit_id' => $u->id];
            }
            $lama = $this->barisRkb($u)->map(fn ($row) => (array) $row)->all();
            DB::table('rkb')->where('rkap_unit_id', $u->id)->delete();
            foreach (array_chunk($baru, 250) as $chunk) {
                DB::table('rkb')->insert($chunk);
            }
            KonteksRkap::tandaiDrafUnit($u->id);
            AuditLog::append('rkb', $u->id, 'simpan', $lama, $baru, $oleh, $request->ip());

            return ApiResponse::success(['baris' => $this->barisRkb($u)]);
        });
    }

    private function barisRkb(object $u): Collection
    {
        return DB::table('rkb')->where('rkap_unit_id', $u->id)->orderBy('bulan')->get(['kegiatan_id', 'blok_ref', 'bulan', 'volume']);
    }

    private function respons(array $hasil, ?array $basi): JsonResponse
    {
        $respons = ApiResponse::success($hasil);
        if ($basi !== null) {
            $respons->setData([...$respons->getData(true), 'meta' => ['sumber_basi' => $basi]]);
        }

        return $respons;
    }
}
