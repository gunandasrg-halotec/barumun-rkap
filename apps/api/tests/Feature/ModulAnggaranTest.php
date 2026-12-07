<?php

namespace Tests\Feature;

use App\Auth\Otentikasi;
use App\Models\PenggunaSesi;
use App\Services\KonteksRkap;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

// API-25..29, ENT-17..23, MCP-10
final class ModulAnggaranTest extends TestCase
{
    use RefreshDatabase;

    private const KP = '00000000-0000-4000-8000-000000000001';

    protected function beforeRefreshingDatabase(): void
    {
        $this->withoutMockingConsoleOutput();
    }

    public function test_api25_templat_76_item_dan_total_nominal_bulanan(): void
    {
        [$versi, $header] = $this->buka();
        $path = "/api/v1/versi/{$versi}/unit/KP/biaya-umum";
        $kelompok = $this->getJson($path, $header)->assertOk()->assertJsonCount(15, 'data.kelompok')->json('data.kelompok');
        self::assertSame(76, collect($kelompok)->sum(fn (array $g) => count($g['item'])));
        $item = $kelompok[0]['item'][0]['id'];
        $hasil = $this->putJson($path, ['sel' => [['item_id' => $item, 'bulan' => 1, 'nilai' => 125000]]], $header)
            ->assertOk()->assertJsonPath('data.kelompok.0.item.0.bulan.0', 125000);
        self::assertSame(125000, (int) $hasil->json('data.total'));
        $this->assertDatabaseCount('baris_bulan', 12);
    }

    /**
     * S2-24, K-41, BR-TRK-01, SRS-09a — unit ternak memakai templat Gaji & Biaya Umum yang sama
     * dengan kebun, tetapi kelompoknya masuk pos `T` (biaya ternak), bukan `A5`/`A6` kebun.
     */
    public function test_s2_24_biaya_umum_unit_ternak_memakai_pos_t(): void
    {
        [$versi, $header] = $this->buka();
        $path = "/api/v1/versi/{$versi}/unit/KP-Ternak/biaya-umum";
        $kelompok = $this->getJson($path, $header)->assertOk()->assertJsonCount(15, 'data.kelompok')->json('data.kelompok');
        $item = $kelompok[0]['item'][0]['id'];
        $this->putJson($path, ['sel' => [['item_id' => $item, 'bulan' => 1, 'nilai' => 90000]]], $header)
            ->assertOk()->assertJsonPath('data.kelompok.0.item.0.bulan.0', 90000);

        $unit = DB::table('rkap_unit')->where('rkap_versi_id', $versi)->where('unit_kode', 'KP-Ternak')->value('id');
        $pos = DB::table('kelompok_kegiatan as g')->join('pusat_biaya as p', 'p.id', '=', 'g.pusat_biaya_id')
            ->where('p.rkap_unit_id', $unit)->whereIn('p.kode', ['GSK', 'BUM'])
            ->pluck('g.pos_anggaran_kode')->unique()->values()->all();
        self::assertSame(['T'], $pos);

        // Kebun tetap memakai pos biaya umum kebun (A5 kelompok 4–6, A6 selebihnya).
        $this->putJson("/api/v1/versi/{$versi}/unit/KP/biaya-umum",
            ['sel' => [['item_id' => $this->getJson("/api/v1/versi/{$versi}/unit/KP/biaya-umum", $header)
                ->json('data.kelompok.0.item.0.id'), 'bulan' => 1, 'nilai' => 1000]]], $header)->assertOk();
        $kebun = DB::table('rkap_unit')->where('rkap_versi_id', $versi)->where('unit_kode', 'KP')->value('id');
        self::assertSame(['A6'], DB::table('kelompok_kegiatan as g')->join('pusat_biaya as p', 'p.id', '=', 'g.pusat_biaya_id')
            ->where('p.rkap_unit_id', $kebun)->whereIn('p.kode', ['GSK', 'BUM'])
            ->pluck('g.pos_anggaran_kode')->unique()->values()->all());
    }

    public function test_api26_rencana_produksi_dengan_hari_panen_dan_total(): void
    {
        [$versi, $header] = $this->buka();
        $this->areal($versi);
        $path = "/api/v1/versi/{$versi}/unit/KP/produksi";
        $produksi = ['target_kg_ha' => 100, 'bjr' => 2, 'sebaran' => [100, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0]];
        $this->putJson($path, $produksi, $header)->assertOk()->assertJsonCount(12, 'data.bulan')
            ->assertJsonPath('data.kg_setahun', 1850)->assertJsonPath('data.peringatan', 'ERR-PND-01');
        $this->putJson($path, [...$produksi, 'sebaran' => array_fill(0, 12, 0)], $header)
            ->assertUnprocessable()->assertJsonPath('error.code', 'ERR-PRD-01');
    }

    public function test_api27_rkb_menolak_blok_di_luar_areal_dan_baris_ganda(): void
    {
        [$versi] = $this->buka();
        $this->areal($versi);
        auth()->forgetGuards();
        $header = $this->header('MANAJER_KEBUN', [self::KP]);
        $oleh = (string) Str::uuid();
        DB::table('satuan')->insert([...KonteksRkap::kolom($oleh), 'kode' => 'HA', 'nama' => 'Hektare', 'sinonim' => '[]']);
        $kegiatan = KonteksRkap::kolom($oleh);
        DB::table('kegiatan')->insert([...$kegiatan, 'kode' => 'UJ-01', 'nama' => 'Uji', 'pusat_biaya_kode' => 'TM', 'satuan_basis' => 'HA']);
        $path = "/api/v1/versi/{$versi}/unit/KP/rkb";
        $baris = ['kegiatan_id' => $kegiatan['id'], 'blok_ref' => 'DEMO-KP-01', 'bulan' => 2, 'volume' => 12];
        $this->putJson($path, ['baris' => [$baris]], $header)->assertOk()->assertJsonCount(1, 'data.baris');
        $this->putJson($path, ['baris' => [$baris, $baris]], $header)->assertUnprocessable();
        $this->putJson($path, ['baris' => [[...$baris, 'blok_ref' => 'BLOK-LAIN']]], $header)->assertUnprocessable();
    }

    public function test_api28_29_fixture_pmo_dan_fase_areal_serta_kunci(): void
    {
        [$versi, $header] = $this->buka();
        $this->areal($versi);
        $proyek = $this->postJson("/api/v1/versi/{$versi}/proyek", [
            'nama' => 'Proyek Uji', 'unit_induk_ref' => self::KP, 'blok_refs' => ['DEMO-KP-01'],
            'salin_dari_pmo' => 'Tanam Ulang Sosa 2026',
        ], $header)->assertCreated()->assertJsonCount(8, 'data.kelompok')->json('data');
        self::assertSame(93, collect($proyek['kelompok'])->sum(fn (array $g) => count($g['item'])));
        self::assertSame(993135930, (int) $proyek['total']);
        $this->assertDatabaseHas('areal_statemen', ['blok_ref' => 'DEMO-KP-01', 'fase' => 'TANAM_ULANG']);
        $path = "/api/v1/proyek/{$proyek['id']}/wbd";
        $item = ['uraian' => 'Uji item', 'satuan' => 'Paket', 'volume' => 2, 'tarif' => 17];
        $updated = $this->putJson($path, ['kelompok' => [['nama' => 'Kelompok Baru', 'item' => [$item]]]], $header)
            ->assertOk()->assertJsonCount(1, 'data.kelompok');
        self::assertSame(34, (int) $updated->json('data.total'));
        $kode = $updated->json('data.kelompok.0.item.0.kode');
        self::assertNotEmpty($kode);
        $this->assertDatabaseHas('wbd_item', ['kode' => 'I.1', 'dihapus' => true]);
        DB::table('rkap_versi')->where('id', $versi)->update(['status' => 'diajukan']);
        $this->putJson($path, ['kelompok' => []], $header)->assertStatus(409);
        // SRS-51(6): draf tidak terbit; kode item aktif dipertahankan saat terbit.
        config(['layanan_rkap.token' => 'internal-uji']);
        $layanan = ['Authorization' => 'Bearer internal-uji'];
        $publik = '/api/v1/internal/wbd?project=Proyek%20Uji';
        $this->getJson($publik, $layanan)->assertOk()->assertJsonPath('data.versi', null);
        DB::table('rkap_versi')->where('id', $versi)->update(['status' => 'disahkan', 'disahkan_pada' => now()]);
        $this->getJson($publik, $layanan)->assertOk()->assertJsonCount(1, 'data.kelompok.0.item')
            ->assertJsonPath('data.kelompok.0.item.0.kode', $kode);
    }

    private function buka(): array
    {
        config(['mcp.fake' => true]);
        $header = $this->header('MANAJER_KEUANGAN');
        $this->postJson('/api/v1/tahun', ['tahun' => 2027], $header)->assertCreated();
        $versi = DB::table('rkap_versi')->value('id');
        self::assertNotNull($versi);

        return [$versi, $header];
    }

    private function areal(string $versi): void
    {
        DB::table('areal_statemen')->insert([
            ...KonteksRkap::kolom(), 'tahun_anggaran_id' => DB::table('rkap_versi')->where('id', $versi)->value('tahun_anggaran_id'),
            'unit_ref' => self::KP, 'blok_ref' => 'DEMO-KP-01', 'blok_kode' => 'DEMO-01', 'fase' => 'TM',
            'luas_ha' => '18.5', 'pokok' => 2460, 'snapshot_pada' => now(),
        ]);
    }

    private function header(string $peran, array $unit = []): array
    {
        $sesi = PenggunaSesi::create([
            'pdo_user_id' => Str::uuid(), 'nama' => 'Penguji', 'email' => Str::uuid().'@rkap.test',
            'peran' => $peran, 'unit_refs' => $unit, 'diperbarui_pada' => now(),
        ]);

        return ['Authorization' => 'Bearer '.$sesi->createToken(Otentikasi::namaToken(), expiresAt: now()->addHour())->plainTextToken];
    }
}
