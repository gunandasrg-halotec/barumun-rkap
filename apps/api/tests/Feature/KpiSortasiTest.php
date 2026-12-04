<?php

namespace Tests\Feature;

use App\Auth\Otentikasi;
use App\Integrasi\GalatMcp;
use App\Integrasi\KontrakPanen;
use App\Models\PenggunaSesi;
use App\Services\KonteksRkap;
use App\Services\PenyusunanRkap;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

// S1-14: K-37, BR-STR-02, FR-DAT-09, ENT-14 `target_potongan_sortasi`, MCP-08 (PNN-T-04), SRS-37.
final class KpiSortasiTest extends TestCase
{
    use RefreshDatabase;

    private const KP = '00000000-0000-4000-8000-000000000001';

    private const KEBUN_KP = '00000000-0000-4000-8000-000000000011';

    private const SUB = '00000000-0000-4000-8000-000000000100';

    protected function beforeRefreshingDatabase(): void
    {
        $this->withoutMockingConsoleOutput();
    }

    private function bulan(array $ubah = []): array
    {
        return ['unit_kode' => 'KP', 'unit_id' => 'DEMO-KP', 'tahun' => 2026, 'dihitung_pada' => '2026-12-02T08:00:00+07:00',
            'bulan' => [['bulan' => 1, 'kg_netto' => 950, 'janjang' => 50, 'hari_panen' => 24, 'bjr' => 19.0,
                'pendapatan_sp' => 2850, 'harga_rata_kg' => 3, 'trip_pks' => 2, ...$ubah]]];
    }

    public function test_pnn_t04_field_berat_kirim_dan_potongan_opsional_serta_konsisten(): void
    {
        $arg = ['unit' => 'KP', 'tahun' => 2026];
        // X-02 belum rilis: field tidak ada → tetap diterima.
        self::assertCount(1, KontrakPanen::hasil('get_realisasi_bulanan', $this->bulan(), $arg));
        // kg_netto = kg_kirim − potongan_kg.
        $hasil = KontrakPanen::hasil('get_realisasi_bulanan',
            $this->bulan(['kg_kirim' => 1000, 'potongan_kg' => 50, 'potongan_persen' => 5.0]), $arg);
        self::assertSame(1000, $hasil[0]['kg_kirim']);
        self::assertSame(50, $hasil[0]['potongan_kg']);

        $this->expectException(GalatMcp::class);
        KontrakPanen::hasil('get_realisasi_bulanan', $this->bulan(['kg_kirim' => 1000, 'potongan_kg' => 80]), $arg);
    }

    public function test_pnn_t04_menolak_potongan_melebihi_berat_kirim(): void
    {
        $this->expectException(GalatMcp::class);
        KontrakPanen::hasil('get_realisasi_bulanan',
            $this->bulan(['kg_netto' => null, 'kg_kirim' => 100, 'potongan_kg' => 150]), ['unit' => 'KP', 'tahun' => 2026]);
    }

    public function test_ent14_target_potongan_sortasi_diisi_per_kebun_di_asumsi(): void
    {
        $header = $this->siapkan();
        $jalur = '/api/v1/tahun/2026/asumsi';
        $this->putJson($jalur, ['kunci' => 'target_potongan_sortasi', 'kebun_kode' => 'KP',
            'nilai' => 5, 'satuan' => '%'], $header)->assertOk();
        $this->assertDatabaseHas('asumsi_tahunan', ['kunci' => 'target_potongan_sortasi', 'kebun_kode' => 'KP', 'satuan' => '%']);
        // FR-DAT-09: target ditetapkan per kebun dan satuannya persen.
        $this->putJson($jalur, ['kunci' => 'target_potongan_sortasi', 'nilai' => 5, 'satuan' => '%'], $header)
            ->assertUnprocessable();
        $this->putJson($jalur, ['kunci' => 'target_potongan_sortasi', 'kebun_kode' => 'KP',
            'nilai' => 5, 'satuan' => 'Rp/kg'], $header)->assertUnprocessable();
    }

    public function test_srs37_kpi_anggaran_dihitung_dan_realisasi_null_sampai_x02(): void
    {
        $header = $this->siapkan();
        $kpi = fn (): array => $this->getJson('/api/v1/laporan/anggaran-tahunan?tahun=2026', $header)
            ->assertOk()->json('data.kpi');

        // Sebelum target ditetapkan: KPI `null` (ditampilkan "belum ditetapkan").
        self::assertNull($kpi()['potongan_sortasi_persen']['anggaran']);
        self::assertNull($kpi()['harga_bersih']['anggaran']);

        $this->putJson('/api/v1/tahun/2026/asumsi', ['kunci' => 'target_potongan_sortasi',
            'kebun_kode' => 'KP', 'nilai' => 5, 'satuan' => '%'], $header)->assertOk();

        $hasil = $kpi();
        self::assertSame('5.00', $hasil['potongan_sortasi_persen']['anggaran']);
        // Harga bersih anggaran = (P1 − A2) ÷ kg × (1 − 5%) = (2.000.000 − 200.000) ÷ 1.000 × 0,95.
        self::assertSame('1710.00', $hasil['harga_bersih']['anggaran']);
        // X-02 belum rilis: realisasi tetap null.
        self::assertNull($hasil['potongan_sortasi_persen']['realisasi']);
        self::assertNull($hasil['harga_bersih']['realisasi']);
    }

    private function siapkan(): array
    {
        config(['mcp.fake' => true, 'rkap_auth.driver' => 'fake']);
        $this->travelTo(now()->setDate(2026, 11, 27));
        $oleh = (string) Str::uuid();
        $t = KonteksRkap::kolom($oleh);
        DB::table('tahun_anggaran')->insert([...$t, 'tahun' => 2026, 'status' => 'dibuka', 'dibuka_pada' => now()]);
        $v = KonteksRkap::kolom($oleh);
        DB::table('rkap_versi')->insert([...$v, 'tahun_anggaran_id' => $t['id'], 'kode' => 'v0',
            'status' => 'disahkan', 'disahkan_pada' => now()]);
        $kp = PenyusunanRkap::buatUnit($v['id'], self::KP, 'KP', 'KP', 'kebun', $oleh);

        DB::table('areal_statemen')->insert([...KonteksRkap::kolom($oleh), 'tahun_anggaran_id' => $t['id'],
            'unit_ref' => self::KP, 'blok_ref' => 'B1', 'blok_kode' => 'B1', 'fase' => 'TM',
            'luas_ha' => '10', 'pokok' => 0, 'snapshot_pada' => now()]);
        foreach (range(1, 12) as $m) {
            DB::table('produksi_rencana')->insert([...KonteksRkap::kolom($oleh), 'rkap_unit_id' => $kp,
                'bulan' => $m, 'sebaran_persen' => $m === 1 ? '100.00' : '0.00', 'target_kg_ha' => 0, 'bjr' => 1,
                'luas_tm' => 0, 'tandan' => 0, 'kg' => $m === 1 ? 1000 : 0, 'hari_panen' => 25]);
        }
        DB::table('asumsi_tahunan')->insert([...KonteksRkap::kolom($oleh), 'tahun_anggaran_id' => $t['id'],
            'kunci' => 'harga_tbs', 'kebun_kode' => 'KP', 'kebun_ref' => self::KEBUN_KP, 'nilai' => 2000, 'satuan' => 'Rp/kg']);

        // A2 Pengangkutan TBS = Rp 200.000.
        $g = DB::table('kelompok_kegiatan as g')->join('pusat_biaya as p', 'p.id', '=', 'g.pusat_biaya_id')
            ->where('p.rkap_unit_id', $kp)->where('p.kode', 'ANG')->value('g.id');
        $b = KonteksRkap::kolom($oleh);
        DB::table('baris_rincian')->insert([...$b, 'kelompok_id' => $g, 'uraian' => 'Angkutan', 'total' => 200000,
            'metode_fasing' => 'rata', 'subkategori_ref' => self::SUB, 'subkategori_nama' => 'UJI']);
        foreach (range(1, 12) as $m) {
            DB::table('baris_bulan')->insert([...KonteksRkap::kolom($oleh), 'baris_id' => $b['id'],
                'bulan' => $m, 'nilai' => $m === 1 ? 200000 : 0]);
        }

        $id = (string) Str::uuid();
        $u = PenggunaSesi::create(['pdo_user_id' => $id, 'email' => "$id@rkap.test", 'nama' => 'Keuangan',
            'peran' => 'MANAJER_KEUANGAN', 'unit_refs' => [], 'diperbarui_pada' => now()]);

        return ['Authorization' => 'Bearer '.$u->createToken(Otentikasi::namaToken(), ['*'], now()->addHour())->plainTextToken];
    }
}
