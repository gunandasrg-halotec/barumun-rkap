<?php

namespace Tests\Feature;

use App\Auth\Otentikasi;
use App\Models\PenggunaSesi;
use App\Services\KonteksRkap;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

// API-50..53, BR-APR-01..05, SRS-25, ENT-27.
final class PersetujuanRkapTest extends TestCase
{
    use RefreshDatabase;

    protected function beforeRefreshingDatabase(): void
    {
        $this->withoutMockingConsoleOutput();
    }

    public function test_api50_mengunci_versi_hanya_jika_unit_fasing_dan_harga_siap(): void
    {
        Bus::fake();
        [$v, $keu] = $this->buka();
        $url = '/api/v1/versi/'.$v.'/ajukan';
        $this->postJson($url, [], $keu)->assertUnprocessable()->assertJsonPath('error.code', 'ERR-APR-01');
        DB::table('rkap_unit')->where('rkap_versi_id', $v)->update(['status_siap' => 'siap']);
        $u = DB::table('rkap_unit')->where('rkap_versi_id', $v)->where('unit_kode', 'KP')->first();
        $p = DB::table('pusat_biaya')->where('rkap_unit_id', $u->id)->where('kode', 'TM')->value('id');
        $g = DB::table('kelompok_kegiatan')->where('pusat_biaya_id', $p)->value('id');
        $b = KonteksRkap::kolom();
        DB::table('baris_rincian')->insert([...$b, 'kelompok_id' => $g, 'uraian' => 'Biaya', 'total' => 23,
            'metode_fasing' => 'rata']);
        foreach (range(1, 12) as $bulan) {
            DB::table('baris_bulan')->insert([...KonteksRkap::kolom(), 'baris_id' => $b['id'], 'bulan' => $bulan, 'nilai' => 2]);
        }
        $this->postJson($url, [], $keu)->assertUnprocessable()->assertJsonPath('error.details.fasing_tidak_valid', ['KP']);
        DB::table('baris_bulan')->where('baris_id', $b['id'])->where('bulan', 12)->update(['nilai' => 1]);
        DB::table('produksi_rencana')->insert([...KonteksRkap::kolom(), 'rkap_unit_id' => $u->id, 'bulan' => 1,
            'sebaran_persen' => 100, 'target_kg_ha' => 100, 'bjr' => 2, 'luas_tm' => 1, 'tandan' => 50, 'kg' => 100, 'hari_panen' => 25]);
        $this->postJson($url, [], $keu)->assertUnprocessable()->assertJsonPath('error.code', 'ERR-PND-01');
        $tahun = DB::table('tahun_anggaran')->where('tahun', 2027)->value('id');
        $oleh = (string) Str::uuid();
        DB::table('asumsi_tahunan')->insert([...KonteksRkap::kolom($oleh), 'tahun_anggaran_id' => $tahun, 'kunci' => 'harga_tbs',
            'kebun_ref' => (string) Str::uuid(), 'kebun_kode' => 'KP', 'nilai' => 2500, 'satuan' => 'Rp/kg']);
        $this->postJson($url, [], $keu)->assertOk()->assertJsonPath('data.versi.status', 'diajukan');
        $this->postJson($url, [], $keu)->assertConflict()->assertJsonPath('error.code', 'ERR-RKP-01');
    }

    public function test_api51_52_53_paralel_tolakan_menggugurkan_persetujuan_dan_pengesahan_mengarsipkan_lama(): void
    {
        Bus::fake();
        [$v, $keu, $mgr] = $this->buka();
        $dirKeu = $this->token('DIREKTUR_KEUANGAN');
        $dirOps = $this->token('DIREKTUR_OPERASIONAL');
        $p = '/api/v1/versi/'.$v;
        DB::table('rkap_unit')->where('rkap_versi_id', $v)->update(['status_siap' => 'siap']);
        $lama = KonteksRkap::kolom();
        DB::table('rkap_versi')->insert([...$lama, 'tahun_anggaran_id' => DB::table('rkap_versi')->where('id', $v)->value('tahun_anggaran_id'),
            'kode' => 'R1', 'status' => 'disahkan', 'disahkan_pada' => now()]);
        $this->postJson($p.'/ajukan', [], $keu)->assertOk();
        $this->app['auth']->forgetGuards();
        $this->postJson($p.'/setujui', [], $dirKeu)->assertOk()->assertJsonPath('data.versi.status', 'disetujui_sebagian');
        $this->assertDatabaseHas('rkap_versi', ['id' => $lama['id'], 'status' => 'disahkan']);
        $this->postJson($p.'/setujui', [], $dirKeu)->assertConflict()->assertJsonPath('error.code', 'ERR-APR-03');
        $this->app['auth']->forgetGuards();
        $this->postJson($p.'/tolak', ['alasan' => '   '], $dirOps)->assertUnprocessable()->assertJsonPath('error.code', 'ERR-APR-04');
        $this->postJson($p.'/tolak', ['alasan' => 'Sesuaikan asumsi.'], $dirOps)->assertOk()->assertJsonPath('data.versi.status', 'dikembalikan');
        $this->getJson($p.'/riwayat', $dirOps)->assertOk()->assertJsonCount(0, 'data.peran_menyetujui')
            ->assertJsonFragment(['alasan' => 'Sesuaikan asumsi.']);
        $this->app['auth']->forgetGuards();
        $this->postJson($p.'/ajukan', [], $keu)->assertOk();
        DB::table('pengguna_sesi')->where('pdo_user_id', $mgr)->update(['peran' => 'DIREKTUR_OPERASIONAL']);
        $this->app['auth']->forgetGuards();
        $this->postJson($p.'/setujui', [], $keu)->assertForbidden()->assertJsonPath('error.code', 'ERR-APR-02');
        $this->app['auth']->forgetGuards();
        $this->postJson($p.'/setujui', [], $dirOps)->assertOk()->assertJsonPath('data.versi.status', 'disetujui_sebagian');
        $this->app['auth']->forgetGuards();
        $this->postJson($p.'/setujui', [], $dirKeu)->assertOk()->assertJsonPath('data.versi.status', 'disahkan');
        $this->getJson($p.'/riwayat', $dirKeu)->assertOk()->assertJsonCount(7, 'data.riwayat')->assertJsonCount(2, 'data.peran_menyetujui');
        $this->assertDatabaseHas('rkap_versi', ['id' => $lama['id'], 'status' => 'diarsipkan']);
        $this->assertDatabaseHas('persetujuan_log', ['rkap_versi_id' => $lama['id'], 'aksi' => 'arsipkan']);
        $this->assertDatabaseHas('audit_log', ['objek_id' => $v, 'aksi' => 'disahkan']);
        $this->assertThrows(
            fn () => DB::transaction(fn () => DB::table('persetujuan_log')->where('rkap_versi_id', $v)->delete()),
            QueryException::class,
        );
        $this->assertThrows(
            fn () => DB::transaction(fn () => DB::table('rkap_versi')->where('id', $lama['id'])->update(['status' => 'disahkan'])),
            QueryException::class,
        );
    }

    public function test_api53_melarang_pembaca_terbatas_dan_menyaring_metadata_versi(): void
    {
        [$v] = $this->buka();
        // SRS-07: pembaca terbatas diuji dengan peran yang terikat unit (X-07).
        $terbatas = $this->token('ASISTEN_KEBUN', ['00000000-0000-4000-8000-000000000001']);
        $this->app['auth']->forgetGuards();
        $this->getJson('/api/v1/versi?tahun=2027')->assertUnauthorized();
        $this->getJson('/api/v1/versi?tahun=2027', $terbatas)->assertOk()->assertJsonCount(1, 'data.versi')
            ->assertJsonMissingPath('data.versi.0.diajukan_oleh');
        $this->getJson('/api/v1/versi/'.$v.'/riwayat', $terbatas)->assertForbidden();
        $this->postJson('/api/v1/versi/'.$v.'/ajukan', [], $terbatas)->assertForbidden();
        $this->app['auth']->forgetGuards();
        $this->getJson('/api/v1/versi?tahun=2027', $this->token('ASISTEN_KEBUN'))->assertOk()->assertJsonCount(0, 'data.versi');
    }

    private function buka(): array
    {
        config(['mcp.fake' => true]);
        $mgr = (string) Str::uuid();
        $keu = $this->token('MANAJER_KEUANGAN', [], $mgr);
        $id = $this->postJson('/api/v1/tahun', ['tahun' => 2027], $keu)->assertCreated()->json('data.versi.id');

        return [$id, $keu, $mgr];
    }

    private function token(string $peran, array $unitRefs = [], ?string $id = null): array
    {
        $sesi = PenggunaSesi::create(['pdo_user_id' => $id ?? Str::uuid(), 'nama' => 'Penguji',
            'email' => 'penguji@rkap.test', 'peran' => $peran, 'unit_refs' => $unitRefs, 'diperbarui_pada' => now()]);

        return ['Authorization' => 'Bearer '.$sesi->createToken(Otentikasi::namaToken(), expiresAt: now()->addHour())->plainTextToken];
    }
}
