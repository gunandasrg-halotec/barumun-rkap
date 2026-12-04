<?php

namespace App\Domain\Hitung;

use Brick\Math\BigDecimal;

// CALC-10, BR-STR-01, BR-HIT-06/07, FR-LAP-08, K-35: agregasi anggaran per pos anggaran.
final class AgregatPos
{
    public const KUNCI_BELUM = 'belum_terpetakan';

    /**
     * CALC-10: nilai per pos beserta ukuran turunan.
     *
     * @param  array<string, mixed>  $nilai  nilai setahun per kode pos (termasuk `belum_terpetakan`)
     * @param  array{luas_tm?: mixed, luas_tbm?: mixed, kg?: mixed, bibit?: mixed, ekor?: mixed}  $basis
     * @param  list<string>|null  $kode  pos yang dikirim (SRS-37 aturan pos per filter); null = semua
     */
    public static function pos(array $nilai, array $basis = [], ?array $kode = null): array
    {
        $pendapatan = self::pendapatan($nilai);
        $hasil = [];
        foreach ($kode ?? PosAnggaran::kode() as $pos) {
            $n = BigDecimal::of($nilai[$pos] ?? 0);
            $hasil[] = [
                'kode' => $pos,
                ...PosAnggaran::DAFTAR[$pos],
                'nilai' => (string) $n,
                'terisi' => array_key_exists($pos, $nilai) && ! $n->isZero(),
                'rp_ha' => MesinAnggaran::rasio((string) $n, $basis[$pos === 'C1' ? 'luas_tbm' : 'luas_tm'] ?? null, 0),
                'rp_kg' => MesinAnggaran::rasio((string) $n, $basis['kg'] ?? null),
                'rp_pokok' => $pos === 'C2' ? MesinAnggaran::rasio((string) $n, $basis['bibit'] ?? null, 0) : null,
                'rp_ekor' => $pos === 'T' ? MesinAnggaran::rasio((string) $n, $basis['ekor'] ?? null, 0) : null,
                'persen_pendapatan' => MesinAnggaran::rasio((string) $n->multipliedBy(100), $pendapatan),
            ];
        }

        return $hasil;
    }

    /** CALC-10: baris hasil (BR-HIT-07). `ebitda` hanya untuk konsolidasi (SRS-37). */
    public static function hasil(array $nilai, bool $konsolidasi = true): array
    {
        $jml = fn (string ...$pos): BigDecimal => BigDecimal::sum(0, ...array_map(
            fn (string $k): string => (string) BigDecimal::of($nilai[$k] ?? 0), $pos));
        $pendapatan = self::pendapatan($nilai);
        $opexKebun = $jml('A1', 'A2', 'A3', 'A4', 'A5', 'A6');
        $ternak = $jml('T');
        $ho = $jml('B1', 'B2', 'B3');
        $ebitda = BigDecimal::of($pendapatan)->minus($opexKebun)->minus($ternak)->minus($jml('B1', 'B2'));

        return [
            'pendapatan' => $pendapatan,
            'opex' => (string) $opexKebun->plus($ternak)->plus($ho),
            'biaya_produksi_kebun' => (string) $opexKebun,
            'laba_kotor_kebun' => (string) $jml('P1', 'P2')->minus($opexKebun),
            'laba_ternak' => (string) $jml('P3')->minus($ternak),
            'ebitda' => $konsolidasi ? (string) $ebitda : null,
            'laba_sebelum_penyusutan_pajak' => $konsolidasi ? (string) $ebitda->minus($jml('B3')) : null,
            'capex' => (string) $jml('C1', 'C2', 'C3', 'C4'),
            self::KUNCI_BELUM => (string) BigDecimal::of($nilai[self::KUNCI_BELUM] ?? 0),
        ];
    }

    private static function pendapatan(array $nilai): string
    {
        return (string) BigDecimal::sum(0, ...array_map(
            fn (string $k): string => (string) BigDecimal::of($nilai[$k] ?? 0), ['P1', 'P2', 'P3']));
    }
}
