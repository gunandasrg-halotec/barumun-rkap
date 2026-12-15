<?php

namespace App\Services;

use App\Domain\Hitung\PosAnggaran;
use App\Http\ApiResponse;
use App\Integrasi\McpClient;
use App\Otorisasi\AksesRkap;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * FR-IMP-05, FR-PDO-06 — memetakan sub-kategori PDO pada versi **draf** per kebun, dikelompokkan per
 * pusat biaya (TM, TBM, dst). Pemetaan tidak dikerjakan saat impor; layar ini melengkapinya sebelum
 * pengajuan (ValidasiRkap menahan baris yang masih kosong). Hanya Manajer Keuangan dan Staff Keuangan.
 */
final class PemetaanDraf
{
    private const STATUS_DRAF = ['draf', 'dikembalikan'];

    private const MAKS_BARIS = 1000;

    public function __construct(private McpClient $mcp) {}

    /** @return array<string,mixed> */
    public function layar(Request $request, int $tahun, ?string $kebun): array
    {
        $this->periksaPeran($request);
        $versi = DB::table('rkap_versi as v')->join('tahun_anggaran as t', 't.id', '=', 'v.tahun_anggaran_id')
            ->where('t.tahun', $tahun)->whereIn('v.status', self::STATUS_DRAF)
            ->orderByDesc('v.created_at')->select('v.id', 'v.kode', 'v.status')->first();
        if (! $versi) {
            $this->galat('ERR-PMT-04', "Belum ada RKAP $tahun versi draf untuk dipetakan.", 409);
        }

        $unit = DB::table('rkap_unit')->where('rkap_versi_id', $versi->id)->where('jenis', '!=', 'proyek')
            ->orderBy('kebun_kode')->orderBy('unit_kode')->get()
            ->filter(fn (object $u): bool => AksesRkap::boleh($request->user(), 'baca', $u->unit_ref));
        $daftar = $unit->pluck('kebun_kode')->unique()->values()->all();
        $kebun = $kebun !== null && $kebun !== '' ? strtoupper($kebun) : ($daftar[0] ?? null);
        $unit = $unit->where('kebun_kode', $kebun);

        $baris = $unit->isEmpty() ? collect() : DB::table('baris_rincian as b')
            ->join('kelompok_kegiatan as g', 'g.id', '=', 'b.kelompok_id')
            ->join('pusat_biaya as p', 'p.id', '=', 'g.pusat_biaya_id')
            ->join('rkap_unit as u', 'u.id', '=', 'p.rkap_unit_id')
            ->whereIn('u.id', $unit->pluck('id'))
            ->orderBy('p.kode')->orderBy('u.unit_kode')->orderBy('g.nama')->orderBy('b.uraian')
            ->select('b.id', 'b.uraian', 'b.subkategori_ref', 'b.subkategori_nama', 'u.unit_kode',
                'p.kode as pusat_kode', 'p.nama as pusat_nama', 'g.nama as kelompok', 'g.pos_anggaran_kode')->get()
            ->reject(fn (object $r): bool => PosAnggaran::pendapatan($r->pos_anggaran_kode));

        // Nama sub-kategori bisa sama di kategori PDO berbeda; kategori ikut dikirim supaya layar membedakannya.
        $subkategori = $this->subkategoriAktif();
        $kategoriDari = collect($subkategori)->pluck('kategori_nama', 'id');

        $kelompok = $baris->groupBy('pusat_kode')->map(fn ($rows, $kode): array => [
            'pusat_biaya_kode' => $kode,
            'pusat_biaya' => $rows->first()->pusat_nama,
            'jumlah' => $rows->count(),
            'belum' => $rows->whereNull('subkategori_ref')->count(),
            'baris' => $rows->map(fn (object $r): array => [
                'id' => $r->id, 'unit_kode' => $r->unit_kode, 'kelompok' => $r->kelompok, 'uraian' => $r->uraian,
                'subkategori_ref' => $r->subkategori_ref, 'subkategori_nama' => $r->subkategori_nama,
                'kategori_nama' => $r->subkategori_ref ? ($kategoriDari[$r->subkategori_ref] ?? null) : null,
            ])->values()->all(),
        ])->values()->all();

        return [
            'versi' => (array) $versi,
            'kebun' => $kebun,
            'kebun_daftar' => $daftar,
            'subkategori' => $subkategori,
            'pusat_biaya' => $kelompok,
        ];
    }

    /**
     * @param  array<int,string>  $barisIds
     * @return array<string,mixed>
     */
    public function simpan(Request $request, array $barisIds, string $tujuan): array
    {
        $this->periksaPeran($request);
        $barisIds = array_values(array_unique($barisIds));
        if (count($barisIds) > self::MAKS_BARIS) {
            $this->galat('ERR-PMT-03', 'Terlalu banyak baris dalam satu permintaan (maksimum '.self::MAKS_BARIS.').', 422);
        }
        $nama = collect($this->subkategoriAktif())->firstWhere('id', $tujuan)['name'] ?? null;
        if (! $nama) {
            $this->galat('ERR-PMT-03', 'Sub-kategori PDO tidak aktif atau tidak ditemukan.', 422);
        }
        $oleh = $request->user()->pdo_user_id;

        return DB::transaction(function () use ($request, $barisIds, $tujuan, $nama, $oleh): array {
            $rows = DB::table('baris_rincian as b')
                ->join('kelompok_kegiatan as g', 'g.id', '=', 'b.kelompok_id')
                ->join('pusat_biaya as p', 'p.id', '=', 'g.pusat_biaya_id')
                ->join('rkap_unit as u', 'u.id', '=', 'p.rkap_unit_id')
                ->join('rkap_versi as v', 'v.id', '=', 'u.rkap_versi_id')
                ->whereIn('b.id', $barisIds)->lockForUpdate()
                ->select('b.id', 'b.subkategori_ref', 'b.subkategori_nama', 'u.id as unit_id', 'u.unit_ref', 'v.status')->get();
            abort_unless($rows->count() === count($barisIds), 404);
            foreach ($rows as $r) {
                KonteksRkap::periksaUnit($request, $r->unit_ref);
                if (! in_array($r->status, self::STATUS_DRAF, true)) {
                    $this->galat('ERR-PMT-01', 'Pemetaan massal hanya untuk versi draf; versi Berlaku memakai pemindahan per baris.', 409);
                }
            }
            foreach ($rows as $r) {
                if ($r->subkategori_ref === $tujuan) {
                    continue;
                }
                DB::table('baris_rincian')->where('id', $r->id)->update([
                    'subkategori_ref' => $tujuan, 'subkategori_nama' => $nama, 'updated_at' => now(), 'updated_by' => $oleh]);
                AuditLog::append('baris_rincian', $r->id, 'pemetaan_subkategori',
                    ['subkategori_ref' => $r->subkategori_ref, 'subkategori_nama' => $r->subkategori_nama],
                    ['subkategori_ref' => $tujuan, 'subkategori_nama' => $nama], $oleh, $request->ip());
            }
            foreach ($rows->pluck('unit_id')->unique() as $unitId) {
                KonteksRkap::tandaiDrafUnit($unitId);
            }

            return ['diubah' => $rows->where('subkategori_ref', '!=', $tujuan)->count(), 'subkategori_nama' => $nama];
        });
    }

    /** @return array<int,array{id:string,name:string,kategori_id:string,kategori_nama:string}> */
    private function subkategoriAktif(): array
    {
        return array_values(array_map(fn (array $s): array => [
            'id' => $s['id'], 'name' => $s['name'],
            'kategori_id' => $s['category']['id'], 'kategori_nama' => $s['category']['name'],
        ],
            $this->mcp->panggil('list_subcategories', ['include_inactive' => false])['data']));
    }

    private function periksaPeran(Request $request): void
    {
        if (! AksesRkap::boleh($request->user(), 'pemetaan-draf')) {
            $this->galat('ERR-AUTH-02', 'Hanya Manajer Keuangan dan Staff Keuangan yang dapat memetakan sub-kategori PDO.', 403);
        }
    }

    private function galat(string $kode, string $pesan, int $status): never
    {
        throw new HttpResponseException(ApiResponse::error($kode, $pesan, $status));
    }
}
