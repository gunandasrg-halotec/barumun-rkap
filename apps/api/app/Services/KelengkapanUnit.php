<?php

namespace App\Services;

use App\Domain\Hitung\PosAnggaran;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Support\Facades\DB;

/**
 * S2-01, FR-RKP-01, API-60, SRS-33 — kemajuan pengisian satu unit, 0–100.
 *
 * Ini **bukan** validasi: `ValidasiRkap::periksa` yang menentukan unit *siap*, dan hanya ia yang
 * memanggil PDO untuk memeriksa sub-kategori yang masih aktif dan kesegaran referensi. Angka di
 * sini dihitung dari basis data saja supaya daftar unit tidak memanggil MCP sekali per unit.
 * Karena itu syarat SRS-33 (6) `ref_tidak_ditemukan` tidak dihitung, dan syarat (3) hanya
 * memeriksa bahwa `subkategori_ref` terisi — bukan bahwa ia masih aktif di PDO.
 *
 * Unit yang sudah berstatus *siap* selalu 100: status itu hasil validasi penuh.
 *
 * Syarat yang dihitung, per jenis unit:
 *
 * | Syarat SRS-33 | kebun | ho | ternak | proyek |
 * | :--- | :---: | :---: | :---: | :---: |
 * | (1) areal statemen tahun anggaran ada | ✓ | | | |
 * | (2) produksi 12 bulan, Σ sebaran 100% (bila luas TM > 0) | ✓ | | | |
 * | (3) tiap baris punya sub-kategori PDO | ✓ | ✓ | ✓ | ✓ |
 * | (4) Σ `baris_bulan` = round(total) tiap baris | ✓ | ✓ | ✓ | ✓ |
 * | (5) tidak ada pekerjaan impor yang masih terbuka | ✓ | ✓ | ✓ | ✓ |
 * | (7) tiap kelompok kegiatan punya pos anggaran | ✓ | ✓ | ✓ | ✓ |
 * | IS-10 unit PDO pengendali terisi | | | | ✓ |
 *
 * Syarat (3), (4), dan (7) dihitung **belum terpenuhi** selama unit belum punya kelompok atau
 * baris sama sekali: yang diukur kolom ini adalah kelengkapan isi, dan unit kosong belum terisi.
 */
final class KelengkapanUnit
{
    /**
     * @param  array<string, mixed>  $pohon  hasil `PenyusunanRkap::pohon`
     * @param  string  $tahunAnggaranId  id tahun anggaran versi ini (tidak ada di `rkap_unit`)
     */
    public static function persen(object $u, array $pohon, string $tahunAnggaranId): int
    {
        if ($u->status_siap === 'siap') {
            return 100;
        }
        $syarat = [];
        $kelompok = [];
        $baris = [];
        foreach ($pohon['pusat_biaya'] as $p) {
            foreach ($p['kelompok'] as $g) {
                $kelompok[] = $g;
                foreach ($g['baris'] ?? [] as $b) {
                    $baris[] = [$g, $b];
                }
            }
        }

        if ($u->jenis === 'kebun') {
            $areal = DB::table('areal_statemen')->where('tahun_anggaran_id', $tahunAnggaranId)
                ->where('unit_ref', $u->unit_ref);
            $syarat[] = (clone $areal)->exists();
            // SRS-33 (2) hanya berlaku bila unit punya luas TM; tanpa TM tidak ada yang diukur.
            if ((clone $areal)->where('fase', 'TM')->sum('luas_ha') > 0) {
                $produksi = DB::table('produksi_rencana')->where('rkap_unit_id', $u->id);
                $syarat[] = $produksi->count() === 12
                    && BigDecimal::of((string) $produksi->sum('sebaran_persen'))->compareTo(100) === 0;
            }
        }
        if ($u->jenis === 'proyek') {
            $syarat[] = (bool) DB::table('proyek_tanam_ulang')->where('rkap_unit_id', $u->id)
                ->value('unit_pdo_pengendali_ref');
        }

        // (3): baris pos golongan pendapatan memang tidak memakai sub-kategori PDO (CALC-02, K-35).
        $syarat[] = $baris !== [] && ! self::ada($baris, static fn (array $g, array $b): bool => ! PosAnggaran::pendapatan($g['pos_anggaran_kode'] ?? null)
            && ($b['subkategori_ref'] ?? null) === null);
        $syarat[] = $baris !== [] && ! self::ada($baris, static fn (array $g, array $b): bool => BigDecimal::of((string) $b['total'])
            ->toScale(0, RoundingMode::HalfUp)->compareTo(array_sum($b['bulan'] ?? [])) !== 0);
        $syarat[] = $kelompok !== [] && ! collect($kelompok)->contains(fn (array $g): bool => ($g['pos_anggaran_kode'] ?? null) === null);

        // (5): batch yang dibatalkan atau sudah disimpan bukan lagi pekerjaan impor terbuka.
        $syarat[] = ! DB::table('impor_batch')->where('rkap_unit_id', $u->id)
            ->whereIn('status', ['diunggah', 'divalidasi'])->exists();

        return (int) round(count(array_filter($syarat)) / count($syarat) * 100);
    }

    /**
     * @param  list<array{0: array<string, mixed>, 1: array<string, mixed>}>  $baris
     */
    private static function ada(array $baris, callable $cocok): bool
    {
        foreach ($baris as [$g, $b]) {
            if ($cocok($g, $b)) {
                return true;
            }
        }

        return false;
    }
}
