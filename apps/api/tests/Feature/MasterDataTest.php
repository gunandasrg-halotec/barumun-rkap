<?php

namespace Tests\Feature;

use App\Auth\Otentikasi;
use App\Models\PenggunaSesi;
use App\Services\SinkronMasterDasar;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

// API-12..14/16, ENT-09..14, SRS-07
final class MasterDataTest extends TestCase
{
    use RefreshDatabase;

    private const KP = '00000000-0000-4000-8000-000000000001';

    private const BN = '00000000-0000-4000-8000-000000000002';

    protected function beforeRefreshingDatabase(): void
    {
        $this->withoutMockingConsoleOutput();
    }

    protected function setUp(): void
    {
        parent::setUp();
        config(['mcp.fake' => true, 'rkap_auth.driver' => 'pdo']);
        DB::table('tahun_anggaran')->insertOrIgnore(['id' => Str::orderedUuid()->toString(), 'tahun' => 2027, 'status' => 'dibuka', 'dibuka_pada' => now()]);
    }

    public function test_api12_master_admin_dan_audit(): void
    {
        $this->getJson('/api/v1/satuan')->assertUnauthorized();
        $this->postJson('/api/v1/satuan', [], $this->token('MANAJER_KEUANGAN'))->assertForbidden();
        $admin = $this->token('ADMIN');
        $this->postJson('/api/v1/satuan', ['kode' => 'KG', 'nama' => 'Kg', 'sinonim' => ['kg.', 'kilo']], $admin)
            ->assertCreated()->assertJsonPath('data.sinonim.1', 'kilo');
        $kode = DB::table('satuan')->value('id');
        $this->postJson('/api/v1/satuan', ['kode' => 'KG', 'nama' => 'Duplikat'], $admin)->assertUnprocessable();
        $this->putJson("/api/v1/satuan/$kode", ['kode' => 'KG', 'nama' => 'Kilogram'], $admin)->assertOk();
        $this->getJson('/api/v1/satuan', $admin)->assertOk()->assertJsonPath('data.0.nama', 'Kilogram');
        $this->deleteJson("/api/v1/satuan/$kode", [], $admin)->assertOk();
        $this->assertDatabaseMissing('satuan', ['id' => $kode]);
        $this->assertDatabaseCount('audit_log', 3);
    }

    public function test_api13_harga_per_kebun_diriwayatkan_dan_mcp07_hanya_dalam_cakupan(): void
    {
        $bahan = $this->bahan();
        $keuangan = $this->token('MANAJER_KEUANGAN');
        $path = '/api/v1/tahun/2027/harga?kebun=KP';
        $harga = ['bahan_id' => $bahan, 'satuan_kode' => 'KG', 'harga' => 1234.56];
        $this->putJson($path, $harga, $keuangan)->assertOk();
        $this->putJson($path, [...$harga, 'harga' => 1500], $keuangan)->assertOk();

        $kp = $this->token('MANAJER_KEBUN', [self::KP]);
        $this->getJson($path.'&unit='.self::KP, $kp)->assertOk()
            ->assertJsonCount(1, 'data.harga')
            ->assertJsonPath('data.harga.0.harga', '1500.000000')
            ->assertJsonCount(2, 'data.riwayat')
            ->assertJsonStructure(['data' => ['tarif_upah']]);
        // X-07: Manajer Kebun lintas unit; yang dibatasi adalah peran yang terikat satu kebun.
        $this->app['auth']->forgetGuards();
        $asisten = $this->token('ASISTEN_KEBUN', [self::KP]);
        $this->getJson($path.'&unit='.self::BN, $asisten)->assertForbidden()->assertJsonPath('error.code', 'ERR-AUTH-03');
        $this->getJson('/api/v1/tahun/2027/harga?kebun=BN', $asisten)->assertForbidden();
        // Harga tetap hak Manajer Keuangan, bukan Manajer Kebun.
        $this->putJson($path, $harga, $kp)->assertForbidden();
    }

    public function test_api14_norma_tidak_bisa_memindahkan_id_unit_lain(): void
    {
        $bahan = $this->bahan();
        $path = '/api/v1/tahun/2027/norma';
        $payload = ['unit_ref' => self::KP, 'blok_ref' => 'DEMO-KP-01', 'bahan_id' => $bahan, 'semester' => 1,
            'dosis' => 2.25, 'satuan' => 'kg/pokok', 'sumber' => 'PPKS'];
        $kp = $this->token('MANAJER_KEBUN', [self::KP]);
        $id = $this->putJson($path, $payload, $kp)->assertOk()->assertJsonPath('data.blok_kode', 'DEMO-01')->json('data.id');
        $this->putJson($path, [...$payload, 'blok_ref' => 'DEMO-BN-01'], $kp)->assertUnprocessable();
        $this->putJson($path, [...$payload, 'bahan_id' => null], $kp)->assertUnprocessable();

        // X-07: Manajer Kebun lintas unit, jadi norma unit lain terlihat dan boleh disunting;
        // yang tetap dijaga, id norma tidak dapat dipindahkan ke unit lain.
        $bn = $this->token('MANAJER_KEBUN', [self::BN]);
        $this->getJson($path, $bn)->assertOk()->assertJsonCount(1, 'data');
        $this->putJson($path, [...$payload, 'id' => $id, 'unit_ref' => self::BN, 'blok_ref' => 'DEMO-BN-01'], $bn)->assertNotFound();
        $this->app['auth']->forgetGuards();
        $asisten = $this->token('ASISTEN_KEBUN', [self::BN]);
        $this->putJson($path, $payload, $asisten)->assertForbidden()->assertJsonPath('error.code', 'ERR-AUTH-03');
    }

    public function test_api16_harga_tbs_tunggal_per_kebun_dengan_scope_dan_rekonsiliasi(): void
    {
        $path = '/api/v1/tahun/2027/asumsi';
        $payload = ['kunci' => 'harga_tbs', 'kebun_kode' => 'KP', 'nilai' => 2000, 'satuan' => 'Rp/kg'];
        $this->putJson($path, $payload, $this->token('ADMIN'))->assertForbidden();
        $keuangan = $this->token('MANAJER_KEUANGAN');
        $this->putJson($path, [...$payload, 'kebun_kode' => null], $keuangan)->assertUnprocessable();
        $this->putJson($path, $payload, $keuangan)->assertOk();
        $this->putJson($path, [...$payload, 'nilai' => 2100], $keuangan)->assertOk();
        $this->assertDatabaseCount('asumsi_tahunan', 1);
        $this->getJson($path, $this->token('KERANI', [self::BN]))->assertOk()->assertJsonCount(0, 'data');
        $this->getJson($path, $this->token('KERANI', [self::KP]))->assertOk()->assertJsonPath('data.0.nilai', '2100.000000');

        app(SinkronMasterDasar::class)->jalankan([], [], []);
        $this->assertDatabaseHas('asumsi_tahunan', ['kebun_kode' => 'KP', 'ref_tidak_ditemukan' => true]);
        $this->assertDatabaseHas('audit_log', ['objek_jenis' => 'asumsi_tahunan', 'aksi' => 'sinkron_referensi']);
    }

    public function test_pengaturan_ent33_dibatasi_dan_diaudit(): void
    {
        $path = '/api/v1/pengaturan';
        $keuangan = $this->token('MANAJER_KEUANGAN');
        $this->getJson($path, $keuangan)->assertOk()->assertJsonPath('data.rpl_sumber_realisasi', 'pmo')
            ->assertJsonPath('data.kewajaran_ambang_persen', '20');
        $this->putJson($path.'/rpl_sumber_realisasi', ['nilai' => 'pdo'], $keuangan)->assertOk();
        $admin = $this->token('ADMIN');
        $this->putJson($path.'/kewajaran_ambang_persen', ['nilai' => '12.5'], $admin)->assertOk();
        $this->putJson($path.'/rpl_sumber_realisasi', ['nilai' => 'keduanya'], $admin)->assertUnprocessable();
        $this->putJson($path.'/rpl_sumber_realisasi', ['nilai' => 'pmo'], $this->token('KERANI'))->assertForbidden();
        $this->assertDatabaseHas('pengaturan', ['kunci' => 'rpl_sumber_realisasi', 'nilai' => 'pdo']);
        $this->assertDatabaseCount('audit_log', 2);
    }

    private function bahan(): string
    {
        $token = $this->token('ADMIN');
        $this->postJson('/api/v1/satuan', ['kode' => 'KG', 'nama' => 'Kilogram'], $token)->assertCreated();

        return $this->postJson('/api/v1/bahan', ['kode' => 'PPK', 'nama' => 'Pupuk', 'jenis' => 'pupuk', 'satuan_kode' => 'KG'], $token)
            ->assertCreated()->json('data.id');
    }

    private function token(string $peran, array $units = []): array
    {
        $id = Str::uuid()->toString();
        $sesi = PenggunaSesi::create([
            'pdo_user_id' => $id, 'nama' => 'Pengguna Uji', 'email' => $id.'@example.test',
            'peran' => $peran, 'unit_refs' => $units, 'diperbarui_pada' => now(),
        ]);
        app('auth')->forgetGuards();

        return ['Authorization' => 'Bearer '.$sesi->createToken(Otentikasi::namaToken(), expiresAt: now()->addHours(8))->plainTextToken];
    }
}
