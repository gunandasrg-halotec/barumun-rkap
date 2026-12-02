<?php

namespace App\Domain\Hitung;

use Carbon\CarbonImmutable;

// FR-DAT-08, BR-PRD-02, CALC-06 (hari efektif)
final class KalenderKerja
{
    public static function perBulan(int $tahun, array $hariLibur): array
    {
        $libur = array_fill_keys(array_column($hariLibur, 'tanggal'), true);

        return array_map(static function (int $bulan) use ($tahun, $libur): array {
            $tanggal = CarbonImmutable::create($tahun, $bulan, 1);
            $hari = $tanggal->daysInMonth;
            $minggu = $liburKerja = 0;
            for ($i = 0; $i < $hari; $i++, $tanggal = $tanggal->addDay()) {
                if ($tanggal->isSunday()) {
                    $minggu++;
                } elseif (isset($libur[$tanggal->toDateString()])) {
                    $liburKerja++;
                }
            }

            return [
                'bulan' => $bulan, 'hari_kalender' => $hari, 'minggu' => $minggu,
                'hari_libur' => $liburKerja, 'hari_efektif' => $hari - $minggu - $liburKerja,
            ];
        }, range(1, 12));
    }
}
