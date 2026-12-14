<?php

namespace Tests\Feature;

use App\Domain\Hitung\MesinAnggaran;
use App\Services\Impor\ParserExcel;
use Brick\Math\BigDecimal;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Tests\TestCase;

final class ParserExcelTest extends TestCase
{
    public function test_srs29_semua_workbook_2027_dibaca_dalam_batas_waktu(): void
    {
        $parser = new ParserExcel;
        $folder = base_path('../../DOCS/data');
        $files = glob($folder.'/RKAP*.xlsx');
        $waktu = microtime(true);
        self::assertCount(14, $files);
        $pemetaan = [];
        foreach ($files as $berkas) {
            $hasil = $parser->baca($berkas, 'excel_kebun_2027');
            self::assertSame([], $hasil['temuan'], basename($berkas));
            self::assertNotEmpty($hasil['baris'], basename($berkas));
            $pemetaan[basename($berkas)] = $hasil['baris'];
        }
        self::assertLessThan(30, microtime(true) - $waktu);

        $tm = $pemetaan['RKAP TM KP Tahun  2027 (2).xlsx'];
        $gramoxone = $this->cari($tm, 'TM', 34);
        self::assertSame(9_600_000, $gramoxone['total']);
        self::assertTrue($gramoxone['indikasi_bahan']);
        $mandor = $this->cari($tm, 'TM', 8);
        self::assertSame('0.81435', $mandor['faktor_alokasi']);
        self::assertSame('2624600.0', $mandor['tarif']);
        $tbm = $this->cari($pemetaan['RKAP TBM III  KP Tahun  2027 (1).xlsx'], 'TBM3', 29);
        self::assertSame(750_000, $tbm['total']);
        self::assertEquals(31.68, $tbm['volume_excel']);
        $dolomit = $this->cari($pemetaan['RKAP TM Binanga Tahun  2027.xlsx'], 'TM', 63);
        self::assertSame(147_500, $dolomit['tarif']);
        self::assertStringContainsString('Rock Phospat', $dolomit['uraian_induk']);

        // FR-IMP-02: baris induk kelompok tidak punya tarif maupun total; biayanya ada pada
        // baris upah dan bahan di bawahnya, jadi baris induk sendiri tidak diimpor.
        $jm = $pemetaan['RKAP TM JM Tahun  2027.xlsx'];
        self::assertNull($this->cari($jm, 'TM', 45, false), 'baris induk "Pemupukan SM I" tidak boleh ikut');
        self::assertSame('Pemupukan SM I', $this->cari($jm, 'TM', 46)['kelompok']);
        // Tarif kosong dengan total nol berarti biaya nihil di unit ini ("Biaya dari Binanga").
        $supir = $this->cari($jm, 'ANG', 10);
        self::assertSame(0, $supir['tarif']);
        self::assertSame(0, $supir['total']);
        // Satuan yang terbaca sebagai angka nol tidak boleh menggantikan satuan baris.
        self::assertSame('Trip', $this->cari($tm, 'TM', 88)['satuan']);

        foreach (['KP Tahun  2027 (2)' => 46, 'Binanga Tahun  2027' => 46, 'Janji Matogu Tahun  2027 (3)' => 0] as $nama => $jumlah) {
            $aktual = array_filter($pemetaan["RKAP Produksi {$nama}.xlsx"], fn ($baris) => ! $baris['data_mentah']['hanya_pratinjau']);
            self::assertCount($jumlah, $aktual);
        }

        // S2-25, K-44 — berkas Sosa revisi 14 Des 2026: blok 2027 terbaca sebagai rencana, dan
        // total per pusat biaya sama dengan lembar Excel (TBM I masuk pusat biaya TBM1 unit SS).
        $rencanaSosa = array_values(array_filter($pemetaan['RKAP Produksi Sosa Tahun  2027.xlsx'],
            fn ($baris) => ($baris['data_mentah']['tahun'] ?? null) === 2027));
        self::assertCount(12, $rencanaSosa);
        foreach ($rencanaSosa as $baris) {
            self::assertTrue($baris['data_mentah']['rencana_excel'], 'Produksi Sosa baris '.$baris['baris_excel']);
        }
        self::assertSame(1_262_267, (int) round(array_sum(array_map(fn ($baris) => (float) $baris['data_mentah']['kg'], $rencanaSosa))));
        $totalSosa = [];
        foreach (['RKAP TM Sosa Tahun  2027.xlsx', 'RKAP TBM I  Sosa Tahun  2027.xlsx'] as $nama) {
            foreach ($pemetaan[$nama] as $baris) {
                $m = $baris['data_mentah'];
                if (isset($m['pusat_biaya_kode']) && is_numeric($m['total'] ?? null)) {
                    // Total Excel disimpan per baris dalam dua desimal (seperti total_excel di batch impor).
                    $totalSosa[$m['pusat_biaya_kode']] = ($totalSosa[$m['pusat_biaya_kode']] ?? 0) + round((float) $m['total'], 2);
                }
            }
        }
        self::assertSame(
            ['TM' => 1_064_348_216, 'PNN' => 390_558_538, 'ANG' => 388_586_495, 'TBM1' => 310_531_043],
            array_map(fn ($total) => (int) round($total), $totalSosa),
        );

        foreach ($pemetaan as $nama => $baris) {
            foreach ($baris as $row) {
                $terbaca[$nama][trim($row['lembar'], ' ,')][$row['baris_excel']] = $row['data_mentah']['total'] ?? null;
            }
        }
        $csv = fopen($folder.'/rkap_excel_2027_baris_anggaran.csv', 'r');
        $kolom = fgetcsv($csv, escape: '');
        while (($nilai = fgetcsv($csv, escape: '')) !== false) {
            $referensi = array_combine($kolom, $nilai);
            if (is_numeric($referensi['total_biaya']) && is_numeric($referensi['tarif'])) {
                self::assertEqualsWithDelta((float) $referensi['total_biaya'],
                    $terbaca[$referensi['file']][trim($referensi['sheet'])][$referensi['baris']], 0.01);
            }
        }
        fclose($csv);
    }

    /**
     * S2-20, FR-IMP-04, CALC-01 — uji acuan rumus Excel.
     *
     * Operand diambil dari rumus kolom *Total Biaya* milik Excel sendiri, sehingga hitung ulang
     * CALC-01 menghasilkan angka yang sama dengan Excel. Yang diuji di sini adalah angka hasil
     * akhir per pusat biaya, bukan jalur impor, supaya kegagalan menunjuk langsung ke parser.
     */
    public function test_s2_20_calc01_hitung_ulang_sama_dengan_total_excel(): void
    {
        $parser = new ParserExcel;
        // Pengecualian: dua baris "Bahan : Dolomit" per berkas yang kolom Total-nya diketik tangan
        // (10.272.700 yang sama pada dua baris bertarif berbeda), jadi Excel sendiri tidak konsisten.
        // Baris itu tetap memunculkan peringatan ERR-IMP-13 untuk diputuskan manusia.
        $acuan = [
            'RKAP TM KP Tahun  2027 (2).xlsx' => ['TM' => 0, 'PNN' => 0, 'ANG' => 0],
            'RKAP TBM II  KP Tahun  2027 (3).xlsx' => ['TBM2' => 0],
            'RKAP TBM III  KP Tahun  2027 (1).xlsx' => ['TBM3' => 0],
            'RKAP BIBITAN KP Tahun  2027 (2).xlsx' => ['BIB' => 0],
            'RKAP ternak KP Tahun  2027 (1).xlsx' => ['TRN' => 0],
            'RKAP TBM II  BINANGA Tahun  2027.xlsx' => ['TBM2' => 0],
            'RKAP TM Binanga Tahun  2027.xlsx' => ['TM' => 2, 'PNN' => 0, 'ANG' => 0],
            'RKAP TM JM Tahun  2027.xlsx' => ['TM' => 2, 'PNN' => 0, 'ANG' => 0],
        ];
        foreach ($acuan as $nama => $diizinkan) {
            $berbeda = [];
            $selisih = [];
            foreach ($parser->baca(base_path('../../DOCS/data/'.$nama), 'excel_kebun_2027')['baris'] as $row) {
                $m = $row['data_mentah'];
                if (($m['jenis'] ?? '') !== 'hitung' || ! is_numeric($m['total'] ?? null)) {
                    continue;
                }
                $pusat = $m['pusat_biaya_kode'];
                $hitung = MesinAnggaran::hitung($m)['total'];
                $beda = BigDecimal::of($hitung)->minus($m['total']);
                $selisih[$pusat] = BigDecimal::of($selisih[$pusat] ?? 0)->plus($beda);
                if (! $beda->abs()->isLessThanOrEqualTo(1)) {
                    $berbeda[$pusat][] = "r{$row['baris_excel']} {$m['uraian']}: Excel {$m['total']} vs hitung {$hitung}";
                }
            }
            self::assertSame(array_keys($diizinkan), array_keys($selisih), $nama);
            foreach ($diizinkan as $pusat => $jumlah) {
                self::assertCount($jumlah, $berbeda[$pusat] ?? [],
                    $nama." {$pusat}:\n".implode("\n", $berbeda[$pusat] ?? []));
                if ($jumlah === 0) {
                    // Batas satu rupiah: total Excel menyimpan pecahan sen, CALC-01 membulatkan ke rupiah.
                    self::assertTrue($selisih[$pusat]->abs()->isLessThanOrEqualTo(1),
                        "{$nama} {$pusat}: selisih total {$selisih[$pusat]}");
                }
            }
        }
    }

    /**
     * S2-20, CALC-01 — tiap bentuk rumus Total Biaya menentukan operand mana yang dipakai.
     * Nilai Excel asli tetap tersimpan di `*_excel` supaya selisih dapat ditelusuri manusia.
     */
    public function test_s2_20_operand_mengikuti_bentuk_rumus_total_biaya(): void
    {
        $parser = new ParserExcel;
        $tm = $parser->baca(base_path('../../DOCS/data/RKAP TM KP Tahun  2027 (2).xlsx'), 'excel_kebun_2027')['baris'];

        // `=Kebutuhan*Tarif*Rotasi` — basis kuantitas kolom Kebutuhan, bukan kolom Volume;
        // satuannya pun ikut kolom Kebutuhan (keft), bukan satuan baris (Pokok).
        $semprot = $this->cari($tm, 'TM', 32);
        self::assertSame('keft', $semprot['satuan']);
        self::assertSame('Pokok', $semprot['satuan_excel']);
        self::assertEquals($semprot['kebutuhan'], $semprot['volume']);
        self::assertSame(38_824_000, (int) MesinAnggaran::hitung($semprot)['total']);

        // `=Dosis*Tarif*Rotasi` — Excel memakai kolom Dosis sebagai kuantitas; kolom Volume
        // dan Kebutuhan tidak ikut dikalikan sama sekali.
        $gramoxon = $this->cari($tm, 'TM', 34);
        self::assertEquals(80, $gramoxon['volume']);
        self::assertEquals(1, $gramoxon['dosis']);
        self::assertEquals(2, $gramoxon['rotasi']);
        self::assertEqualsWithDelta(1.1918, $gramoxon['volume_excel'], 0.0001);
        self::assertSame(80, $gramoxon['dosis_excel']);
        self::assertSame(9_600_000, (int) MesinAnggaran::hitung($gramoxon)['total']);

        // Dua kolom kuantitas sekaligus (`=Kebutuhan*Dosis*Tarif`): yang pertama menjadi basis,
        // sisanya masuk ke `dosis` supaya CALC-01 mengalikan keduanya.
        $premi = $this->cari($tm, 'PNN', 12);
        self::assertEquals(104, $premi['volume']);
        self::assertEquals(4, $premi['dosis']);
        self::assertSame(27_040_000, (int) MesinAnggaran::hitung($premi)['total']);

        // Alokasi tarif (mis. gaji mandor dibagi antar pusat biaya) tetap jalan seperti semula.
        self::assertSame('0.81435', $this->cari($tm, 'TM', 8)['faktor_alokasi']);
    }

    public function test_srs28_biaya_umum_baca_jabatan_bulan_dan_nama_lanjutan(): void
    {
        $parser = new ParserExcel;
        $path = base_path('../../DOCS/data/RENCANA_ANGGARAN_BIAYA_UMUM_BPN_TAHUN_2027.xlsx');
        $hasil = $parser->baca($path, 'biaya_umum');
        self::assertSame([], $hasil['temuan']);
        self::assertCount(76, $hasil['baris']);
        self::assertSame('ASISTEN', $this->cari($hasil['baris'], 'GSK', 11)['jabatan']);
        self::assertStringContainsString('DILUAR JALAN PRODUKSI', $this->cari($hasil['baris'], 'BUM', 66)['kelompok']);

        $buku = IOFactory::load($path);
        $buku->getActiveSheet()->setCellValue('G11', 100)->setCellValue('S11', 120);
        $buku->getActiveSheet()->setCellValue('H12', 'bukan angka');
        $this->denganBerkas($buku, function (string $hasilPath) use ($parser): void {
            $baris = array_column($parser->baca($hasilPath, 'biaya_umum')['baris'], null, 'baris_excel');
            self::assertSame(100, $baris[11]['data_mentah']['nominal_bulan'][0]);
            self::assertSame('ERR-IMP-22', $baris[11]['temuan'][0]['kode']);
            self::assertSame('ERR-IMP-23', $baris[12]['temuan'][0]['kode']);
        });
    }

    public function test_srs27_templat_baku_dan_galat_struktur(): void
    {
        $parser = new ParserExcel;
        $buku = new Spreadsheet;
        $kepala = ParserExcel::KOLOM['tm'];
        $buku->getActiveSheet()->fromArray([
            $kepala,
            array_replace(array_fill_keys($kepala, null), ['kelompok' => 'Uji', 'uraian' => 'Babat', 'satuan' => 'ha', 'volume' => 10, 'tarif' => 65_000]),
            array_replace(array_fill_keys($kepala, null), ['kelompok' => 'Uji', 'uraian' => 'Tanpa tarif', 'satuan' => 'ha', 'volume' => 10]),
        ]);
        $this->denganBerkas($buku, function (string $path) use ($parser): void {
            $hasil = $parser->baca($path, 'tm');
            self::assertSame([], $hasil['temuan']);
            self::assertCount(2, $hasil['baris']);
            self::assertSame('TM', $hasil['baris'][0]['data_mentah']['pusat_biaya_kode']);
            self::assertSame([], $hasil['baris'][0]['temuan']);
            self::assertSame('ERR-IMP-02', $hasil['baris'][1]['temuan'][0]['kode']);
            self::assertSame('ERR-IMP-01', $parser->baca($path, 'excel_kebun_2027')['temuan'][0]['kode']);
        });
    }

    private function cari(array $baris, string $pusat, int $nomor, bool $wajib = true): ?array
    {
        foreach ($baris as $row) {
            if ($row['baris_excel'] === $nomor && ($row['data_mentah']['pusat_biaya_kode'] ?? null) === $pusat) {
                return $row['data_mentah'];
            }
        }
        if ($wajib) {
            self::fail("Tidak menemukan {$pusat}:{$nomor}");
        }

        return null;
    }

    private function denganBerkas(Spreadsheet $buku, callable $uji): void
    {
        $path = tempnam(sys_get_temp_dir(), 'rkap-test-');
        try {
            (new Xlsx($buku))->save($path);
            $uji($path);
        } finally {
            unlink($path);
            $buku->disconnectWorksheets();
        }
    }
}
