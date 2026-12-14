<?php

namespace Tests\Feature;

use App\Auth\Otentikasi;
use App\Jobs\ProsesImporExcel;
use App\Models\PenggunaSesi;
use App\Services\Impor\ParserExcel;
use App\Services\KonteksRkap;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Tests\TestCase;

// API-40..44, ENT-24..26, JOB-01, SRS-06/07/11.
final class ImporExcelApiTest extends TestCase
{
    use RefreshDatabase;

    private const KP = '00000000-0000-4000-8000-000000000001';

    private const BN = '00000000-0000-4000-8000-000000000002';

    private const SUBKATEGORI = '00000000-0000-4000-8000-000000000100';

    protected function beforeRefreshingDatabase(): void
    {
        $this->withoutMockingConsoleOutput();
    }

    protected function setUp(): void
    {
        parent::setUp();
        config(['mcp.fake' => true]);
        Storage::fake(config('filesystems.default'));
    }

    public function test_api_40_templat_baku_dan_biaya_umum_dengan_autentikasi(): void
    {
        $this->getJson('/api/v1/templat/tm')->assertUnauthorized();
        $akun = $this->token('KERANI', [self::KP]);
        $this->get('/api/v1/templat/tm', $akun)->assertOk()->assertDownload('Templat_RKAP_tm.xlsx');
        $this->get('/api/v1/templat/biaya_umum', $akun)->assertOk()->assertDownload('RKAP_Biaya_Umum.xlsx');
        $this->getJson('/api/v1/templat/traksi', $akun)->assertNotFound();
        $this->getJson('/api/v1/templat/excel_kebun_2027', $akun)->assertNotFound();
    }

    public function test_api_41_job_01_menyimpan_sumber_dan_membatasi_cakupan(): void
    {
        Queue::fake([ProsesImporExcel::class]);
        $versi = $this->bukaRkap();
        $akun = $this->token('MANAJER_KEBUN', [self::KP]);
        $path = "/api/v1/versi/{$versi}/unit/KP/impor";
        DB::table('rkap_unit')->where('rkap_versi_id', $versi)->where('unit_kode', 'KP')->update(['status_siap' => 'siap']);
        // X-07: Manajer Kebun lintas unit, jadi ia boleh mengimpor kebun lain; yang ditolak
        // adalah peran yang memang tidak berhak mengimpor.
        $this->unggah($this->token('KERANI', [self::KP]), $path, [])->assertForbidden();
        $this->app['auth']->forgetGuards();
        $akun = $this->token('MANAJER_KEBUN', [self::KP]);
        $this->unggah($akun, $path, [], 'ho')->assertUnprocessable();
        $this->unggah($akun, $path, [], 'biaya_umum')->assertForbidden();
        $batch = $this->unggah($akun, $path, ['subkategori_ref' => self::SUBKATEGORI])->assertAccepted()
            ->assertJsonPath('data.status', 'diunggah')->assertJsonMissingPath('data.berkas_s3_key')->json('data.id');
        $unduh = $this->getJson("/api/v1/impor/{$batch}", $akun)->assertOk()->json('data.url_unduh_sumber');
        $this->get($unduh, $akun)->assertOk()->assertDownload('RKAP-sumber-impor.xlsx');
        $this->getJson("/api/v1/impor/{$batch}/unduh", $akun)->assertForbidden();

        $sumber = DB::table('impor_batch')->find($batch);
        self::assertMatchesRegularExpression('/^[a-f0-9]{64}$/', $sumber->berkas_hash);
        Storage::disk()->assertExists($sumber->berkas_s3_key);
        self::assertSame('draf', DB::table('rkap_unit')->find($sumber->rkap_unit_id)->status_siap);
        Queue::assertPushed(ProsesImporExcel::class, fn (ProsesImporExcel $job): bool => $job->batchId === $batch);
        $this->postJson("/api/v1/impor/{$batch}/simpan", [], $akun)->assertUnprocessable()->assertJsonPath('error.code', 'ERR-IMP-00');

        $this->app['auth']->forgetGuards();
        // SRS-07: cakupan diuji dengan peran yang terikat unit (X-07).
        $luar = $this->token('ASISTEN_KEBUN', [self::BN]);
        $this->getJson("/api/v1/impor/{$batch}", $luar)->assertForbidden()->assertJsonPath('error.code', 'ERR-AUTH-03');
        $this->getJson($unduh, $luar)->assertForbidden();
        $this->app['auth']->forgetGuards();
        $pembaca = $this->token('KERANI', [self::KP]);
        $this->getJson("/api/v1/impor/{$batch}", $pembaca)->assertOk();
        $this->deleteJson("/api/v1/impor/{$batch}", [], $pembaca)->assertForbidden();
        DB::table('rkap_versi')->where('id', $versi)->update(['status' => 'diajukan']);
        $this->app['auth']->forgetGuards();
        $this->deleteJson("/api/v1/impor/{$batch}", [], $akun)->assertConflict()->assertJsonPath('error.code', 'ERR-RKP-01');
    }

    /**
     * S2-24, K-41 — unit ternak menerima templat Gaji & Biaya Umum; S2-23 menambahkan workbook
     * 2027 (lembar "Ternak" → TRN), dan templat baku Ternak (TRN) untuk impor per bagian. Templat teknis kebun lainnya tetap ditolak di unit ternak
     * (SRS-09): tm, tbm, bibitan, panen, angkutan hanya berlaku untuk unit kebun.
     */
    public function test_s2_24_s2_23_unit_ternak_menerima_biaya_umum_dan_workbook_2027(): void
    {
        Queue::fake([ProsesImporExcel::class]);
        $versi = $this->bukaRkap();
        $akun = $this->token('MANAJER_KEUANGAN', [self::KP]);
        $path = "/api/v1/versi/{$versi}/unit/KP-Ternak/impor";

        foreach (['tm', 'tbm', 'bibitan', 'panen', 'angkutan'] as $jenis) {
            $this->unggah($akun, $path, [], $jenis)->assertUnprocessable();
        }
        $this->unggah($akun, $path, [], 'biaya_umum')->assertAccepted()->assertJsonPath('data.unit_kode', 'KP-Ternak');
        $this->unggah($akun, $path, [], 'excel_kebun_2027')->assertAccepted()->assertJsonPath('data.unit_kode', 'KP-Ternak');
        $this->unggah($akun, $path, [], 'ternak')->assertAccepted()->assertJsonPath('data.unit_kode', 'KP-Ternak');
    }

    public function test_api_42_44_pemetaan_konfirmasi_dan_penggantian_baris_impor(): void
    {
        $versi = $this->bukaRkap();
        $akun = $this->token('MANAJER_KEUANGAN', []);
        $path = "/api/v1/versi/{$versi}/unit/KP/impor";
        $batch = $this->unggah($akun, $path, ['total' => 75])->assertAccepted()
            ->assertJsonPath('data.status', 'divalidasi')->assertJsonPath('data.baris.0.total_hitung', '100.00')->json('data');
        $id = $batch['id'];
        $baris = $batch['baris'][0]['id'];
        $blokir = collect($batch['temuan'])->firstWhere('kode', 'ERR-IMP-14')['id'];
        $this->postJson("/api/v1/impor/{$id}/simpan", [], $akun)->assertUnprocessable()->assertJsonPath('error.code', 'ERR-IMP-00');
        $this->postJson("/api/v1/impor/{$id}/konfirmasi", ['temuan_ids' => [$blokir]], $akun)->assertUnprocessable();
        $batch = $this->postJson("/api/v1/impor/{$id}/konfirmasi", ['pemetaan' => [
            ['impor_baris_id' => $baris, 'subkategori_ref' => self::SUBKATEGORI],
        ]], $akun)->assertOk()->assertJsonPath('data.baris.0.id', $baris)->json('data');
        $peringatan = collect($batch['temuan'])->firstWhere('kode', 'ERR-IMP-13')['id'];
        $this->postJson("/api/v1/impor/{$id}/simpan", [], $akun)->assertUnprocessable();
        $this->postJson("/api/v1/impor/{$id}/konfirmasi", ['temuan_ids' => [$peringatan]], $akun)
            ->assertOk()->assertJsonStructure(['data' => ['temuan' => [['dikonfirmasi_pada']]]]);
        $this->postJson("/api/v1/impor/{$id}/simpan", [], $akun)->assertOk()->assertJsonPath('data.status', 'disimpan');
        $this->assertDatabaseHas('baris_rincian', ['impor_baris_id' => $baris, 'total' => 100, 'sumber' => 'impor']);
        $rincian = DB::table('baris_rincian')->where('impor_baris_id', $baris)->value('id');
        $this->assertDatabaseHas('audit_log', ['objek_id' => $rincian, 'aksi' => 'buat_impor']);

        $batch2 = $this->unggah($akun, $path, ['subkategori_ref' => self::SUBKATEGORI, 'tarif' => 120])->assertAccepted()->json('data');
        $this->postJson("/api/v1/impor/{$batch2['id']}/simpan", [], $akun)->assertOk();
        $this->assertDatabaseMissing('baris_rincian', ['impor_baris_id' => $baris]);
        $this->assertDatabaseHas('audit_log', ['objek_id' => $rincian, 'aksi' => 'ganti_impor']);
        $this->assertDatabaseHas('baris_rincian', ['impor_baris_id' => $batch2['baris'][0]['id'], 'total' => 120]);
        $this->getJson($path, $akun)->assertOk()->assertJsonCount(2, 'data');
        $this->assertDatabaseHas('audit_log', ['objek_id' => $id, 'aksi' => 'simpan']);
    }

    public function test_batalkan_batch_tetap_menyimpan_sumber_dan_mengabaikan_job(): void
    {
        Queue::fake([ProsesImporExcel::class]);
        $versi = $this->bukaRkap();
        $akun = $this->token('MANAJER_KEUANGAN', []);
        $id = $this->unggah($akun, "/api/v1/versi/{$versi}/unit/KP/impor", [])->assertAccepted()->json('data.id');
        $this->deleteJson("/api/v1/impor/{$id}", [], $akun)->assertOk()->assertJsonPath('data.status', 'dibatalkan');
        app()->call([(new ProsesImporExcel($id)), 'handle']);
        $this->getJson("/api/v1/impor/{$id}", $akun)->assertOk()
            ->assertJsonPath('data.status', 'dibatalkan')->assertJsonCount(0, 'data.baris');
        Storage::disk()->assertExists(DB::table('impor_batch')->find($id)->berkas_s3_key);
    }

    public function test_srs29a_konfirmasi_penggantian_rkb_dan_produksi(): void
    {
        $versi = $this->bukaRkap();
        $akun = $this->token('MANAJER_KEBUN', [self::KP]);
        $path = "/api/v1/versi/{$versi}/unit/KP/impor";
        $unit = DB::table('rkap_unit')->where('rkap_versi_id', $versi)->where('unit_ref', self::KP)->value('id');
        $kolom = fn () => KonteksRkap::kolom(self::KP);
        $kegiatan = $kolom();
        DB::table('kegiatan')->insert([...$kegiatan, 'kode' => 'TM-UJI', 'nama' => 'Uji', 'pusat_biaya_kode' => 'TM', 'satuan_basis' => 'HA']);
        foreach (['B1', 'B2'] as $blok) {
            DB::table('areal_statemen')->insert([...$kolom(), 'unit_ref' => self::KP, 'tahun_anggaran_id' => DB::table('tahun_anggaran')->where('tahun', 2027)->value('id'),
                'blok_ref' => $blok, 'blok_kode' => $blok, 'fase' => 'TM', 'luas_ha' => 1, 'pokok' => 10, 'snapshot_pada' => now()]);
            DB::table('rkb')->insert([...$kolom(), 'rkap_unit_id' => $unit, 'kegiatan_id' => $kegiatan['id'], 'blok_ref' => $blok, 'bulan' => 6, 'volume' => 2]);
        }
        $this->unggah($akun, $path, ['luas_ha' => 99, 'blok_kode' => 'B1'], 'areal')->assertAccepted()
            ->assertJsonPath('data.baris.0.hasil_pemetaan.jenis', 'referensi');
        $this->assertDatabaseHas('areal_statemen', ['blok_ref' => 'B1', 'luas_ha' => 1]);
        $histori = $this->unggah($akun, $path, ['tahun' => 2026, 'bulan' => 2, 'kg' => 5], 'produksi')->assertAccepted()->json('data.id');
        $this->postJson("/api/v1/impor/{$histori}/simpan", [], $akun)->assertOk();
        $this->assertDatabaseHas('produksi_histori', ['unit_ref' => self::KP, 'kg' => 5, 'sumber' => 'impor_excel']);
        foreach ([
            'rkb' => [['kegiatan_kode' => 'TM-UJI', 'blok_kode' => 'B1', 'bulan' => 2, 'volume' => 15]],
            'produksi' => array_map(fn ($b) => ['tahun' => 2027, 'bulan' => $b, 'target_kg_ha' => 500,
                'bjr' => 10, 'sebaran_persen' => $b === 1 ? 100 : 0], range(1, 12)),
        ] as $jenis => $rows) {
            $batch = $this->unggah($akun, $path, $rows, $jenis)->assertAccepted()->json('data');
            $id = $batch['id'];
            $this->postJson("/api/v1/impor/{$id}/simpan", [], $akun)->assertUnprocessable();
            $this->postJson("/api/v1/impor/{$id}/konfirmasi", ['temuan_ids' => array_column($batch['temuan'], 'id')], $akun)->assertOk();
            $this->postJson("/api/v1/impor/{$id}/simpan", [], $akun)->assertOk();
        }
        $this->assertDatabaseHas('rkb', ['blok_ref' => 'B1', 'bulan' => 2, 'volume' => 15]);
        $this->assertDatabaseMissing('rkb', ['blok_ref' => 'B1', 'bulan' => 6]);
        $this->assertDatabaseHas('rkb', ['blok_ref' => 'B2', 'bulan' => 6]);
        $this->assertDatabaseHas('produksi_rencana', ['rkap_unit_id' => $unit, 'bulan' => 1, 'kg' => 1000]);
    }

    /**
     * S2-21, FR-IMP-01..03, FR-RKP-01, SRS-09 — status tiap pusat biaya unit: belum ada data,
     * diimpor (berkas & tanggal), diisi lewat form, atau batch yang belum disimpan.
     */
    public function test_s2_21_status_impor_per_pusat_biaya_unit(): void
    {
        $versi = $this->bukaRkap();
        $akun = $this->token('MANAJER_KEUANGAN', []);
        $path = "/api/v1/versi/{$versi}/unit/KP/impor";
        $status = fn (): array => collect($this->getJson("{$path}/status", $akun)->assertOk()->json('data.pusat_biaya'))
            ->pluck('status', 'kode')->all();

        // Awalnya seluruh pusat biaya unit (SRS-09) belum ada datanya.
        $awal = $status();
        self::assertSame(['TM', 'TBM1', 'TBM2', 'TBM3', 'BIB', 'PNN', 'ANG', 'TRK', 'GSK', 'BUM', 'PDL', 'INN'],
            array_keys($awal), 'pusat biaya kebun menurut SRS-09');
        self::assertSame(['kosong'], array_values(array_unique($awal)));

        // Batch yang berhenti di pratinjau menandai pusat biaya yang disentuhnya.
        $batch = $this->unggah($akun, $path, ['subkategori_ref' => self::SUBKATEGORI, 'total' => 100])
            ->assertAccepted()->json('data');
        self::assertSame('batch_tertunda', $status()['TM']);
        $this->getJson("/api/v1/versi/{$versi}/unit/KP/pohon", $akun)->assertOk()
            ->assertJsonPath('data.batch_tertunda', 1);

        // Sesudah disimpan: diimpor, berikut berkas dan tanggalnya.
        $this->postJson("/api/v1/impor/{$batch['id']}/simpan", [], $akun)->assertOk();
        $hasil = $this->getJson("{$path}/status", $akun)->assertOk()->json('data');
        $tm = collect($hasil['pusat_biaya'])->firstWhere('kode', 'TM');
        self::assertSame('diimpor', $tm['status']);
        self::assertSame(1, $tm['baris_impor']);
        self::assertSame('uji.xlsx', $tm['impor']['nama_berkas']);
        self::assertNotNull($tm['impor']['pada']);
        self::assertSame([], $hasil['batch_tertunda']);
        $this->getJson("/api/v1/versi/{$versi}/unit/KP/pohon", $akun)->assertOk()
            ->assertJsonPath('data.batch_tertunda', 0);

        // Baris yang diisi lewat form dibedakan dari baris hasil impor.
        $kelompok = DB::table('kelompok_kegiatan as g')->join('pusat_biaya as p', 'p.id', '=', 'g.pusat_biaya_id')
            ->join('rkap_unit as u', 'u.id', '=', 'p.rkap_unit_id')->where('u.rkap_versi_id', $versi)
            ->where('u.unit_kode', 'KP')->where('p.kode', 'PNN')->value('g.id');
        $this->postJson("/api/v1/kelompok/{$kelompok}/baris", [
            'uraian' => 'Upah panen', 'satuan_kode' => 'HA', 'sumber_volume' => 'manual', 'metode_fasing' => 'rata',
            'volume' => 1, 'tarif' => 500, 'tarif_ditimpa' => true, 'alasan_tarif' => 'Uji',
        ], $akun)->assertCreated();
        self::assertSame('form', $status()['PNN']);
    }

    private function bukaRkap(): string
    {
        $finance = $this->token('MANAJER_KEUANGAN', []);
        $versi = $this->postJson('/api/v1/tahun', ['tahun' => 2027], $finance)->assertCreated()->json('data.versi.id');
        $this->app['auth']->forgetGuards();
        $this->postJson('/api/v1/satuan', ['kode' => 'HA', 'nama' => 'Hektare', 'sinonim' => []], $this->token('ADMIN', []))->assertCreated();
        $this->app['auth']->forgetGuards();

        return $versi;
    }

    private function token(string $peran, array $unit): array
    {
        $sesi = PenggunaSesi::create([
            'pdo_user_id' => Str::uuid(), 'nama' => 'Penguji', 'email' => 'penguji@rkap.test',
            'peran' => $peran, 'unit_refs' => $unit, 'diperbarui_pada' => now(),
        ]);

        return ['Authorization' => 'Bearer '.$sesi->createToken(Otentikasi::namaToken(), expiresAt: now()->addHour())->plainTextToken];
    }

    private function unggah(array $akun, string $path, array $data, string $jenis = 'tm'): TestResponse
    {
        $rows = $data !== [] && array_is_list($data) ? $data : [$data];
        $kolom = ParserExcel::KOLOM[$jenis] ?? ParserExcel::KOLOM['tm'];
        $buku = new Spreadsheet;
        $buku->getActiveSheet()->fromArray([$kolom]);
        foreach ($rows as $i => $row) {
            $row += ['kelompok' => 'Perawatan', 'uraian' => 'Babat', 'satuan' => 'ha', 'volume' => 1, 'tarif' => 100];
            $buku->getActiveSheet()->fromArray([array_map(fn ($k) => $row[$k] ?? null, $kolom)], null, 'A'.($i + 2), true);
        }
        $file = tempnam(sys_get_temp_dir(), 'rkap-uji-');
        try {
            (new Xlsx($buku))->save($file);

            return $this->post($path, [
                'jenis_templat' => $jenis,
                'berkas' => new UploadedFile($file, 'uji.xlsx', test: true),
            ], $akun + ['Accept' => 'application/json']);
        } finally {
            unlink($file);
            $buku->disconnectWorksheets();
        }
    }
}
