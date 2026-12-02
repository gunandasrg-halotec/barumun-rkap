<?php

namespace App\Domain\Hitung;

use Brick\Math\BigDecimal;

// CALC-03/04/07; NFR-05.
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

    public static function unit(array $pos, array $produksi, mixed $luas, mixed $harga, string $jenis): array
    {
        $biaya = BigDecimal::sum(0, ...array_values($pos));
        $hpp = BigDecimal::sum($pos['TM'] ?? 0, $pos['PNN'] ?? 0, $pos['ANG'] ?? 0);
        $kg = $jenis === 'kebun' ? array_sum($produksi) : null;
        $bulanan = MesinAnggaran::pendapatan($produksi, $harga);
        $pendapatan = $bulanan === null ? null : BigDecimal::sum(0, ...$bulanan);

        return [
            'kg' => $kg, 'ton_ha' => $kg !== null ? MesinAnggaran::rasio($kg, (string) BigDecimal::of($luas)->multipliedBy(1000)) : null,
            'luas_tm' => $luas,
            'biaya_tm_per_ha' => $jenis === 'kebun' ? MesinAnggaran::rasio($pos['TM'] ?? 0, $luas, 0) : null,
            'pendapatan' => $pendapatan === null ? null : (string) $pendapatan,
            'rp_kg' => $harga, 'biaya' => (string) $biaya, 'hpp' => $kg !== null ? MesinAnggaran::rasio((string) $hpp, $kg) : null,
            'biaya_hpp' => (string) $hpp,
            'profit_loss' => match (true) {
                $jenis === 'proyek' => (string) $biaya->negated(),
                $pendapatan !== null => (string) $pendapatan->minus($biaya),
                default => null,
            },
        ];
    }
}
