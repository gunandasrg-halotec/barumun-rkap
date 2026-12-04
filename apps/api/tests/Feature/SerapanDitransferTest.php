<?php

namespace Tests\Feature;

use App\Auth\Otentikasi;
use App\Integrasi\GalatMcp;
use App\Integrasi\ValidasiRealisasi;
use App\Models\PenggunaSesi;
use App\Services\KonteksRkap;
use App\Services\PaguRkap;
use App\Services\PenyusunanRkap;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

// S1-13: FR-PDO-02, FR-LAP-02, SRS-31, API-61, MCP-04 (PDO-MCP-03) — angka Ditransfer.
final class SerapanDitransferTest extends TestCase
{
    use RefreshDatabase;

    private const KP = '00000000-0000-4000-8000-000000000001';

    private const SUB = '00000000-0000-4000-8000-000000000100';

    protected function beforeRefreshingDatabase(): void
    {
        $this->withoutMockingConsoleOutput();
    }

    private function baris(array $ubah = []): array
    {
        return [[
            'unit_id' => self::KP, 'unit_code' => 'KP', 'subcategory_id' => self::SUB, 'month' => 1,
            'diajukan' => 35000, 'final' => 30000, 'realisasi' => 25000, ...$ubah,
        ]];
    }

    private function argumen(): array
    {
        return ['year' => 2027, 'units' => [self::KP], 'month_from' => 1, 'month_to' => 2];
    }

    public function test_mcp04_kontrak_ditransfer_opsional_dan_tidak_melebihi_final(): void
    {
        // X-01 belum rilis: field hilang → null, bukan galat (kriteria 4).
        self::assertNull(ValidasiRealisasi::pdo($this->baris(), $this->argumen())[0]['ditransfer']);
        self::assertSame(11000, ValidasiRealisasi::pdo($this->baris(['ditransfer' => 11000]), $this->argumen())[0]['ditransfer']);
        self::assertNull(ValidasiRealisasi::pdo($this->baris(['ditransfer' => null]), $this->argumen())[0]['ditransfer']);

        // PDO-MCP-03: `ditransfer` ≤ `final`, dan harus bilangan bulat.
        $this->expectException(GalatMcp::class);
        ValidasiRealisasi::pdo($this->baris(['ditransfer' => 30001]), $this->argumen());
    }

    public function test_mcp04_menolak_ditransfer_bukan_bilangan(): void
    {
        $this->expectException(GalatMcp::class);
        ValidasiRealisasi::pdo($this->baris(['ditransfer' => '11000']), $this->argumen());
    }

    public function test_api61_mengirim_ditransfer_per_bulan_total_dan_kartu(): void
    {
        $header = $this->siapkan(2027);
        $data = $this->getJson('/api/v1/laporan/serapan?tahun=2027&unit=KP&bulan_sd=2', $header)
            ->assertOk()->json('data');
        $baris = collect($data['baris'])->firstWhere('subcategory_id', self::SUB);

        // Fixture PDO 2027: diajukan 35.000, final 30.000, ditransfer 30.000.
        self::assertSame(30000, $baris['bulan'][0]['ditransfer']);
        self::assertSame('30000', $baris['total']['ditransfer']);
        // Pengajuan 35.000 > ditransfer 30.000 → keterangan "belum 5.000".
        self::assertSame('5000', $baris['total']['belum_ditransfer']);
        self::assertSame('5000', $baris['bulan'][0]['belum_ditransfer']);
        self::assertNull($baris['bulan'][1]['ditransfer']);

        // SRS-31: kartu ringkasan Ditransfer s.d. <bulan>.
        self::assertTrue($data['kartu']['tersedia']);
        self::assertSame('30000', $data['kartu']['nilai']);
        self::assertSame('85.71', $data['kartu']['persen_pengajuan']);
        self::assertSame('5000', $data['kartu']['belum_ditransfer']);
    }

    public function test_api61_toleran_sebelum_x01_ditransfer_null_tanpa_galat(): void
    {
        // Fixture PDO 2026 belum memuat `ditransfer` (keadaan sebelum X-01 rilis).
        $header = $this->siapkan(2026);
        $data = $this->getJson('/api/v1/laporan/serapan?tahun=2026&unit=KP&bulan_sd=2', $header)
            ->assertOk()->json('data');
        $baris = collect($data['baris'])->firstWhere('subcategory_id', self::SUB);

        self::assertNull($baris['bulan'][0]['ditransfer']);
        self::assertNull($baris['total']['ditransfer']);
        self::assertNull($baris['total']['belum_ditransfer']);
        self::assertFalse($data['kartu']['tersedia']);
        self::assertNull($data['kartu']['nilai']);
        self::assertNull($data['kartu']['persen_pengajuan']);
        // Pengajuan tetap terbaca walau ditransfer belum ada.
        self::assertSame('75000', $data['kartu']['pengajuan']);
    }

    private function siapkan(int $tahun): array
    {
        config(['mcp.fake' => true, 'rkap_auth.driver' => 'fake']);
        $this->travelTo(now()->setDate($tahun, 11, 27));
        $oleh = (string) Str::uuid();
        $t = KonteksRkap::kolom($oleh);
        DB::table('tahun_anggaran')->insert([...$t, 'tahun' => $tahun, 'status' => 'dibuka', 'dibuka_pada' => now()]);
        $v = KonteksRkap::kolom($oleh);
        DB::table('rkap_versi')->insert([...$v, 'tahun_anggaran_id' => $t['id'], 'kode' => 'v0',
            'status' => 'disahkan', 'disahkan_pada' => now()]);
        $kp = PenyusunanRkap::buatUnit($v['id'], self::KP, 'KP', 'KP', 'kebun', $oleh);
        $g = DB::table('kelompok_kegiatan as g')->join('pusat_biaya as p', 'p.id', '=', 'g.pusat_biaya_id')
            ->where('p.rkap_unit_id', $kp)->where('p.kode', 'TM')->value('g.id');
        $b = KonteksRkap::kolom($oleh);
        DB::table('baris_rincian')->insert([...$b, 'kelompok_id' => $g, 'uraian' => 'Biaya uji', 'total' => 60000,
            'metode_fasing' => 'rata', 'subkategori_ref' => self::SUB, 'subkategori_nama' => 'TANAMAN MENGHASILKAN']);
        foreach (range(1, 12) as $m) {
            DB::table('baris_bulan')->insert([...KonteksRkap::kolom($oleh), 'baris_id' => $b['id'], 'bulan' => $m, 'nilai' => 5000]);
        }
        app(PaguRkap::class)->materialisasi((object) ['id' => $v['id']], $oleh);

        $id = (string) Str::uuid();
        $u = PenggunaSesi::create(['pdo_user_id' => $id, 'email' => "$id@rkap.test", 'nama' => 'Keuangan',
            'peran' => 'MANAJER_KEUANGAN', 'unit_refs' => [], 'diperbarui_pada' => now()]);

        return ['Authorization' => 'Bearer '.$u->createToken(Otentikasi::namaToken(), ['*'], now()->addHour())->plainTextToken];
    }
}
