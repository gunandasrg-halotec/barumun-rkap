<?php

namespace Tests\Feature;

use App\Auth\Otentikasi;
use App\Models\PenggunaSesi;
use App\Services\KonteksRkap;
use App\Services\PaguRkap;
use App\Services\PenyusunanRkap;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

// API-60..64, SRS-30/31, BR-HO-01.
final class LaporanRkapTest extends TestCase
{
    use RefreshDatabase;

    private const KP = '00000000-0000-4000-8000-000000000001';

    private const BN = '00000000-0000-4000-8000-000000000002';

    private const SUB = '00000000-0000-4000-8000-000000000100';

    protected function beforeRefreshingDatabase(): void
    {
        $this->withoutMockingConsoleOutput();
    }

    public function test_laporan_berlaku_cakupan_unit_dan_ho_hanya_biaya(): void
    {
        config(['mcp.fake' => true, 'rkap_auth.driver' => 'fake']);
        $this->travelTo(now()->setDate(2026, 11, 27));
        $oleh = (string) Str::uuid();
        $tahun = KonteksRkap::kolom($oleh);
        DB::table('tahun_anggaran')->insert([...$tahun, 'tahun' => 2026, 'status' => 'dibuka', 'dibuka_pada' => now()]);
        $v = KonteksRkap::kolom($oleh);
        DB::table('rkap_versi')->insert([...$v, 'tahun_anggaran_id' => $tahun['id'], 'kode' => 'v0', 'status' => 'disahkan', 'disahkan_pada' => now()]);
        $kp = PenyusunanRkap::buatUnit($v['id'], self::KP, 'KP', 'KP', 'kebun', $oleh);
        PenyusunanRkap::buatUnit($v['id'], self::BN, 'BN', 'BN', 'kebun', $oleh);
        PenyusunanRkap::buatUnit($v['id'], '00000000-0000-4000-8000-000000000006', 'HO', 'HO', 'ho', $oleh);
        $g = DB::table('kelompok_kegiatan as g')->join('pusat_biaya as p', 'p.id', '=', 'g.pusat_biaya_id')
            ->where('p.rkap_unit_id', $kp)->where('p.kode', 'TM')->value('g.id');
        $b = KonteksRkap::kolom($oleh);
        DB::table('baris_rincian')->insert([...$b, 'kelompok_id' => $g, 'uraian' => 'Biaya uji', 'total' => 60000,
            'metode_fasing' => 'rata', 'subkategori_ref' => self::SUB, 'subkategori_nama' => 'TANAMAN MENGHASILKAN']);
        foreach (range(1, 12) as $m) {
            DB::table('baris_bulan')->insert([...KonteksRkap::kolom($oleh), 'baris_id' => $b['id'], 'bulan' => $m, 'nilai' => 5000]);
        }
        app(PaguRkap::class)->materialisasi((object) ['id' => $v['id']], $oleh);

        $headers = $this->token('MANAJER_KEUANGAN');
        $this->getJson('/api/v1/laporan/dasbor?tahun=2026', $headers)->assertOk()->assertJsonCount(3, 'data.unit');
        $this->getJson('/api/v1/laporan/dasbor?tahun=2025', $headers)->assertJsonPath('data.versi', null);
        $this->getJson('/api/v1/laporan/arus-kas?tahun=2026&filter=ho&bulan_sd=2', $headers)->assertOk()
            ->assertJsonPath('data.anggaran_kosong', true)->assertJsonCount(1, 'data.bagian')
            ->assertJsonPath('data.bagian.0.kode', 'biaya')->assertJsonPath('data.kartu.0.realisasi', null);
        $this->getJson('/api/v1/laporan/arus-kas?tahun=2026&filter=kebun:KP&bulan_sd=2', $headers)->assertOk()
            ->assertJsonPath('data.kartu.1.anggaran', '10000')->assertJsonPath('data.kartu.1.realisasi', '61000')
            ->assertJsonPath('data.kartu.1.selisih', '51000')->assertJsonPath('data.kartu.2.realisasi', null)
            ->assertJsonPath('data.pendapatan_mekari_status', 'belum dipetakan');
        $this->getJson('/api/v1/laporan/produksi?tahun=2026&unit=KP', $headers)->assertOk()->assertJsonCount(12, 'data.bulan')
            ->assertJsonPath('data.bulan.0.realisasi', null);
        $this->getJson('/api/v1/laporan/konsolidasi?tahun=2026&tingkat=subkategori', $headers)->assertOk()
            ->assertJsonPath('data.baris.0.total', '60000');

        $this->app['auth']->forgetGuards();
        // SRS-07: cakupan diuji dengan peran yang terikat unit (X-07).
        $scoped = $this->token('ASISTEN_KEBUN', [self::KP]);
        $this->getJson('/api/v1/laporan/serapan?tahun=2026&bulan_sd=2', $scoped)->assertOk()->assertJsonCount(1, 'data.baris')
            ->assertJsonPath('data.baris.0.total.anggaran', '10000')->assertJsonPath('data.baris.0.total.realisasi', '61000')
            ->assertJsonPath('data.baris.0.bulan.2.realisasi', null);
        $this->getJson('/api/v1/laporan/arus-kas?tahun=2026&filter=unit:KP&bulan_sd=2', $scoped)->assertOk()->assertJsonPath('data.kartu.1.anggaran', '10000');
        $this->getJson('/api/v1/laporan/arus-kas?tahun=2026&filter=unit:BN', $scoped)->assertNotFound();
        $this->getJson('/api/v1/laporan/serapan?tahun=2026&unit=BN', $scoped)->assertNotFound();
    }

    public function test_api60_draf_hanya_untuk_penyusun_dan_penyetuju(): void
    {
        $t = KonteksRkap::kolom();
        DB::table('tahun_anggaran')->insert([...$t, 'tahun' => 2031, 'status' => 'dibuka', 'dibuka_pada' => now()]);
        DB::table('rkap_versi')->insert([...KonteksRkap::kolom(), 'tahun_anggaran_id' => $t['id'], 'kode' => 'v0', 'status' => 'draf']);
        foreach (['MANAJER_KEBUN', 'DIREKTUR_OPERASIONAL', 'STAFF_KEUANGAN', 'ADMIN'] as $peran) {
            $this->app['auth']->forgetGuards();
            $res = $this->getJson('/api/v1/laporan/dasbor?tahun=2031', $this->token($peran))->assertOk();
            if (in_array($peran, ['ADMIN', 'STAFF_KEUANGAN'], true)) {
                $res->assertJsonPath('data.versi', null)->assertJsonStructure(['data' => ['keterangan']]);
            } else {
                $res->assertJsonPath('data.label_versi', 'Draf — belum disahkan')->assertJsonPath('data.versi.kode', 'v0');
            }
        }
    }

    private function token(string $peran, array $unit = []): array
    {
        $id = (string) Str::uuid();
        $u = PenggunaSesi::create(['pdo_user_id' => $id, 'email' => "$id@rkap.test", 'nama' => $peran,
            'peran' => $peran, 'unit_refs' => $unit, 'diperbarui_pada' => now()]);

        return ['Authorization' => 'Bearer '.$u->createToken(Otentikasi::namaToken(), ['*'], now()->addHour())->plainTextToken];
    }
}
