<?php

namespace Tests\Feature;

use App\Auth\Otentikasi;
use App\Integrasi\GalatMcp;
use App\Integrasi\ValidasiRealisasi;
use App\Models\PenggunaSesi;
use App\Services\RealisasiRkap;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

// MCP-04, ENT-30, SRS-30/31, JOB-06.
final class RealisasiRkapTest extends TestCase
{
    use RefreshDatabase;

    private const UNIT = '00000000-0000-4000-8000-000000000001';

    protected function beforeRefreshingDatabase(): void
    {
        $this->withoutMockingConsoleOutput();
    }

    public function test_pdo_dalam_cakupan_dan_bulan_depan_tidak_terisi(): void
    {
        $this->travelTo(now()->setDate(2026, 2, 12));
        config(['mcp.fake' => true]);
        $layanan = app(RealisasiRkap::class);
        $unit = [(object) ['unit_ref' => self::UNIT, 'unit_kode' => 'KP', 'jenis' => 'kebun']];
        $hasil = $layanan->ambil(2026, $unit, 12, ['pdo']);
        self::assertSame([1, 2], array_column($hasil['pdo'], 'bulan'));
        self::assertSame([25000, 36000], array_column($hasil['pdo'], 'realisasi'));
        self::assertSame([35000, 40000], array_column($hasil['pdo'], 'pengajuan'));
        $this->assertDatabaseCount('realisasi_snapshot', 2);
        self::assertSame([], $layanan->ambil(2027, $unit, 12, ['pdo'])['pdo']);

        config(['mcp.fake' => false, 'mcp.pdo.url' => null]);
        $cadangan = $layanan->ambil(2026, $unit, 1, ['pdo']);
        self::assertSame(25000, $cadangan['pdo'][0]['realisasi']);
        self::assertNull($cadangan['pdo'][0]['pengajuan']);
        self::assertSame('barumun-pdo', $cadangan['meta']['sumber_basi'][0]['server']);
    }

    public function test_periode_tutup_menahan_nilai_dan_baris_baru_sampai_dibuka_ulang(): void
    {
        $this->travelTo(now()->setDate(2026, 2, 12));
        config(['mcp.fake' => true]);
        $layanan = app(RealisasiRkap::class);
        $unit = [(object) ['unit_ref' => self::UNIT, 'unit_kode' => 'KP', 'jenis' => 'kebun']];
        $layanan->ambil(2026, $unit, 1, ['pdo']);
        DB::table('realisasi_snapshot')->where('bulan', 1)->update(['nilai' => 123]);
        $layanan->tutup(2026, 1);
        $layanan->tutup(2026, 2);
        $hasil = $layanan->ambil(2026, $unit, 2, ['pdo']);
        self::assertSame([123, null], array_column($hasil['pdo'], 'realisasi'));
        $this->assertDatabaseHas('realisasi_snapshot', ['bulan' => 1, 'final' => true, 'nilai' => 123]);
        $this->assertDatabaseMissing('realisasi_snapshot', ['bulan' => 2]);

        $route = '/api/v1/laporan/realisasi/buka-ulang';
        $payload = ['tahun' => 2026, 'bulan' => 1, 'alasan' => 'Koreksi pembukuan'];
        $this->postJson($route, $payload, $this->token('DIREKTUR_KEUANGAN'))->assertForbidden();
        $this->app['auth']->forgetGuards();
        $this->postJson($route, $payload, $this->token('MANAJER_KEUANGAN'))->assertOk()->assertJsonPath('data.final', false);
        $layanan->tutup(2026, 1);
        $this->assertDatabaseHas('audit_log', ['objek_jenis' => 'realisasi_periode', 'aksi' => 'buka_ulang']);
        self::assertSame(25000, $layanan->ambil(2026, $unit, 1, ['pdo'])['pdo'][0]['realisasi']);
        $this->assertDatabaseHas('realisasi_snapshot', ['bulan' => 1, 'final' => false, 'nilai' => 25000]);
        $route = '/api/v1/laporan/realisasi/tutup';
        $this->app['auth']->forgetGuards();
        $this->postJson($route, $payload, $this->token('ADMIN'))->assertForbidden();
        $this->app['auth']->forgetGuards();
        $headers = $this->token('MANAJER_KEUANGAN');
        $this->postJson($route, $payload, $headers)->assertOk()->assertJsonPath('data.final', true);
        $this->postJson($route, $payload, $headers)->assertConflict();
        $this->assertDatabaseHas('audit_log', ['objek_jenis' => 'realisasi_periode', 'aksi' => 'tutup']);
        $this->assertDatabaseHas('realisasi_snapshot', ['bulan' => 1, 'final' => true]);
    }

    public function test_validasi_mcp04_menolak_unit_luar_cakupan_dan_baris_ganda(): void
    {
        $row = ['unit_id' => self::UNIT, 'unit_code' => 'KP', 'subcategory_id' => (string) Str::uuid(),
            'month' => 1, 'diajukan' => 1000, 'final' => 1000, 'realisasi' => null];
        $params = ['units' => [self::UNIT], 'month_from' => 1, 'month_to' => 1];
        // MCP-04 (PDO-MCP-03): `ditransfer` opsional; tanpa field itu nilainya null (X-01).
        self::assertSame([[...$row, 'ditransfer' => null]], ValidasiRealisasi::pdo([$row], $params));
        $this->assertThrows(fn () => ValidasiRealisasi::pdo([$row, $row], $params), GalatMcp::class);
        $this->assertThrows(fn () => ValidasiRealisasi::pdo([array_replace($row, ['unit_id' => (string) Str::uuid()])], $params), GalatMcp::class);
    }

    private function token(string $peran): array
    {
        $sesi = PenggunaSesi::create(['pdo_user_id' => Str::uuid(), 'nama' => $peran,
            'email' => 'uji@rkap.test', 'peran' => $peran, 'unit_refs' => [], 'diperbarui_pada' => now()]);

        return ['Authorization' => 'Bearer '.$sesi->createToken(Otentikasi::namaToken(), expiresAt: now()->addHour())->plainTextToken];
    }
}
