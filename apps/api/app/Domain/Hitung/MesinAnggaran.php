<?php

namespace App\Domain\Hitung;

use Brick\Math\BigDecimal;
use Brick\Math\BigRational;
use Brick\Math\Exception\IntegerOverflowException;
use Brick\Math\RoundingMode;

// CALC-01..07, SRS-10: desimal dan alokasi tanpa float.
final class MesinAnggaran
{
    public static function hitung(array $row): array
    {
        // Float dari Excel atau badan JSON harus lewat Desimal dulu; lihat Desimal::aman().
        $row = array_map(Desimal::aman(...), $row);
        $konversi = BigRational::of($row['konversi'] ?? 1);
        $faktor = BigRational::of($row['faktor_alokasi'] ?? 1);
        if ($konversi->isZero()) {
            throw new GalatHitung('ERR-HIT-01', 'Konversi tidak boleh nol.');
        }
        if ($faktor->isLessThanOrEqualTo(0) || $faktor->isGreaterThan(1)) {
            throw new GalatHitung('ERR-HIT-02', 'Faktor alokasi harus lebih dari nol dan paling besar satu.');
        }
        if (($row['tarif_ditimpa'] ?? false) && trim((string) ($row['alasan_tarif'] ?? '')) === '') {
            throw new GalatHitung('ERR-HIT-03', 'Alasan penimpaan tarif wajib diisi.');
        }

        $perRotasi = BigRational::of($row['volume'])->multipliedBy($row['dosis'] ?? 1)->dividedBy($konversi);
        $setahun = $perRotasi->multipliedBy($row['rotasi'] ?? 1);

        return [
            'kebutuhan_per_rotasi' => (string) $perRotasi->toScale(6, RoundingMode::HalfUp),
            'kebutuhan_setahun' => (string) $setahun->toScale(6, RoundingMode::HalfUp),
            'total' => self::uang($setahun->multipliedBy($row['tarif'])->multipliedBy($faktor)),
        ];
    }

    public static function fasing(mixed $total, string $metode, array $bobot = []): array
    {
        $total = Desimal::aman($total);
        $bobot = Desimal::semua($bobot);
        if ($metode === 'langsung') {
            if (count($bobot) !== 12 || array_any($bobot, function ($nilai): bool {
                $desimal = BigDecimal::of($nilai);

                return $desimal->isNegative() || ! $desimal->isEqualTo(self::integer($nilai));
            })) {
                throw new GalatHitung('ERR-HIT-04', 'Isi 12 nilai bulanan yang tidak negatif.');
            }

            return array_values(array_map(self::integer(...), $bobot));
        }

        if ($metode === 'bulan_tertentu' && ($bobot === [] || array_diff($bobot, range(1, 12)) !== [])) {
            throw new GalatHitung('ERR-FAS-02', 'Pilih minimal satu bulan yang sah.');
        }

        $bobot = match ($metode) {
            'rata' => array_fill(0, 12, 1),
            'bulan_tertentu' => array_map(fn (int $bulan): int => (int) in_array($bulan, array_map('intval', $bobot), true), range(1, 12)),
            'rkb', 'produksi' => array_values($bobot),
            default => throw new GalatHitung('ERR-HTTP-422', 'Metode fasing tidak dikenal.'),
        };

        return self::alokasi(self::integer($total), $bobot);
    }

    // CALC-05(f)/08: hanya bulan yang beririsan dengan tahun anggaran.
    public static function fasingWbd(mixed $total, ?string $mulai, ?string $selesai, int $tahun, ?string $awalProyek): array
    {
        $awal = $mulai ?? $selesai;
        $akhir = $selesai ?? $mulai;
        if ($awal === null) {
            $awal = $akhir = max("$tahun-01-01", $awalProyek ?? "$tahun-01-01");
        }
        $awal = max($awal, "$tahun-01-01");
        $akhir = min($akhir, "$tahun-12-31");
        if ($awal > $akhir) {
            return array_fill(0, 12, 0);
        }

        return self::fasing($total, 'bulan_tertentu', range((int) substr($awal, 5, 2), (int) substr($akhir, 5, 2)));
    }

    public static function produksi(mixed $target, mixed $luas, mixed $bjr, array $sebaran, array $kalender = []): array
    {
        [$target, $luas, $bjr, $sebaran] = [Desimal::aman($target), Desimal::aman($luas), Desimal::aman($bjr), Desimal::semua($sebaran)];
        if (count($sebaran) !== 12 || ! BigDecimal::sum(...$sebaran)->isEqualTo(100)) {
            throw new GalatHitung('ERR-PRD-01', 'Jumlah sebaran produksi harus 100%.');
        }
        $kgSetahun = self::integer(BigDecimal::of($target)->multipliedBy($luas));
        $kg = self::alokasi($kgSetahun, array_values($sebaran));
        $hari = array_column($kalender, 'hari_efektif', 'bulan');

        return [
            'kg_setahun' => $kgSetahun,
            'bulan' => array_map(fn (int $nilai, int $bulan): array => [
                'bulan' => $bulan, 'kg' => $nilai,
                'tandan' => self::rasio($nilai, $bjr),
                'hari_panen' => $hari[$bulan] ?? null,
            ], $kg, range(1, 12)),
        ];
    }

    public static function pendapatan(array $kg, mixed $harga): ?array
    {
        $harga = Desimal::aman($harga);

        return $harga === null ? null : array_map(fn ($nilai): string => self::uang(BigDecimal::of(Desimal::aman($nilai))->multipliedBy($harga)), $kg);
    }

    public static function rasio(mixed $pembilang, mixed $penyebut, int $skala = 2): ?string
    {
        [$pembilang, $penyebut] = [Desimal::aman($pembilang), Desimal::aman($penyebut)];
        if ($penyebut === null || BigDecimal::of($penyebut)->isZero()) {
            return null;
        }

        return (string) BigDecimal::of($pembilang)->dividedBy($penyebut, $skala, RoundingMode::HalfUp);
    }

    private static function uang(BigRational|BigDecimal $nilai): string
    {
        $bulat = $nilai->toScale(2, RoundingMode::HalfUp);
        if ($bulat->abs()->isGreaterThan('999999999999999999.99')) {
            throw new GalatHitung('ERR-HTTP-422', 'Total melebihi kapasitas penyimpanan.');
        }

        return (string) $bulat;
    }

    private static function integer(mixed $nilai): int
    {
        try {
            return BigDecimal::of(Desimal::aman($nilai))->toScale(0, RoundingMode::HalfUp)->toInt();
        } catch (IntegerOverflowException) {
            throw new GalatHitung('ERR-HTTP-422', 'Nilai bulanan melebihi kapasitas penyimpanan.');
        }
    }

    private static function alokasi(int $total, array $bobot): array
    {
        $bobot = Desimal::semua($bobot);
        if (count($bobot) !== 12 || array_any($bobot, fn ($nilai): bool => BigDecimal::of($nilai)->isNegative())) {
            throw new GalatHitung('ERR-HTTP-422', 'Bobot harus terdiri dari 12 nilai tidak negatif.');
        }
        $jumlah = BigDecimal::sum(...$bobot);
        if ($jumlah->isZero()) {
            throw new GalatHitung('ERR-FAS-01', 'Fasing memerlukan bobot bulanan lebih dari nol.');
        }

        $pecahan = $nilai = [];
        foreach ($bobot as $i => $b) {
            $persis = BigRational::of($total)->multipliedBy($b)->dividedBy($jumlah);
            $nilai[$i] = $persis->toScale(0, RoundingMode::Floor)->toInt();
            $pecahan[$i] = $persis->minus($nilai[$i]);
        }
        uksort($pecahan, fn (int $a, int $b): int => $pecahan[$b]->compareTo($pecahan[$a]) ?: $a <=> $b);
        $sisa = (int) BigDecimal::of($total)->minus(BigDecimal::sum(...$nilai))->toInt();
        foreach (array_slice(array_keys($pecahan), 0, $sisa) as $i) {
            $nilai[$i]++;
        }

        return $nilai;
    }
}
