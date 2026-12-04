<?php

namespace Tests\Feature;

use App\Auth\Otentikasi;
use App\Models\PenggunaSesi;
use App\Services\KonteksRkap;
use App\Services\RealisasiRkap;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

final class MekariPemetaanTest extends TestCase
{
    use RefreshDatabase;

    protected function beforeRefreshingDatabase(): void
    {
        $this->withoutMockingConsoleOutput();
    }

    private function token(string $role): array
    {
        $this->app['auth']->forgetGuards();
        $sesi = PenggunaSesi::create(['pdo_user_id' => Str::uuid(), 'nama' => $role, 'email' => 'uji@rkap.test', 'peran' => $role, 'unit_refs' => [], 'diperbarui_pada' => now()]);

        return ['Authorization' => 'Bearer '.$sesi->createToken(Otentikasi::namaToken(), expiresAt: now()->addHour())->plainTextToken];
    }

    public function test_admin_dan_manajer_memetakan_akun_per_unit_audit_dan_gagal_tertutup(): void
    {
        $this->travelTo(now()->setDate(2026, 3, 1));
        config(['mcp.fake' => true]);
        $url = '/api/v1/mekari/pemetaan';
        $bn = '00000000-0000-4000-8000-000000000002';
        $jm = '00000000-0000-4000-8000-000000000003';
        $input = ['unit_ref' => $bn, 'akun_id' => '101', 'jenis' => 'pendapatan_tbs', 'aktif' => true];
        $this->putJson($url, $input, $this->token('STAFF_KEUANGAN'))->assertForbidden();
        // ENT-32, K-36: unit kebun + unit ternak + HO dapat dipetakan ke akun Mekari.
        $this->getJson($url, $this->token('ADMIN'))->assertOk()->assertJsonCount(6, 'data.unit');
        $this->putJson($url, [...$input, 'akun_id' => '999'], $this->token('ADMIN'))->assertUnprocessable();
        $this->putJson($url, $input, $this->token('ADMIN'))->assertOk();
        $this->putJson($url, [...$input, 'akun_id' => '102', 'unit_ref' => $jm], $this->token('MANAJER_KEUANGAN'))->assertOk();
        $this->assertDatabaseCount('mekari_pemetaan', 2);
        self::assertSame(2, DB::table('audit_log')->where('objek_jenis', 'mekari_pemetaan')->where('aksi', 'tambah')->count());
        $svc = app(RealisasiRkap::class);
        $units = array_map(fn ($id) => (object) ['jenis' => 'kebun', 'unit_ref' => $id], [$bn, $jm]);
        $r = $svc->ambil(2026, $units, 1, ['mekari']);
        $rows = array_column($r['mekari'], 'nilai', 'unit_ref');
        self::assertSame(1000, $rows[$bn]);
        self::assertSame(400, $rows[$jm]);
        DB::table('mekari_pemetaan')->insert([...KonteksRkap::kolom(), ...$input, 'akun_id' => '999', 'akun_kode' => '4-999', 'akun_nama' => 'Akun tidak dibalas']);
        $r = $svc->ambil(2026, [$units[0]], 2, ['mekari']);
        self::assertSame([1000, null], array_column($r['mekari'], 'nilai'));
        self::assertContains('mekari-jurnal', $r['meta']['sumber_tidak_tersedia']);
        $this->assertDatabaseMissing('realisasi_snapshot', ['bulan' => 2, 'unit_ref' => $bn]);
        $this->putJson($url, [...$input, 'aktif' => false], $this->token('ADMIN'))->assertOk();
        $this->assertDatabaseHas('audit_log', ['objek_jenis' => 'mekari_pemetaan', 'aksi' => 'ubah']);
    }
}
