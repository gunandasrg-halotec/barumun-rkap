<?php

namespace Tests\Feature;

use App\Domain\Hitung\MesinAnggaran;
use App\Jobs\KirimNotifikasiPersetujuan;
use App\Services\KonteksRkap;
use App\Services\PaguRkap;
use App\Services\PenyusunanRkap;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Tests\TestCase;

// CALC-08, RKT-01..04, SRS-22/24/26, JOB-05.
final class PublikasiRkapTest extends TestCase
{
    use RefreshDatabase;

    private const KP = '00000000-0000-4000-8000-000000000001';

    private const PENGENDALI = '00000000-0000-4000-8000-000000000005';

    private const SUB = '00000000-0000-4000-8000-000000000100';

    protected function beforeRefreshingDatabase(): void
    {
        $this->withoutMockingConsoleOutput();
    }

    public function test_rkt_hanya_memakai_versi_berlaku_dan_proyek_memakai_unit_pengendali(): void
    {
        config(['mcp.fake' => true, 'layanan_rkap.token' => 'token-internal-uji']);
        $oleh = (string) Str::uuid();
        $w = ['Authorization' => 'Bearer token-internal-uji'];
        $path = '/api/v1/internal/';
        $this->getJson($path.'pagu?year=2027&unit=KP')->assertUnauthorized();
        $this->getJson($path.'pagu?year=2027&unit=KP', $w + ['Origin' => 'https://example.test'])->assertForbidden();
        $this->getJson($path.'pagu?year=2027&unit=KP&month=0', $w)->assertUnprocessable();
        $this->getJson($path.'pagu?year=2027&unit=KP', $w)->assertOk()->assertExactJson(['success' => true, 'data' => ['versi' => null], 'message' => null]);

        [$tahun, $lama] = $this->buatVersi($oleh);
        $unit = PenyusunanRkap::buatUnit($lama, self::KP, 'KP', 'KP', 'kebun', $oleh);
        $this->biaya($oleh, $unit, 130);
        DB::table('produksi_rencana')->insert([...KonteksRkap::kolom($oleh), 'rkap_unit_id' => $unit,
            'bulan' => 1, 'kg' => 500, 'hari_panen' => 25, 'tandan' => 25, 'bjr' => 20, 'luas_tm' => 1,
            'target_kg_ha' => 500, 'sebaran_persen' => 100]);
        $unitProyek = PenyusunanRkap::buatUnit($lama, self::KP, 'RPL-27', 'KP', 'proyek', $oleh);
        $proyek = KonteksRkap::kolom($oleh);
        DB::table('proyek_tanam_ulang')->insert([...$proyek, 'rkap_versi_id' => $lama, 'rkap_unit_id' => $unitProyek,
            'nama' => 'Tanam ulang uji', 'unit_induk_ref' => self::KP, 'unit_pdo_pengendali_ref' => self::PENGENDALI,
            'blok_refs' => '[]', 'luas_ha' => 1]);
        $g = KonteksRkap::kolom($oleh);
        DB::table('wbd_kelompok')->insert([...$g, 'proyek_id' => $proyek['id'], 'kode' => 'I', 'nama' => 'Persiapan',
            'urutan' => 1, 'sumber' => 'baru']);
        DB::table('wbd_item')->insert([...KonteksRkap::kolom($oleh), 'wbd_kelompok_id' => $g['id'], 'kode' => 'I.1',
            'uraian' => 'Persiapan', 'satuan' => 'ha', 'volume' => 1, 'tarif' => 50, 'biaya' => 50,
            'subkategori_ref' => self::SUB, 'rencana_mulai' => '2027-03-01']);

        app(PaguRkap::class)->materialisasi((object) ['id' => $lama], $oleh);
        $this->getJson($path.'pagu?year=2027&unit=KP', $w)->assertJsonPath('data.versi', null);
        DB::table('rkap_versi')->where('id', $lama)->update(['status' => 'disahkan', 'disahkan_pada' => now()]);
        $this->getJson($path.'pagu?year=2027&unit=KP&month=2&subcategories[]='.self::SUB, $w)
            ->assertOk()->assertJsonPath('data.baris.0.pagu_sd_bulan', 22)->assertJsonPath('data.baris.0.pagu_setahun', 130);
        $this->getJson($path.'pagu?year=2027&unit=SS-RPL&month=3', $w)->assertOk()
            ->assertJsonPath('data.baris.0.pagu_sd_bulan', 50)->assertJsonPath('data.baris.0.bulan.0', 0);
        $this->getJson($path.'target-produksi?year=2027&unit='.self::KP, $w)->assertOk()
            ->assertJsonPath('data.kg_setahun', 500)->assertJsonPath('data.unit', 'KP');
        $this->getJson($path.'wbd?project='.$proyek['id'], $w)->assertOk()
            ->assertJsonPath('data.kelompok.0.item.0.kode', 'I.1')->assertJsonPath('data.total', '50.00');

        $baru = KonteksRkap::kolom($oleh);
        DB::table('rkap_versi')->insert([...$baru, 'tahun_anggaran_id' => $tahun, 'kode' => 'R1', 'status' => 'draf']);
        $draftUnit = PenyusunanRkap::buatUnit($baru['id'], self::KP, 'KP', 'KP', 'kebun', $oleh);
        $this->biaya($oleh, $draftUnit, 18);
        app(PaguRkap::class)->materialisasi((object) ['id' => $baru['id']], $oleh);
        $this->getJson($path.'versi?year=2027', $w)->assertOk()->assertJsonCount(1, 'data');
        DB::table('rkap_versi')->where('id', $lama)->update(['status' => 'diarsipkan']);
        DB::table('rkap_versi')->where('id', $baru['id'])->update(['status' => 'disahkan', 'disahkan_pada' => now()]);
        $this->getJson($path.'pagu?year=2027&unit=KP', $w)->assertOk()
            ->assertJsonPath('data.versi.kode', 'R1')->assertJsonPath('data.baris.0.pagu_setahun', 18);
        $this->getJson($path.'wbd?project='.$proyek['id'].'&version='.$lama, $w)->assertOk()
            ->assertJsonPath('data.kelompok.0.item.0.kode', 'I.1');
    }

    public function test_job05_mencatat_kegagalan_dan_mengulang_tanpa_mengirim_dua_kali(): void
    {
        [, $id] = $this->buatVersi((string) Str::uuid());
        config(['layanan_rkap.whatsapp' => ['url' => 'https://wa.test/', 'username' => 'uji', 'password' => 'uji',
            'device_id' => 'dev', 'manajer_keuangan' => '081234567890']]);
        Http::fake(['https://wa.test/send/message' => Http::sequence()->pushStatus(503)->pushStatus(200)]);
        KirimNotifikasiPersetujuan::catat($id, 'disahkan');
        $row = DB::table('notifikasi_persetujuan')->first();
        $job = new KirimNotifikasiPersetujuan($row->id);
        $job->handle();
        $job->handle();
        $this->assertDatabaseHas('notifikasi_persetujuan', ['id' => $row->id, 'percobaan' => 1, 'terkirim_pada' => null]);
        $this->travel(5)->minutes();
        $job->handle();
        $job->handle();
        $this->assertDatabaseHas('notifikasi_persetujuan', ['id' => $row->id, 'percobaan' => 2, 'galat' => null]);
        Http::assertSentCount(2);
        Http::assertSent(fn ($r) => $r->hasHeader('X-Device-Id', 'dev')
            && $r['phone'] === '6281234567890' && str_contains($r['message'], 'berlaku'));
    }

    private function buatVersi(string $oleh): array
    {
        $tahun = KonteksRkap::kolom($oleh);
        DB::table('tahun_anggaran')->insert([...$tahun, 'tahun' => 2027, 'status' => 'dibuka', 'dibuka_pada' => now()]);
        $versi = KonteksRkap::kolom($oleh);
        DB::table('rkap_versi')->insert([...$versi, 'tahun_anggaran_id' => $tahun['id'], 'kode' => 'v0', 'status' => 'draf']);

        return [$tahun['id'], $versi['id']];
    }

    private function biaya(string $oleh, string $unit, int $nominal): void
    {
        $pusat = DB::table('pusat_biaya')->where('rkap_unit_id', $unit)->where('kode', 'TM')->value('id');
        $g = DB::table('kelompok_kegiatan')->where('pusat_biaya_id', $pusat)->value('id');
        $b = KonteksRkap::kolom($oleh);
        DB::table('baris_rincian')->insert([...$b, 'kelompok_id' => $g, 'uraian' => 'Biaya uji', 'total' => $nominal,
            'metode_fasing' => 'rata', 'subkategori_ref' => self::SUB, 'subkategori_nama' => 'TANAMAN MENGHASILKAN']);
        foreach (MesinAnggaran::fasing($nominal, 'rata') as $i => $nilai) {
            DB::table('baris_bulan')->insert([...KonteksRkap::kolom($oleh), 'baris_id' => $b['id'], 'bulan' => $i + 1, 'nilai' => $nilai]);
        }
    }
}
