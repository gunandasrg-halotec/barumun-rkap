<?php

namespace Tests\Feature;

use App\Auth\Otentikasi;
use App\Models\PenggunaSesi;
use App\Services\KonteksRkap;
use App\Services\PenyusunanRkap;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

// FR-IMP-05: pemetaan sub-kategori PDO pada versi draf per kebun, hanya Manajer & Staff Keuangan.
final class PemetaanDrafTest extends TestCase
{
    use RefreshDatabase;

    private const KP = '00000000-0000-4000-8000-000000000001';

    private const BARU = '00000000-0000-4000-8000-000000000101';

    protected function beforeRefreshingDatabase(): void
    {
        $this->withoutMockingConsoleOutput();
    }

    public function test_memetakan_massal_pada_versi_draf_per_kebun_dan_pusat_biaya(): void
    {
        config(['mcp.fake' => true]);
        $baris = $this->rkapDraf();

        $layar = $this->getJson('/api/v1/pemetaan/draf?tahun=2027&kebun=KP', $this->token('STAFF_KEUANGAN'))
            ->assertOk()->assertJsonPath('data.kebun', 'KP')->json('data');
        $tm = collect($layar['pusat_biaya'])->firstWhere('pusat_biaya_kode', 'TM');
        self::assertSame(1, $tm['belum']);
        self::assertArrayHasKey('kategori_nama', $layar['subkategori'][0]);
        self::assertArrayHasKey('kategori_nama', $tm['baris'][0]);
        self::assertSame($baris, $tm['baris'][0]['id']);

        $this->putJson('/api/v1/pemetaan/draf', ['baris' => [$baris], 'subkategori_ref' => self::BARU], $this->token('STAFF_KEUANGAN'))
            ->assertOk()->assertJsonPath('data.diubah', 1);
        $this->assertDatabaseHas('baris_rincian', ['id' => $baris, 'subkategori_ref' => self::BARU]);
        $this->assertDatabaseHas('audit_log', ['objek_id' => $baris, 'aksi' => 'pemetaan_subkategori']);
    }

    public function test_peran_lain_ditolak_dan_versi_terkunci_ditolak(): void
    {
        config(['mcp.fake' => true]);
        $baris = $this->rkapDraf();

        $this->getJson('/api/v1/pemetaan/draf?tahun=2027', $this->token('MANAJER_KEBUN'))->assertForbidden();
        $this->putJson('/api/v1/pemetaan/draf', ['baris' => [$baris], 'subkategori_ref' => self::BARU], $this->token('MANAJER_KEBUN'))->assertForbidden();

        DB::table('rkap_versi')->update(['status' => 'disahkan']);
        $this->putJson('/api/v1/pemetaan/draf', ['baris' => [$baris], 'subkategori_ref' => self::BARU], $this->token('MANAJER_KEUANGAN'))
            ->assertStatus(409)->assertJsonPath('error.code', 'ERR-PMT-01');
    }

    private function rkapDraf(): string
    {
        $oleh = (string) Str::uuid();
        $tahun = KonteksRkap::kolom($oleh);
        DB::table('tahun_anggaran')->insert([...$tahun, 'tahun' => 2027, 'status' => 'dibuka', 'dibuka_pada' => now()]);
        $versi = KonteksRkap::kolom($oleh);
        DB::table('rkap_versi')->insert([...$versi, 'tahun_anggaran_id' => $tahun['id'], 'kode' => 'v0', 'status' => 'draf']);
        $unit = PenyusunanRkap::buatUnit($versi['id'], self::KP, 'KP', 'KP', 'kebun', $oleh);
        $pusat = DB::table('pusat_biaya')->where('rkap_unit_id', $unit)->where('kode', 'TM')->value('id');
        $kelompok = DB::table('kelompok_kegiatan')->where('pusat_biaya_id', $pusat)->value('id');
        $baris = KonteksRkap::kolom($oleh);
        DB::table('baris_rincian')->insert([...$baris, 'kelompok_id' => $kelompok, 'uraian' => 'Biaya uji',
            'total' => 100, 'metode_fasing' => 'rata', 'subkategori_ref' => null, 'subkategori_nama' => null]);

        return $baris['id'];
    }

    /** @return array<string,string> */
    private function token(string $peran): array
    {
        $this->app['auth']->forgetGuards();
        $sesi = PenggunaSesi::create(['pdo_user_id' => (string) Str::uuid(), 'nama' => $peran,
            'email' => strtolower($peran).'@rkap.test', 'peran' => $peran, 'unit_refs' => [self::KP],
            'diperbarui_pada' => now()]);

        return ['Authorization' => 'Bearer '.$sesi->createToken(Otentikasi::namaToken(), expiresAt: now()->addHour())->plainTextToken];
    }
}
