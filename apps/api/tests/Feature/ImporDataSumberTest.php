<?php

namespace Tests\Feature;

use App\Auth\Otentikasi;
use App\Console\Commands\ImporDataSumber;
use App\Models\PenggunaSesi;
use Brick\Math\BigDecimal;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

// FR-IMP-01..07, API-40..44 — perintah impor dari DOCS/data.
final class ImporDataSumberTest extends TestCase
{
    use RefreshDatabase;

    private const SUKSES = 0;

    private const GAGAL = 1;

    protected function beforeRefreshingDatabase(): void
    {
        // Repo ini tidak memasang Mockery, jadi keluaran konsol diperiksa apa adanya
        // lewat Artisan::output(), bukan lewat ekspektasi PendingCommand.
        $this->withoutMockingConsoleOutput();
    }

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutMockingConsoleOutput();
        config(['mcp.fake' => true]);
        Storage::fake(config('filesystems.default'));
    }

    /** @param array<string, mixed> $argumen */
    private function jalankan(array $argumen = []): array
    {
        $kode = $this->artisan('rkap:impor-data-sumber', $argumen);

        return [$kode, Artisan::output()];
    }

    public function test_frimp01_menolak_tanpa_identitas_pengguna(): void
    {
        [$kode, $keluaran] = $this->jalankan();

        self::assertSame(self::GAGAL, $kode);
        self::assertStringContainsString('Impor dicatat atas nama pengguna', $keluaran);
    }

    public function test_frimp01_menolak_email_yang_belum_pernah_masuk(): void
    {
        [$kode, $keluaran] = $this->jalankan(['--sebagai' => 'asing@rkap.test']);

        self::assertSame(self::GAGAL, $kode);
        self::assertStringContainsString('harus masuk ke RKAP lebih dulu', $keluaran);
    }

    public function test_srs06_menolak_peran_yang_tidak_berhak_mengimpor(): void
    {
        $this->sesi('KERANI');

        [$kode, $keluaran] = $this->jalankan(['--sebagai' => 'penguji@rkap.test']);

        self::assertSame(self::GAGAL, $kode);
        self::assertStringContainsString('tidak berhak mengimpor', $keluaran);
    }

    public function test_api20_menolak_bila_belum_ada_tahun_terbuka(): void
    {
        $this->sesi('MANAJER_KEUANGAN');

        [$kode, $keluaran] = $this->jalankan(['--sebagai' => 'penguji@rkap.test']);

        self::assertSame(self::GAGAL, $kode);
        self::assertStringContainsString('Buka tahun anggaran lebih dulu', $keluaran);
    }

    public function test_frimp01_memvalidasi_workbook_kebun_tanpa_menyimpan(): void
    {
        $this->bukaRkap();
        $this->sesi('MANAJER_KEUANGAN');

        [$kode, $keluaran] = $this->jalankan([
            '--sebagai' => 'penguji@rkap.test',
            '--berkas' => ['RKAP Produksi Janji Matogu Tahun  2027 (3).xlsx'],
            '--dir' => base_path('../../DOCS/data'),
        ]);

        self::assertSame(self::SUKSES, $kode, $keluaran);
        self::assertStringContainsString('divalidasi saja', $keluaran);

        // Tanpa --simpan, berkas sumber tetap tersimpan dan batch tercatat, tetapi tidak ada
        // satu pun baris anggaran yang masuk ke pohon unit.
        $batch = DB::table('impor_batch')->first();
        self::assertNotNull($batch, 'batch impor harus tercatat');
        self::assertSame('excel_kebun_2027', $batch->jenis_templat);
        self::assertNotSame('disimpan', $batch->status);
        Storage::disk()->assertExists($batch->berkas_s3_key);
    }

    /**
     * S2-23, SRS-09 — berkas Ternak KP diimpor ke unit ternak, bukan dilewati. Lembar "Ternak"
     * workbook 2027 memetakan ke pusat biaya TRN, yang memang dimiliki unit ternak (K-41).
     */
    public function test_s2_23_mengimpor_berkas_ternak_ke_unit_ternak(): void
    {
        $this->bukaRkap();
        $this->sesi('MANAJER_KEUANGAN');

        [$kode, $keluaran] = $this->jalankan([
            '--sebagai' => 'penguji@rkap.test',
            '--unit' => ['KP-TERNAK'],
            '--dir' => base_path('../../DOCS/data'),
        ]);

        self::assertSame(self::SUKSES, $kode, $keluaran);
        self::assertStringNotContainsString('Dilewati', $keluaran);
        self::assertStringContainsString('RKAP ternak KP', $keluaran);
        // Rekonsiliasi TRN dicetak dan cocok dengan Excel (S2-20): tidak ada selisih.
        self::assertMatchesRegularExpression('/TRN\s+10 baris · Excel\s+257\.680\.000/', $keluaran);
        $batch = DB::table('impor_batch')->first();
        self::assertNotNull($batch, 'batch impor unit ternak harus tercatat');
        self::assertSame('excel_kebun_2027', $batch->jenis_templat);
        self::assertNotSame('disimpan', $batch->status);
    }

    public function test_frimp01_melewati_unit_yang_tidak_ada_di_versi(): void
    {
        $this->bukaRkap();
        DB::table('rkap_unit')->where('unit_kode', 'KP-Ternak')->orWhere('unit_kode', 'KP-TERNAK')->delete();
        $this->sesi('MANAJER_KEUANGAN');

        [$kode, $keluaran] = $this->jalankan([
            '--sebagai' => 'penguji@rkap.test',
            '--unit' => ['KP-TERNAK'],
            '--dir' => base_path('../../DOCS/data'),
        ]);

        self::assertSame(self::GAGAL, $kode);
        self::assertStringContainsString('tidak ada di versi ini', $keluaran);
    }

    public function test_frimp06_bersihkan_membatalkan_batch_lama_bukan_yang_tersimpan(): void
    {
        $this->bukaRkap();
        $this->sesi('MANAJER_KEUANGAN');
        $argumen = [
            '--sebagai' => 'penguji@rkap.test',
            '--berkas' => ['RKAP Produksi Janji Matogu Tahun  2027 (3).xlsx'],
            '--dir' => base_path('../../DOCS/data'),
        ];

        [$kode] = $this->jalankan($argumen);
        self::assertSame(self::SUKSES, $kode);
        $pertama = DB::table('impor_batch')->value('id');
        self::assertNotNull($pertama);

        // Batch kedua pada unit yang sama, berstatus `disimpan`: tidak boleh ikut dibatalkan.
        $kembar = (string) Str::orderedUuid();
        $asli = (array) DB::table('impor_batch')->where('id', $pertama)->first();
        DB::table('impor_batch')->insert([...$asli, 'id' => $kembar, 'status' => 'disimpan']);

        [$kode, $keluaran] = $this->jalankan($argumen + ['--bersihkan' => true]);
        self::assertSame(self::SUKSES, $kode, $keluaran);
        self::assertStringContainsString('dibatalkan', $keluaran);
        self::assertSame('dibatalkan', DB::table('impor_batch')->where('id', $pertama)->value('status'));
        self::assertNotSame('dibatalkan', DB::table('impor_batch')->where('id', $kembar)->value('status'));
    }

    /**
     * CALC-06 — kolom kg bulanan workbook dipakai apa adanya sebagai rencana produksi awal.
     *
     * Workbook lama kerap tidak sejalan dengan dirinya sendiri: Janji Matogu menulis deret bulanan
     * yang berjumlah 231.728 kg sementara baris "Jumlah"-nya menulis 282.000 kg, dan Binanga
     * menulis tiga luas TM yang berbeda. Yang dipakai adalah deret bulanannya, bukan hasil
     * kali target kg/ha dengan luas TM, sehingga angka awal di RKAP sama dengan di workbook.
     */
    public function test_calc06_rencana_produksi_memakai_kg_bulanan_workbook(): void
    {
        $this->bukaRkap();
        $this->sesi('MANAJER_KEUANGAN');

        [$kode, $keluaran] = $this->jalankan([
            '--sebagai' => 'penguji@rkap.test',
            '--berkas' => ['RKAP Produksi Janji Matogu Tahun  2027 (3).xlsx'],
            '--dir' => base_path('../../DOCS/data'),
            '--konfirmasi' => true, '--simpan' => true,
        ]);

        self::assertSame(self::SUKSES, $kode, $keluaran);
        self::assertStringContainsString('disimpan', $keluaran);
        $rencana = DB::table('produksi_rencana')->orderBy('bulan')->get();
        self::assertCount(12, $rencana, $keluaran);
        self::assertSame(231728, (int) $rencana->sum('kg'));
        self::assertSame(16475, (int) $rencana->firstWhere('bulan', 1)->kg);
        self::assertSame('100.00', (string) BigDecimal::sum(...$rencana->pluck('sebaran_persen')->all()));
    }

    /**
     * S2-20, FR-IMP-04 — perintah mencetak rekonsiliasi Total Excel vs total hitung ulang per
     * pusat biaya, dan `--konfirmasi` tidak menyentuh peringatan yang mengubah angka anggaran
     * (ERR-IMP-10/11/12/13): selisih nilai dan tarif tetap diputuskan orang di layar Impor Excel.
     */
    public function test_s2_20_mencetak_rekonsiliasi_dan_tidak_mengonfirmasi_selisih_nilai(): void
    {
        $this->bukaRkap();
        $this->sesi('MANAJER_KEUANGAN');

        [$kode, $keluaran] = $this->jalankan([
            '--sebagai' => 'penguji@rkap.test',
            '--berkas' => ['RKAP TM JM Tahun  2027.xlsx'],
            '--dir' => base_path('../../DOCS/data'),
            '--konfirmasi' => true,
        ]);

        self::assertSame(self::SUKSES, $kode, $keluaran);
        // Tiga pusat biaya berkas TM Binanga, masing-masing dengan Excel, hitung, dan selisihnya.
        foreach (['TM', 'PNN', 'ANG'] as $pusat) {
            self::assertMatchesRegularExpression(
                '/\n\s*'.$pusat.'\s+\d+ baris · Excel\s+[\d.]+ · hitung\s+[\d.]+ · selisih\s+-?[\d.]+/u',
                $keluaran, $pusat);
        }
        // Dua baris Dolomit yang sel Totalnya diketik tangan tetap berselisih, dan selisih itu
        // tidak ikut dikonfirmasi walaupun --konfirmasi diberikan.
        $selisih = DB::table('impor_temuan')->whereIn('kode', ImporDataSumber::PUTUSAN_MANUSIA)->get();
        self::assertNotEmpty($selisih, $keluaran);
        foreach ($selisih as $temuan) {
            self::assertNull($temuan->dikonfirmasi_pada, $temuan->kode.': '.$temuan->pesan);
        }
    }

    /**
     * FR-IMP-05, ERR-IMP-14 — usulan sub-kategori PDO menutup baris yang belum terpetakan,
     * dan uraian yang tidak tercakup aturan dilaporkan, bukan ditebak.
     */
    public function test_frimp05_mengusulkan_subkategori_dan_melaporkan_yang_tidak_tercakup(): void
    {
        $this->bukaRkap();
        $this->sesi('MANAJER_KEUANGAN');
        $argumen = [
            '--sebagai' => 'penguji@rkap.test',
            '--berkas' => ['RKAP TM JM Tahun  2027.xlsx'],
            '--dir' => base_path('../../DOCS/data'),
        ];

        [$kode, $keluaran] = $this->jalankan($argumen + ['--tanpa-peta' => true]);
        self::assertSame(self::SUKSES, $kode, $keluaran);
        self::assertSame(0, DB::table('impor_temuan')->where('kode', 'ERR-IMP-14')->count(), 'pemetaan PDO tidak memblokir impor');
        $tanpaPeta = DB::table('impor_baris')->whereRaw("hasil_pemetaan->>'subkategori_nama' is null")
            ->whereRaw("hasil_pemetaan->>'jenis' is distinct from 'produksi_rencana'")->count();
        self::assertGreaterThan(50, $tanpaPeta, 'tanpa peta, baris dibiarkan tanpa sub-kategori');

        // Aturan sengaja hanya mencakup bahan TM; baris upah TM harus tersisa sebagai laporan.
        $peta = tempnam(sys_get_temp_dir(), 'peta').'.json';
        file_put_contents($peta, json_encode(['aturan' => [
            ['pusat' => ['TM'], 'bahan' => true, 'cocok' => '.*', 'kode' => 'PBB-01'],
            ['pusat' => ['ANG'], 'cocok' => '.*', 'kode' => 'PBB-04'],
        ]], JSON_THROW_ON_ERROR));

        [$kode, $keluaran] = $this->jalankan($argumen + ['--bersihkan' => true, '--peta' => $peta]);
        self::assertSame(self::SUKSES, $kode, $keluaran);
        self::assertStringContainsString('diberi usulan sub-kategori', $keluaran);
        self::assertStringContainsString('tidak tercakup aturan sub-kategori', $keluaran);
        self::assertStringContainsString('TM · ', $keluaran);

        $batch = DB::table('impor_batch')->where('status', 'divalidasi')->value('id');
        $sisa = DB::table('impor_baris')->where('batch_id', $batch)->whereRaw("hasil_pemetaan->>'subkategori_nama' is null")
            ->whereRaw("hasil_pemetaan->>'jenis' is distinct from 'produksi_rencana'")->count();
        self::assertLessThan($tanpaPeta, $sisa, 'usulan harus mengurangi baris tanpa sub-kategori');
        self::assertGreaterThan(0, DB::table('impor_baris')->where('batch_id', $batch)
            ->whereRaw("hasil_pemetaan->>'subkategori_nama' = 'PEMELIHARAAN TM'")->count());

        // Penolakan simpan harus menyebut temuannya, bukan nama kelas pengecualian.
        [$kode, $keluaran] = $this->jalankan($argumen + ['--bersihkan' => true, '--peta' => $peta, '--simpan' => true]);
        self::assertSame(self::SUKSES, $kode, $keluaran);
        self::assertStringContainsString('tidak disimpan: ERR-', $keluaran);
        self::assertStringNotContainsString('HttpResponseException', $keluaran);
        self::assertStringContainsString('tertahan temuan', $keluaran);
    }

    private function sesi(string $peran): PenggunaSesi
    {
        return PenggunaSesi::create([
            'pdo_user_id' => Str::uuid(), 'nama' => 'Penguji', 'email' => 'penguji@rkap.test',
            'peran' => $peran, 'unit_refs' => [], 'diperbarui_pada' => now(),
        ]);
    }

    private function bukaRkap(): void
    {
        $finance = PenggunaSesi::create([
            'pdo_user_id' => Str::uuid(), 'nama' => 'Keuangan', 'email' => 'keuangan@rkap.test',
            'peran' => 'MANAJER_KEUANGAN', 'unit_refs' => [], 'diperbarui_pada' => now(),
        ]);
        $token = ['Authorization' => 'Bearer '.$finance->createToken(Otentikasi::namaToken(), expiresAt: now()->addHour())->plainTextToken];
        $this->postJson('/api/v1/tahun', ['tahun' => 2027], $token)->assertCreated();
        $this->app['auth']->forgetGuards();
    }
}
