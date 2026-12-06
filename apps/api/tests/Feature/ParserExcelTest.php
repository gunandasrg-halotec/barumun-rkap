<?php

namespace Tests\Feature;

use App\Services\Impor\ParserExcel;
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
        self::assertCount(11, $files);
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
        self::assertSame('1000', $gramoxone['konversi']);
        // SRS-10: pecahan disimpan sebagai desimal persis, bukan float — float yang masuk ke
        // brick/math dipotong diam-diam menjadi bilangan bulat.
        self::assertSame('2426.5', $gramoxone['volume']);
        self::assertSame(80, $gramoxone['dosis']);
        self::assertTrue($gramoxone['indikasi_bahan']);
        $mandor = $this->cari($tm, 'TM', 8);
        self::assertSame('0.81435', $mandor['faktor_alokasi']);
        self::assertSame('2624600.0', $mandor['tarif']);
        $tbm = $this->cari($pemetaan['RKAP TBM III  KP Tahun  2027 (1).xlsx'], 'TBM3', 29);
        self::assertEquals(31.68, $tbm['volume']);
        self::assertSame(750_000, $tbm['total']);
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
