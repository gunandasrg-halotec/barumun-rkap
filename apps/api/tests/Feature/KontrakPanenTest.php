<?php

namespace Tests\Feature;

use App\Integrasi\GalatMcp;
use App\Integrasi\KontrakPanen;
use App\Services\RealisasiRkap;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

final class KontrakPanenTest extends TestCase
{
    use RefreshDatabase;

    protected function beforeRefreshingDatabase(): void
    {
        $this->withoutMockingConsoleOutput();
    }

    public function test_realisasi_dan_snapshot_independen_per_unit(): void
    {
        $this->travelTo(now()->setDate(2026, 12, 2));
        config(['mcp.fake' => true]);
        $unit = (object) ['jenis' => 'kebun', 'unit_kode' => 'KP', 'unit_ref' => '00000000-0000-4000-8000-000000000001'];
        $lain = (object) ['jenis' => 'kebun', 'unit_kode' => 'JM', 'unit_ref' => '00000000-0000-4000-8000-000000000002'];
        $layanan = app(RealisasiRkap::class);
        $hasil = $layanan->ambil(2026, [$unit, $lain], 12, ['panen']);
        $okt = collect($hasil['panen'])->where('bulan', 10)->keyBy('unit_ref');
        self::assertSame(332170, $okt[$unit->unit_ref]['kg']);
        self::assertSame(1023991940, $okt[$unit->unit_ref]['pendapatan_sp']);
        self::assertNull($okt[$lain->unit_ref]['kg']);
        $this->assertDatabaseHas('realisasi_snapshot', ['unit_ref' => $unit->unit_ref, 'jenis' => 'produksi_kg', 'nilai' => 332170]);
        $this->assertDatabaseCount('realisasi_snapshot', 2);
    }

    public function test_kontrak_menolak_bulan_ganda(): void
    {
        $d = json_decode(file_get_contents(base_path('tests/Fixtures/mcp/barumun-panen/get_realisasi_bulanan.json')), true);
        $d['bulan'][] = $d['bulan'][0];
        $this->expectException(GalatMcp::class);
        KontrakPanen::hasil('get_realisasi_bulanan', $d, ['unit' => 'KP', 'tahun' => 2026]);
    }
}
