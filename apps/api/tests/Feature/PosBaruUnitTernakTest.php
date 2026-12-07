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

// S1-03/S1-04: FR-RKP-15 (a)-(d), BR-TRK-01, BR-HO-01, FR-LAP-01/07, SRS-30, MCP-13, K-35/K-36.
final class PosBaruUnitTernakTest extends TestCase
{
    use RefreshDatabase;

    private const KP = '00000000-0000-4000-8000-000000000001';

    private const TERNAK = '00000000-0000-4000-8000-000000000007';

    private const HO = '00000000-0000-4000-8000-000000000006';

    private const SUB = '00000000-0000-4000-8000-000000000100';

    protected function beforeRefreshingDatabase(): void
    {
        $this->withoutMockingConsoleOutput();
    }

    public function test_k36_unit_ternak_kp_ternak_dibuat_dengan_pusat_biaya_trn_ptr_inn(): void
    {
        [$versi, $header] = $this->buka();
        $unit = DB::table('rkap_unit')->where('rkap_versi_id', $versi)->where('unit_kode', 'KP-Ternak')->first();
        self::assertNotNull($unit);
        self::assertSame('ternak', $unit->jenis);
        // S2-24, K-41: unit ternak juga punya gaji staf dan biaya umumnya sendiri.
        self::assertSame(['BUM', 'GSK', 'INN', 'PTR', 'TRN'],
            DB::table('pusat_biaya')->where('rkap_unit_id', $unit->id)->orderBy('kode')->pluck('kode')->all());
        // SRS-09: pusat biaya Ternak tidak ada lagi di unit kebun.
        $kebun = DB::table('rkap_unit')->where('rkap_versi_id', $versi)->where('unit_kode', 'KP')->value('id');
        self::assertFalse(DB::table('pusat_biaya')->where('rkap_unit_id', $kebun)->whereIn('kode', ['TRN', 'PTR'])->exists());

        // FR-RKP-01: unit ternak tampil di daftar RKAP tanpa produksi, ton/ha, dan COP.
        $baris = collect($this->getJson("/api/v1/versi/{$versi}/unit", $header)->assertOk()->json('data.unit'))
            ->firstWhere('unit_kode', 'KP-Ternak');
        self::assertNull($baris['kg']);
        self::assertNull($baris['ton_ha']);
        self::assertNull($baris['cop_kebun']);
        self::assertSame('0', $baris['opex']);
    }

    public function test_fr_rkp_15a_pendapatan_lain_lain_nominal_bulanan_tanpa_subkategori(): void
    {
        [$versi, $header] = $this->buka();
        $path = "/api/v1/versi/{$versi}/unit/KP/nominal/PDL";
        $this->getJson($path, $header)->assertOk()->assertJsonPath('data.pos_anggaran_kode', 'P2')
            ->assertJsonCount(0, 'data.item');
        $hasil = $this->putJson($path, ['item_baru' => ['uraian' => 'Penjualan limbah batang']], $header)->assertOk();
        $id = $hasil->json('data.item.0.id');
        self::assertNotNull($id);
        self::assertNull($hasil->json('data.item.0.subkategori_ref'));
        $this->putJson($path, ['sel' => [['baris_id' => $id, 'bulan' => 3, 'nilai' => 7500000]]], $header)
            ->assertOk()->assertJsonPath('data.item.0.bulan.2', 7500000)->assertJsonPath('data.total', '7500000');
        // FR-RKP-15 (a): baris pendapatan tidak dipetakan ke sub-kategori PDO (CALC-08).
        $this->putJson($path, ['item_baru' => ['uraian' => 'Sewa alat', 'subkategori_ref' => self::SUB]], $header)
            ->assertUnprocessable();
        // CALC-08: baris pos pendapatan tidak pernah menghasilkan pagu.
        self::assertSame(0, DB::table('baris_rincian')->where('id', $id)->whereNotNull('subkategori_ref')->count());
        $this->putJson($path, ['hapus' => [$id]], $header)->assertOk()->assertJsonCount(0, 'data.item');
    }

    public function test_fr_rkp_15c_beban_bunga_ho_dan_pendapatan_ternak(): void
    {
        [$versi, $header] = $this->buka();
        $bunga = "/api/v1/versi/{$versi}/unit/HO/nominal/HBB";
        $this->getJson($bunga, $header)->assertOk()->assertJsonPath('data.pos_anggaran_kode', 'B3');
        // Beban bunga adalah biaya: sub-kategori PDO wajib (SRS-33 syarat 3).
        $this->putJson($bunga, ['item_baru' => ['uraian' => 'Bunga pinjaman']], $header)->assertUnprocessable();
        $hasil = $this->putJson($bunga, ['item_baru' => ['uraian' => 'Bunga pinjaman', 'subkategori_ref' => self::SUB]], $header)->assertOk();
        $id = $hasil->json('data.item.0.id');
        $this->putJson($bunga, ['sel' => array_map(fn (int $m): array => ['baris_id' => $id, 'bulan' => $m, 'nilai' => 1000], range(1, 12))], $header)
            ->assertOk()->assertJsonPath('data.total', '12000');

        // BR-TRK-01: pendapatan ternak (P3) hanya di unit ternak.
        $ternak = "/api/v1/versi/{$versi}/unit/KP-Ternak/nominal/PTR";
        $this->getJson($ternak, $header)->assertOk()->assertJsonPath('data.pos_anggaran_kode', 'P3');
        $this->getJson("/api/v1/versi/{$versi}/unit/KP/nominal/PTR", $header)->assertNotFound();
        $this->getJson("/api/v1/versi/{$versi}/unit/KP-Ternak/nominal/PDL", $header)->assertNotFound();
        $this->getJson("/api/v1/versi/{$versi}/unit/KP/nominal/TM", $header)->assertNotFound();
    }

    public function test_fr_rkp_15b_investasi_non_tanaman_dipetakan_ke_subkategori_pdo(): void
    {
        [$versi, $header] = $this->buka();
        $kelompok = DB::table('kelompok_kegiatan as g')->join('pusat_biaya as p', 'p.id', '=', 'g.pusat_biaya_id')
            ->join('rkap_unit as u', 'u.id', '=', 'p.rkap_unit_id')
            ->where('u.rkap_versi_id', $versi)->where('u.unit_kode', 'HO')->where('p.kode', 'INN')->value('g.id');
        self::assertNotNull($kelompok);
        self::assertSame('C4', DB::table('kelompok_kegiatan')->where('id', $kelompok)->value('pos_anggaran_kode'));

        $this->app['auth']->forgetGuards();
        $admin = $this->token('ADMIN');
        $this->postJson('/api/v1/satuan', ['kode' => 'UNIT', 'nama' => 'Unit', 'sinonim' => []], $admin)->assertCreated();
        $this->app['auth']->forgetGuards();
        $penyusun = $this->token('MANAJER_KEUANGAN');
        $baris = $this->postJson("/api/v1/kelompok/{$kelompok}/baris", [
            'uraian' => 'Kendaraan operasional', 'satuan_kode' => 'UNIT', 'volume' => 2, 'sumber_volume' => 'manual',
            'tarif' => 350000000, 'tarif_ditimpa' => true, 'alasan_tarif' => 'Penawaran vendor',
            'metode_fasing' => 'bulan_tertentu', 'bulan_tertentu' => [6], 'subkategori_ref' => self::SUB,
        ], $penyusun)->assertCreated()->json('data');
        self::assertSame('700000000.00', $baris['total']);
        self::assertSame(700000000, $baris['bulan'][5]);
        self::assertSame(self::SUB, $baris['subkategori_ref']);

        // CALC-04: investasi non-tanaman masuk CAPEX (C4), bukan OPEX dan bukan laba rugi.
        $ho = collect($this->getJson("/api/v1/versi/{$versi}/unit", $penyusun)->assertOk()->json('data.unit'))
            ->firstWhere('unit_kode', 'HO');
        self::assertSame('700000000.00', $ho['capex']);
        self::assertSame('0', $ho['opex']);
        self::assertNull($ho['laba']);
    }

    public function test_srs30_arus_kas_memisah_opex_dan_capex_dengan_subtotal(): void
    {
        [$versi, $header] = $this->berlaku();
        $data = $this->getJson('/api/v1/laporan/arus-kas?tahun=2026&filter=kebun:KP&bulan_sd=2', $header)
            ->assertOk()->json('data');
        $biaya = collect($data['bagian'])->firstWhere('kode', 'biaya')['baris'];
        $kode = array_column($biaya, 'kode');
        self::assertContains('subtotal_opex', $kode);
        self::assertContains('subtotal_capex', $kode);
        self::assertSame('total_biaya', end($kode));
        // Subtotal OPEX mendahului subtotal CAPEX; total biaya = OPEX + CAPEX.
        self::assertLessThan(array_search('subtotal_capex', $kode, true), array_search('subtotal_opex', $kode, true));
        $cari = fn (string $k): array => collect($biaya)->firstWhere('kode', $k);
        self::assertSame('60000', $cari('subtotal_opex')['setahun']);
        self::assertSame('0', $cari('subtotal_capex')['setahun']);
        self::assertSame('60000', $cari('total_biaya')['setahun']);
        // CAPEX tetap mengurangi posisi cash (BR-HIT-07).
        self::assertSame('posisi_cash', $data['bagian'][2]['kode']);
    }

    public function test_mcp13_realisasi_pendapatan_lain_ternak_dan_beban_bunga_dari_mekari(): void
    {
        [, $header] = $this->berlaku();
        foreach ([['101', self::KP, 'pendapatan_tbs'], ['103', self::KP, 'pendapatan_lain'],
            ['104', self::TERNAK, 'pendapatan_ternak'], ['105', self::HO, 'beban_bunga']] as [$akun, $unit, $jenis]) {
            $this->app['auth']->forgetGuards();
            $this->putJson('/api/v1/mekari/pemetaan',
                ['unit_ref' => $unit, 'akun_id' => $akun, 'jenis' => $jenis, 'aktif' => true],
                $this->token('MANAJER_KEUANGAN'))->assertOk();
        }
        // ENT-32: pos anggaran pemetaan mengikuti jenis (K-36).
        self::assertSame(['101' => 'P1', '103' => 'P2', '104' => 'P3', '105' => 'B3'],
            DB::table('mekari_pemetaan')->orderBy('akun_id')->pluck('pos_anggaran_kode', 'akun_id')->all());

        $this->app['auth']->forgetGuards();
        $header = $this->token('MANAJER_KEUANGAN');
        $data = $this->getJson('/api/v1/laporan/arus-kas?tahun=2026&bulan_sd=1', $header)->assertOk()->json('data');
        $pendapatan = collect(collect($data['bagian'])->firstWhere('kode', 'pendapatan')['baris']);
        self::assertSame('250', $pendapatan->firstWhere('kode', 'P2')['bulan'][0]['realisasi']);
        self::assertSame('800', $pendapatan->firstWhere('kode', 'P3')['bulan'][0]['realisasi']);
        // Akun beban dibalik agar realisasi beban bunga bernilai positif.
        $biaya = collect(collect($data['bagian'])->firstWhere('kode', 'biaya')['baris']);
        self::assertSame('600', $biaya->firstWhere('kode', 'HBB')['bulan'][0]['realisasi']);
        // Total pendapatan memuat P2 dan P3 (K-36).
        self::assertSame('2050', $pendapatan->firstWhere('kode', 'total_pendapatan')['bulan'][0]['realisasi']);
    }

    public function test_fr_lap_01_dasbor_mengirim_opex_capex_cop_dan_ebitda(): void
    {
        [, $header] = $this->berlaku();
        $total = $this->getJson('/api/v1/laporan/dasbor?tahun=2026', $header)->assertOk()->json('data.total');
        foreach (['kg', 'pendapatan', 'opex', 'capex', 'cop_kebun', 'hpp_lapangan', 'ebitda',
            'laba_sebelum_penyusutan_pajak', 'belum_terpetakan'] as $kunci) {
            self::assertArrayHasKey($kunci, $total);
        }
        self::assertSame('0', $total['capex']);
        // CALC-10: kelompok TM belum punya pos anggaran, jadi tidak masuk total pos mana pun
        // melainkan baris `belum_terpetakan`.
        self::assertSame('0', $total['opex']);
        self::assertSame('60000.00', $total['belum_terpetakan']);
        self::assertSame('60000.00', $total['biaya']);
    }

    private function buka(): array
    {
        config(['mcp.fake' => true]);
        $header = $this->token('MANAJER_KEUANGAN');
        $this->postJson('/api/v1/tahun', ['tahun' => 2027], $header)->assertCreated();

        return [DB::table('rkap_versi')->value('id'), $header];
    }

    /** Versi Berlaku 2026 dengan satu baris biaya TM di KP, unit ternak, dan HO. */
    private function berlaku(): array
    {
        config(['mcp.fake' => true, 'rkap_auth.driver' => 'fake']);
        $this->travelTo(now()->setDate(2026, 11, 27));
        $oleh = (string) Str::uuid();
        $tahun = KonteksRkap::kolom($oleh);
        DB::table('tahun_anggaran')->insert([...$tahun, 'tahun' => 2026, 'status' => 'dibuka', 'dibuka_pada' => now()]);
        $v = KonteksRkap::kolom($oleh);
        DB::table('rkap_versi')->insert([...$v, 'tahun_anggaran_id' => $tahun['id'], 'kode' => 'v0',
            'status' => 'disahkan', 'disahkan_pada' => now()]);
        $kp = PenyusunanRkap::buatUnit($v['id'], self::KP, 'KP', 'KP', 'kebun', $oleh);
        PenyusunanRkap::buatUnit($v['id'], self::TERNAK, 'KP-Ternak', 'KP', 'ternak', $oleh);
        PenyusunanRkap::buatUnit($v['id'], self::HO, 'HO', 'HO', 'ho', $oleh);
        $g = DB::table('kelompok_kegiatan as g')->join('pusat_biaya as p', 'p.id', '=', 'g.pusat_biaya_id')
            ->where('p.rkap_unit_id', $kp)->where('p.kode', 'TM')->value('g.id');
        $b = KonteksRkap::kolom($oleh);
        DB::table('baris_rincian')->insert([...$b, 'kelompok_id' => $g, 'uraian' => 'Biaya uji', 'total' => 60000,
            'metode_fasing' => 'rata', 'subkategori_ref' => self::SUB, 'subkategori_nama' => 'TANAMAN MENGHASILKAN']);
        foreach (range(1, 12) as $m) {
            DB::table('baris_bulan')->insert([...KonteksRkap::kolom($oleh), 'baris_id' => $b['id'], 'bulan' => $m, 'nilai' => 5000]);
        }

        return [$v['id'], $this->token('MANAJER_KEUANGAN')];
    }

    private function token(string $peran, array $unit = []): array
    {
        $id = (string) Str::uuid();
        $u = PenggunaSesi::create(['pdo_user_id' => $id, 'email' => "$id@rkap.test", 'nama' => $peran,
            'peran' => $peran, 'unit_refs' => $unit, 'diperbarui_pada' => now()]);

        return ['Authorization' => 'Bearer '.$u->createToken(Otentikasi::namaToken(), ['*'], now()->addHour())->plainTextToken];
    }
}
