<?php

namespace Tests\Feature;

use App\Domain\Hitung\BandingAnggaran;
use App\Domain\Hitung\GalatHitung;
use App\Domain\Hitung\MesinAnggaran;
use App\Domain\Hitung\RingkasanAnggaran;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use PHPUnit\Framework\TestCase;

// SRS-12, CALC-01/02/05/06/07
final class MesinAnggaranTest extends TestCase
{
    public function test_calc05f_wbd_rata_dalam_tahun_dan_fallback_proyek(): void
    {
        $jadwal = MesinAnggaran::fasingWbd(10, '2027-02-01', '2027-04-10', 2027, null);
        self::assertSame([0, 4, 3, 3, 0, 0, 0, 0, 0, 0, 0, 0], $jadwal);
        self::assertSame(10, MesinAnggaran::fasingWbd(10, null, null, 2027, '2027-03-10')[2]);
        self::assertSame(10, MesinAnggaran::fasingWbd(10, null, null, 2027, null)[0]);
        self::assertSame([5, 5], array_slice(MesinAnggaran::fasingWbd(10, '2026-11-01', '2027-02-01', 2027, null), 0, 2));
    }

    public function test_calc09_banding_lintas_tahun(): void
    {
        $baris = fn ($id, $nama) => (object) ['baris' => $id, 'unit_kode' => 'BN', 'pusat' => 'TM',
            'kegiatan_id' => 'k1', 'bahan_id' => null, 'uraian' => $nama, 'total' => 10];
        $lama = BandingAnggaran::agregat([$baris('a', 'A'), $baris('b', 'B')], 'baris', []);
        $baru = BandingAnggaran::agregat([$baris('c', 'A'), $baris('d', 'C')], 'baris', []);
        self::assertSame(['pasangan', 'hapus', 'tambah'], array_column(BandingAnggaran::banding($lama, $baru), 'jenis'));
    }

    public function test_calc04_biaya_tm_per_hektare_memakai_biaya_tm_dan_luas_areal(): void
    {
        $biaya = ['TM' => 301, 'PNN' => 100];
        $kebun = RingkasanAnggaran::unit($biaya, [], [], '2.50', null, 'kebun');
        self::assertSame('120', $kebun['biaya_tm_per_ha']);
        self::assertSame('2.50', $kebun['luas_tm']);
        self::assertNull(RingkasanAnggaran::unit($biaya, [], [], '0', null, 'kebun')['biaya_tm_per_ha']);
        self::assertNull(RingkasanAnggaran::unit($biaya, [], [], null, null, 'ho')['biaya_tm_per_ha']);
    }

    public function test_srs12_ekstrak_excel_dengan_kebutuhan_per_rotasi(): void
    {
        $file = fopen(dirname(__DIR__, 4).'/DOCS/data/rkap_excel_2027_baris_anggaran.csv', 'r');
        self::assertNotFalse($file);
        $header = fgetcsv($file, escape: '');
        $diuji = $berbeda = 0;
        while (($csv = fgetcsv($file, escape: '')) !== false) {
            $row = array_combine($header, $csv);
            if (! is_numeric($row['kebutuhan']) || ! is_numeric($row['tarif']) || ! is_numeric($row['total_biaya'])) {
                continue;
            }
            // Ekstrak tidak memuat konversi/alokasi. Pakai kebutuhan tercatat sebagai checkpoint, bukan total Excel sebagai kebenaran.
            $rotasi = $row['rotasi'] === '' ? 1 : $row['rotasi'];
            $expected = BigDecimal::of($row['kebutuhan'])->multipliedBy($row['tarif'])->multipliedBy($rotasi)->toScale(2, RoundingMode::HalfUp);
            $hasil = MesinAnggaran::hitung(['volume' => $row['kebutuhan'], 'tarif' => $row['tarif'], 'rotasi' => $rotasi]);
            self::assertSame((string) $expected, $hasil['total'], $row['file'].':'.$row['baris']);
            $diuji++;
            $berbeda += (int) (! $expected->isEqualTo(BigDecimal::of($row['total_biaya'])->toScale(2, RoundingMode::HalfUp)));
        }
        fclose($file);
        self::assertSame(522, $diuji);
        self::assertSame(14, $berbeda);
    }

    public function test_srs12_kasus_khusus_memakai_rumus_baku(): void
    {
        foreach ([
            ['99', '80', '1000', '2', '60000', '1', '950400.00'],
            ['1279.066667', '80', '1000', '2', '60000', '1', '12279040.00'],
            ['5.45', '1', '1', '3', '250000', '1', '4087500.00'],
            ['4778', '1', '50', '1', '147500', '1', '14095100.00'],
            ['4210', '1', '50', '1', '147500', '1', '12419500.00'],
            ['1', '1', '1', '12', '2624600', '0.81435', '25648116.12'],
        ] as [$volume, $dosis, $konversi, $rotasi, $tarif, $faktor, $total]) {
            self::assertSame($total, MesinAnggaran::hitung([
                'volume' => $volume, 'dosis' => $dosis, 'konversi' => $konversi, 'rotasi' => $rotasi,
                'tarif' => $tarif, 'faktor_alokasi' => $faktor,
            ])['total']);
        }
        $thr = array_replace(array_fill(0, 12, 0), [2 => 1500000]);
        self::assertSame($thr, MesinAnggaran::fasing(1500000, 'langsung', $thr));
    }

    public function test_calc05_sisa_terbesar_dan_seri_bulan_awal(): void
    {
        self::assertSame([2, 2, 1, 1, 1, 1, 1, 1, 1, 1, 1, 1], MesinAnggaran::fasing('13.5', 'rata'));
        self::assertSame([0, 3, 0, 2, 0, 0, 0, 0, 0, 0, 0, 0], MesinAnggaran::fasing(5, 'bulan_tertentu', [4, 2]));
        $bobot = [1, 2, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0];
        foreach (['rkb', 'produksi'] as $metode) {
            self::assertSame([3, 7, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0], MesinAnggaran::fasing(10, $metode, $bobot));
        }
        self::assertSame(9007199254740993, array_sum(MesinAnggaran::fasing('9007199254740993', 'rata')));
    }

    /**
     * CALC-01, SRS-10 — float tidak boleh dipotong diam-diam.
     *
     * `BigNumber::of()` hanya menerima int|string; float yang lolos ke sana dikonversi implisit
     * menjadi int, jadi faktor alokasi 0,81435 pernah menjadi 0 dan seluruh baris bernilai nol
     * tanpa satu pun galat. Excel dan badan permintaan JSON keduanya memberi float.
     */
    public function test_calc01_pecahan_float_dihitung_persis(): void
    {
        $hasil = MesinAnggaran::hitung([
            'volume' => 5262.5, 'dosis' => 1.25, 'konversi' => 1.0,
            'rotasi' => 2, 'tarif' => 12000.0, 'faktor_alokasi' => 0.81435,
        ]);

        self::assertSame('6578.125000', $hasil['kebutuhan_per_rotasi']);
        self::assertSame('13156.250000', $hasil['kebutuhan_setahun']);
        self::assertSame('128565506.25', $hasil['total']);

        self::assertSame([3, 7, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0],
            MesinAnggaran::fasing(10.0, 'produksi', [1.5, 3.5, ...array_fill(0, 10, 0.0)]));
        self::assertSame('0.25', MesinAnggaran::rasio(0.5, 2.0));
        self::assertSame(101, MesinAnggaran::produksi(50.5, 2.0, 5, [100.0, ...array_fill(0, 11, 0.0)])['kg_setahun']);
    }

    public function test_calc06_calc07_produksi_dan_pendapatan(): void
    {
        $sebaran = [25, 75, ...array_fill(0, 10, 0)];
        $hasil = MesinAnggaran::produksi(101, 1, 5, $sebaran, [['bulan' => 1, 'hari_efektif' => 23]]);
        self::assertSame(101, $hasil['kg_setahun']);
        self::assertSame(['bulan' => 1, 'kg' => 25, 'tandan' => '5.00', 'hari_panen' => 23], $hasil['bulan'][0]);
        self::assertSame(['75000.00', '228000.00'], MesinAnggaran::pendapatan([25, 76], 3000));
        self::assertNull(MesinAnggaran::pendapatan([25], null));
        $this->expectException(GalatHitung::class);
        MesinAnggaran::produksi(101, 1, 5, array_fill(0, 12, 1));
    }
}
