<?php

namespace Tests\Feature;

use App\Auth\Otentikasi;
use App\Jobs\BuatEksporLaporan;
use App\Models\PenggunaSesi;
use App\Services\EksporLaporan;
use App\Services\KonteksRkap;
use App\Services\PaguRkap;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Reader\Xlsx;
use Tests\TestCase;

// API-65, JOB-04, SRS-07/32, BR-HO-01.
final class EksporLaporanTest extends TestCase
{
    use RefreshDatabase;

    protected function beforeRefreshingDatabase(): void
    {
        $this->withoutMockingConsoleOutput();
    }

    public function test_api65_antrian_berkas_privat_dan_tautan_terbatas_pemilik_dan_waktu(): void
    {
        config(['auth.driver' => 'fake', 'rkap_auth.driver' => 'fake', 'mcp.fake' => true]);
        Storage::fake();
        Bus::fake([BuatEksporLaporan::class]);
        $pemilik = $this->token('MANAJER_KEUANGAN');
        $orangLain = $this->token('MANAJER_KEUANGAN');
        $versi = $this->postJson('/api/v1/tahun', ['tahun' => 2027], $pemilik)->assertCreated()->json('data.versi.id');
        $param = ['laporan' => 'rkap-unit', 'parameter' => ['tahun' => 2027, 'versi' => $versi, 'unit' => 'KP'], 'format' => 'xlsx'];
        $terbatas = $this->token('ASISTEN_KEBUN', [Str::uuid()->toString()]);
        $this->app['auth']->forgetGuards();
        $this->postJson('/api/v1/ekspor', $param, $terbatas)->assertForbidden();

        $this->app['auth']->forgetGuards();
        $id = $this->postJson('/api/v1/ekspor', $param, $pemilik)->assertAccepted()->assertJsonPath('data.status', 'antre')->json('data.id');
        Bus::assertDispatched(BuatEksporLaporan::class, fn ($job) => $job->id === $id);
        $rkapUnit = DB::table('rkap_unit')->where('rkap_versi_id', $versi)->where('unit_kode', 'KP')->value('id');
        $pusatBiaya = DB::table('pusat_biaya')->where('rkap_unit_id', $rkapUnit)->where('kode', 'TM')->value('id');
        $kelompok = DB::table('kelompok_kegiatan')->where('pusat_biaya_id', $pusatBiaya)->value('id');
        DB::table('baris_rincian')->insert(['id' => Str::uuid(), 'kelompok_id' => $kelompok, 'uraian' => '=2+3',
            'jenis' => 'hitung', 'total' => 250, 'metode_fasing' => 'rata']);
        app(EksporLaporan::class)->proses($id);
        Storage::assertExists("ekspor/$id.xlsx");
        self::assertSame('private', Storage::getVisibility("ekspor/$id.xlsx"));
        $buku = (new Xlsx)->load(Storage::path("ekspor/$id.xlsx"));
        self::assertSame(['Ringkasan', 'Areal Statemen', 'Produksi', 'Pemel. TM', 'Panen', 'Angkutan', 'HPP', 'RKB', 'Biaya Umum'],
            array_slice($buku->getSheetNames(), 0, 9));
        self::assertSame(DataType::TYPE_STRING, $buku->getSheetByName('Pemel. TM')->getCell('A3')->getDataType());
        self::assertSame('  =2+3', $buku->getSheetByName('Pemel. TM')->getCell('A3')->getValue());
        self::assertEquals(250, $buku->getSheetByName('Ringkasan')->getCell('E2')->getValue());
        $buku->disconnectWorksheets();

        $url = $this->getJson("/api/v1/ekspor/$id", $pemilik)->assertOk()->assertJsonPath('data.status', 'selesai')->json('data.url_unduh');
        $this->get($url, $pemilik)->assertOk()->assertDownload('RKAP-rkap-unit.xlsx');
        $this->get($url.'&tambahan=1', $pemilik)->assertForbidden();
        $this->app['auth']->forgetGuards();
        $this->getJson("/api/v1/ekspor/$id", $orangLain)->assertNotFound();
        $this->get($url, $orangLain)->assertNotFound();
        DB::table('ekspor_laporan')->where('id', $id)->update(['kedaluwarsa_pada' => now()->subSecond()]);
        $this->app['auth']->forgetGuards();
        $this->getJson("/api/v1/ekspor/$id", $pemilik)->assertOk()->assertJsonPath('data.url_unduh', null);
        $this->get($url, $pemilik)->assertNotFound();
    }

    public function test_api65_pdf_head_office_tidak_memuat_lembar_pendapatan_atau_produksi(): void
    {
        config(['rkap_auth.driver' => 'fake', 'mcp.fake' => true]);
        Storage::fake();
        $pemilik = $this->token('MANAJER_KEUANGAN');
        $versi = $this->postJson('/api/v1/tahun', ['tahun' => 2027], $pemilik)->assertCreated()->json('data.versi.id');
        $res = $this->postJson('/api/v1/ekspor', [
            'laporan' => 'rkap-unit', 'parameter' => ['tahun' => 2027, 'unit' => 'HO', 'versi' => $versi], 'format' => 'pdf',
        ], $pemilik)->assertAccepted()->assertJsonPath('data.status', 'selesai');
        $id = $res->json('data.id');
        $pdf = Storage::get("ekspor/$id.pdf");
        self::assertStringStartsWith('%PDF-', $pdf);
        $this->get($res->json('data.url_unduh'), $pemilik)->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->postJson('/api/v1/ekspor', ['laporan' => 'arus-kas', 'format' => 'xlsx',
            'parameter' => ['tahun' => 2027, 'unit' => 'KP', 'bulan_sd' => 13]], $pemilik)->assertUnprocessable();
        DB::table('rkap_versi')->where('id', $versi)->update(['status' => 'disahkan']);
        $arus = $this->postJson('/api/v1/ekspor', ['laporan' => 'arus-kas', 'format' => 'xlsx',
            'parameter' => ['tahun' => 2027, 'filter' => 'ho', 'bulan_sd' => 2]], $pemilik)->assertAccepted();
        $idArus = $arus->assertJsonPath('data.status', 'selesai')->json('data.id');
        $lembar = (new Xlsx)->load(Storage::path("ekspor/$idArus.xlsx"));
        $namaBaris = array_column($lembar->getSheetByName('Arus Kas')->toArray(), 0);
        self::assertContains('Total biaya', $namaBaris);
        self::assertNotContains('Produksi TBS', $namaBaris);
        self::assertNotContains('Posisi cash', $namaBaris);
        $lembar->disconnectWorksheets();
    }

    public function test_srs51_total_layar_ekspor_dan_pagu_sama(): void
    {
        config(['mcp.fake' => true, 'layanan_rkap.token' => 'internal-uji']);
        Storage::fake();
        $akun = $this->token('MANAJER_KEUANGAN');
        $versi = $this->postJson('/api/v1/tahun', ['tahun' => 2027], $akun)->assertCreated()->json('data.versi.id');
        $id = DB::table('rkap_unit')->where('rkap_versi_id', $versi)->where('unit_kode', 'KP')->value('id');
        $pusat = DB::table('pusat_biaya')->where('rkap_unit_id', $id)->where('kode', 'TM')->value('id');
        $kelompok = DB::table('kelompok_kegiatan')->where('pusat_biaya_id', $pusat)->value('id');
        $oleh = (string) Str::uuid();
        $baris = KonteksRkap::kolom($oleh);
        DB::table('baris_rincian')->insert([...$baris, 'kelompok_id' => $kelompok, 'uraian' => 'Baris uji',
            'total' => 120, 'metode_fasing' => 'rata', 'subkategori_ref' => '00000000-0000-4000-8000-000000000100']);
        foreach (range(1, 12) as $bulan) {
            DB::table('baris_bulan')->insert([...KonteksRkap::kolom($oleh), 'baris_id' => $baris['id'], 'bulan' => $bulan, 'nilai' => 10]);
        }
        DB::transaction(function () use ($versi, $oleh): void {
            DB::table('rkap_versi')->where('id', $versi)->update(['status' => 'disahkan', 'disahkan_pada' => now()]);
            app(PaguRkap::class)->materialisasi((object) ['id' => $versi], $oleh);
        });
        $total = $this->getJson('/api/v1/laporan/dasbor?tahun=2027', $akun)->assertOk()->json('data.total.biaya');
        $pagu = $this->getJson('/api/v1/internal/pagu?year=2027&unit=KP', ['Authorization' => 'Bearer internal-uji'])
            ->assertOk()->json('data.baris.0.pagu_setahun');
        $idEkspor = $this->postJson('/api/v1/ekspor', ['laporan' => 'rkap-unit', 'format' => 'xlsx',
            'parameter' => ['tahun' => 2027, 'unit' => 'KP']], $akun)->assertAccepted()
            ->assertJsonPath('data.status', 'selesai')->json('data.id');
        $xlsx = (new Xlsx)->load(Storage::path("ekspor/$idEkspor.xlsx"));
        $biaya = $xlsx->getSheetByName('Ringkasan')->getCell('E2')->getValue();
        $xlsx->disconnectWorksheets();
        self::assertEquals(120, $total);
        self::assertEquals($total, $biaya);
        self::assertEquals($total, $pagu);
    }

    private function token(string $peran, array $unitRefs = []): array
    {
        $sesi = PenggunaSesi::create(['pdo_user_id' => Str::uuid(), 'nama' => 'Penguji',
            'email' => 'penguji@rkap.test', 'peran' => $peran, 'unit_refs' => $unitRefs, 'diperbarui_pada' => now()]);

        return ['Authorization' => 'Bearer '.$sesi->createToken(Otentikasi::namaToken(), expiresAt: now()->addHour())->plainTextToken];
    }
}
