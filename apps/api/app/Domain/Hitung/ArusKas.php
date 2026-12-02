<?php

namespace App\Domain\Hitung;

use Brick\Math\BigDecimal;

// SRS-30: null adalah data belum tersedia, bukan nol.
final class ArusKas
{
    public static function jumlah(array $nilai): ?string
    {
        $nilai = array_values(array_filter($nilai, fn ($n) => $n !== null));

        return $nilai === [] ? null : (string) BigDecimal::sum(...$nilai);
    }

    public static function beda(mixed $a, mixed $b): ?string
    {
        return $a === null || $b === null ? null : (string) BigDecimal::of($a)->minus($b);
    }

    public static function kumulatif(array $nilai): array
    {
        $jumlah = BigDecimal::zero();

        return array_map(function ($n) use (&$jumlah): ?string {
            if ($n === null) {
                return null;
            }
            $jumlah = $jumlah->plus($n);

            return (string) $jumlah;
        }, $nilai);
    }

    public static function baris(string $kode, string $nama, array $a, array $r, int $sd, string $satuan = 'Rp', bool $kumulatif = false): array
    {
        $format = fn ($x, $y) => ['anggaran' => $x, 'realisasi' => $y, 'selisih' => self::beda($y, $x)];
        $totalA = $kumulatif ? $a[$sd - 1] : self::jumlah(array_slice($a, 0, $sd));
        $totalR = $kumulatif ? $r[$sd - 1] : self::jumlah(array_slice($r, 0, $sd));

        return ['kode' => $kode, 'nama' => $nama, 'satuan' => $satuan, 'bulan' => array_map($format, $a, $r),
            'total' => $format($totalA, $totalR), 'setahun' => $kumulatif ? $a[11] : self::jumlah($a)];
    }

    public static function kartu(string $kode, string $nama, array $baris, bool $biaya = false): array
    {
        ['anggaran' => $a, 'realisasi' => $r, 'selisih' => $beda] = $baris['total'];
        $persen = $a !== null && $r !== null && BigDecimal::of($a)->isPositive()
            ? MesinAnggaran::rasio((string) BigDecimal::of($r)->multipliedBy(100), $a) : null;

        return ['kode' => $kode, 'nama' => $nama, ...$baris['total'], 'capaian' => $persen,
            'status' => $beda === null ? null : ($biaya
                ? (BigDecimal::of($beda)->isPositive() ? 'melebihi' : 'dalam')
                : (BigDecimal::of($beda)->isNegative() ? 'di_bawah' : 'sesuai_atau_di_atas'))];
    }
}
