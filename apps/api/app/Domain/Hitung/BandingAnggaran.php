<?php

namespace App\Domain\Hitung;

use Brick\Math\BigDecimal;

// CALC-09: agregasi uang desimal serta selisih dan perubahan terhadap nilai awal.
final class BandingAnggaran
{
    public static function banding(array $lama, array $baru): array
    {
        $hasil = [];
        foreach ($baru + $lama as $kunci => $baris) {
            $awal = $lama[$kunci]['nilai'] ?? BigDecimal::zero();
            $akhir = $baru[$kunci]['nilai'] ?? BigDecimal::zero();
            $selisih = $akhir->minus($awal);
            $hasil[] = [
                'kunci' => $kunci,
                'unit_kode' => $baris['unit_kode'],
                'nama' => $baris['nama'],
                'jenis' => ! isset($lama[$kunci]) ? 'tambah' : (! isset($baru[$kunci]) ? 'hapus' : 'pasangan'),
                'nilai_lama' => (string) $awal,
                'nilai_baru' => (string) $akhir,
                'selisih' => (string) $selisih,
                'persen' => MesinAnggaran::rasio((string) $selisih->multipliedBy(100), (string) $awal),
            ];
        }
        usort($hasil, fn ($a, $b) => [$a['unit_kode'], $a['nama'], $a['kunci']] <=> [$b['unit_kode'], $b['nama'], $b['kunci']]);

        return $hasil;
    }

    public static function agregat(iterable $data, string $tingkat, ?array $asalBersama = null): array
    {
        $hasil = [];
        foreach ($data as $r) {
            [$key, $nama] = match ($tingkat) {
                'baris' => [$asalBersama !== null && ! isset($asalBersama[$r->baris])
                    ? [$r->pusat, $r->kegiatan_id, $r->bahan_id, $r->uraian] : $r->baris, $r->uraian],
                'kelompok' => [[$r->pusat, $r->kelompok], $r->kelompok_nama],
                'subkategori' => [$r->subkategori_ref, $r->subkategori_nama ?? $r->subkategori_ref ?? 'Belum dipetakan'],
                'pusat' => [$r->pusat, $r->pusat_nama],
            };
            $kunci = json_encode([$r->unit_kode, $key], JSON_THROW_ON_ERROR);
            $hasil[$kunci] ??= ['nama' => $nama, 'unit_kode' => $r->unit_kode, 'nilai' => BigDecimal::zero()];
            $hasil[$kunci]['nilai'] = $hasil[$kunci]['nilai']->plus($r->total);
        }

        return $hasil;
    }
}
