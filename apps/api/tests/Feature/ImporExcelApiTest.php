<?php

namespace Tests\Feature;

use App\Auth\Otentikasi;
use App\Jobs\ProsesImporExcel;
use App\Models\PenggunaSesi;
use App\Services\Impor\ParserExcel;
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
        $this->unggah($akun, "/api/v1/versi/{$versi}/unit/BN/impor", [])->assertForbidden();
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
        $luar = $this->token('MANAJER_KEBUN', [self::BN]);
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
        $row = [...['kelompok' => 'Perawatan', 'uraian' => 'Babat', 'satuan' => 'ha', 'volume' => 1, 'tarif' => 100], ...$data];
        $kolom = ParserExcel::KOLOM['tm'];
        $buku = new Spreadsheet;
        $buku->getActiveSheet()->fromArray([$kolom, array_map(fn ($k) => $row[$k] ?? null, $kolom)]);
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
