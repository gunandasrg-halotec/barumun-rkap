<?php

namespace App\Domain\Hitung;

use Brick\Math\BigDecimal;

// CALC-03/04/07/10; BR-HIT-05/06/07; NFR-05.
final class RingkasanAnggaran
{
    public static function agregat(array $baris): array
    {
        $bulan = array_fill(0, 12, 0);
        $total = BigDecimal::zero();
        foreach ($baris as $row) {
            $total = $total->plus($row['total']);
            $bulan = array_map(fn ($a, $b) => $a + $b, $bulan, $row['bulan']);
        }

        return ['total' => (string) $total, 'bulan' => $bulan];
    }

    /**
     * CALC-04 (K-35): ringkasan satu unit.
     *
     * @param  array<string, mixed>  $pusat  total per pusat biaya (SRS-09)
     * @param  array<string, mixed>  $pos  total per pos anggaran (ENT-35)
     */
    public static function unit(array $pusat, array $pos, array $produksi, mixed $luas, mixed $harga, string $jenis): array
    {
        $biaya = BigDecimal::sum(0, ...array_values($pusat));
        $hppBiaya = BigDecimal::sum($pusat['TM'] ?? 0, $pusat['PNN'] ?? 0, $pusat['ANG'] ?? 0);
        $tanaman = $jenis === 'kebun';
        $kg = $tanaman ? array_sum($produksi) : null;
        $bulanan = $tanaman ? MesinAnggaran::pendapatan($produksi, $harga) : null;
        $p1 = $bulanan === null ? null : (string) BigDecimal::sum(0, ...$bulanan);
        $nilai = [...$pos, ...($p1 === null ? [] : ['P1' => $p1])];
        $hasil = AgregatPos::hasil($nilai, false);
        // BR-HIT-07: laba HO dan proyek tidak dihitung; CAPEX tidak pernah mengurangi laba.
        $laba = match ($jenis) {
            'kebun' => $p1 === null ? null : $hasil['laba_kotor_kebun'],
            'ternak' => $hasil['laba_ternak'],
            default => null,
        };
        $pendapatan = match ($jenis) {
            'kebun' => $p1 === null ? null : (string) BigDecimal::of($p1)->plus($nilai['P2'] ?? 0),
            'ternak' => (string) BigDecimal::of($nilai['P3'] ?? 0),
            default => null,
        };

        return [
            // CALC-10: nilai per pos unit (termasuk P1 hasil CALC-07) untuk agregasi konsolidasi.
            'pos_unit' => $nilai,
            'kg' => $kg,
            'ton_ha' => $kg !== null ? MesinAnggaran::rasio($kg, (string) BigDecimal::of($luas)->multipliedBy(1000)) : null,
            'luas_tm' => $luas,
            'biaya_tm_per_ha' => $tanaman ? MesinAnggaran::rasio($pusat['TM'] ?? 0, $luas, 0) : null,
            'pendapatan' => $pendapatan,
            'rp_kg' => $tanaman ? $harga : null,
            'biaya' => (string) $biaya,
            'opex' => $hasil['opex'],
            'capex' => $hasil['capex'],
            // BR-HIT-06: COP kebun = A1..A6 ÷ kg; HPP lapangan = (TM + Panen + Angkutan) ÷ kg.
            // S2-02: COP kebun "—" bila kg TBS atau biaya A1–A6 belum ada, bukan Rp 0/kg.
            'cop_kebun' => $tanaman && ! BigDecimal::of($hasil['biaya_produksi_kebun'])->isZero()
                ? MesinAnggaran::rasio($hasil['biaya_produksi_kebun'], $kg) : null,
            'hpp_lapangan' => $tanaman ? MesinAnggaran::rasio((string) $hppBiaya, $kg) : null,
            'hpp' => $tanaman ? MesinAnggaran::rasio((string) $hppBiaya, $kg) : null,
            'biaya_hpp' => (string) $hppBiaya,
            'biaya_opex_kebun' => $hasil['biaya_produksi_kebun'],
            'laba' => $laba,
            'profit_loss' => $laba,
        ];
    }
}
