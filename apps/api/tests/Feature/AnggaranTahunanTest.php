<?php

namespace Tests\Feature;

use App\Auth\Otentikasi;
use App\Domain\Hitung\MesinAnggaran;
use App\Models\PenggunaSesi;
use App\Services\KonteksRkap;
use App\Services\LembarEksporRkap;
use App\Services\PenyusunanRkap;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Laravel\Sanctum\PersonalAccessToken;
use Tests\TestCase;

// S1-05: API-70, SRS-37, CALC-10, FR-LAP-08, BR-STR-01/02, BR-HO-01, BR-TRK-01.
final class AnggaranTahunanTest extends TestCase
{
    use RefreshDatabase;

    private const KP = '00000000-0000-4000-8000-000000000001';

    private const BN = '00000000-0000-4000-8000-000000000002';

    private const JM = '00000000-0000-4000-8000-000000000003';

    private const TERNAK = '00000000-0000-4000-8000-000000000007';

    private const HO = '00000000-0000-4000-8000-000000000006';

    private const SUB = '00000000-0000-4000-8000-000000000100';

    private string $versi = '';

    protected function beforeRefreshingDatabase(): void
    {
        $this->withoutMockingConsoleOutput();
    }

    public function test_api70_tampilan_pos_memuat_urutan_br_str_01_dan_ukuran_turunan(): void
    {
        $header = $this->siapkan();
        $data = $this->getJson('/api/v1/laporan/anggaran-tahunan?tahun=2026', $header)->assertOk()->json('data');

        self::assertSame(['P1', 'P2', 'P3', 'A1', 'A2', 'A3', 'A4', 'A5', 'A6', 'T', 'B1', 'B2', 'B3', 'C1', 'C2', 'C3', 'C4'],
            array_column($data['pos'], 'kode'));
        $pos = array_column($data['pos'], null, 'kode');
        // P1 = 1.000 kg × Rp 2.000 (CALC-07); A1 = Rp 600.000; C1 = Rp 240.000.
        self::assertSame('2000000.00', $pos['P1']['nilai']);
        self::assertSame('600000.00', $pos['A1']['nilai']);
        self::assertSame('240000.00', $pos['C1']['nilai']);
        // CALC-10: Rp/ha memakai luas TM (A) dan luas TBM (C1); Rp/kg memakai kg unit.
        self::assertSame('60000', $pos['A1']['rp_ha']);
        self::assertSame('600.00', $pos['A1']['rp_kg']);
        self::assertSame('48000', $pos['C1']['rp_ha']);
        self::assertSame('30.00', $pos['A1']['persen_pendapatan']);
        // Pos tanpa nilai tetap dikirim dengan nilai 0 dan terisi: false (SRS-37).
        self::assertSame('0', $pos['B2']['nilai']);
        self::assertFalse($pos['B2']['terisi']);
        self::assertTrue($pos['A1']['terisi']);

        // Baris hasil CALC-10 / BR-HIT-07.
        self::assertSame('2000000.00', $data['hasil']['pendapatan']);
        self::assertSame('900000.00', $data['hasil']['biaya_produksi_kebun']);
        self::assertSame('1100000.00', $data['hasil']['laba_kotor_kebun']);
        self::assertSame('1050000.00', $data['hasil']['ebitda']);
        self::assertSame('290000.00', $data['hasil']['capex']);

        // Blok asumsi dan KPI (SRS-37, BR-STR-02).
        self::assertSame('10.000000', $data['asumsi']['luas_tm']);
        self::assertSame('1000', $data['asumsi']['produksi_kg']);
        self::assertSame('2000.000000', $data['asumsi']['harga_tbs']['KP']);
        // BR-HIT-06: COP kebun = A1..A6 ÷ kg; HPP lapangan = (TM + Panen + Angkutan) ÷ kg —
        // keduanya sama pada fixture ini karena belum ada biaya A5/A6.
        self::assertSame('900.00', $data['kpi']['cop_kebun']);
        self::assertSame('900.00', $data['kpi']['hpp_lapangan']);
        self::assertSame('2000.00', $data['kpi']['harga_jual']);
        self::assertSame('29000', $data['kpi']['capex_per_ha']);
        // K-37: target belum ditetapkan di fixture ini.
        self::assertNull($data['kpi']['potongan_sortasi_persen']['anggaran']);
        self::assertNull($data['kpi']['potongan_sortasi_persen']['realisasi']);
    }

    public function test_api70_aturan_pos_per_filter_srs37(): void
    {
        $header = $this->siapkan();
        $ambil = fn (string $filter): array => array_column(
            $this->getJson('/api/v1/laporan/anggaran-tahunan?tahun=2026&filter='.$filter, $header)->assertOk()->json('data.pos'), 'kode');

        self::assertSame(['B1', 'B2', 'B3', 'C4'], $ambil('ho'));
        self::assertSame(['P3', 'T', 'C4'], $ambil('ternak'));
        // Unit kebun: tanpa B, T, dan C3.
        self::assertSame(['P1', 'P2', 'A1', 'A2', 'A3', 'A4', 'A5', 'A6', 'C1', 'C2', 'C4'], $ambil('unit:KP'));
        // Kebun: seperti unit kebun ditambah C3 proyek di lokasinya (K-17).
        self::assertSame(['P1', 'P2', 'A1', 'A2', 'A3', 'A4', 'A5', 'A6', 'C1', 'C2', 'C3', 'C4'], $ambil('kebun:BN'));

        // EBITDA hanya pada filter=semua (SRS-37).
        self::assertNull($this->getJson('/api/v1/laporan/anggaran-tahunan?tahun=2026&filter=unit:KP', $header)
            ->json('data.hasil.ebitda'));
        self::assertNotNull($this->getJson('/api/v1/laporan/anggaran-tahunan?tahun=2026', $header)->json('data.hasil.ebitda'));
        // BR-HO-01: Head Office tidak punya baris laba.
        self::assertNull($this->getJson('/api/v1/laporan/anggaran-tahunan?tahun=2026&filter=ho', $header)
            ->json('data.hasil.laba_kotor_kebun'));
    }

    public function test_api70_rinci_dikelompokkan_per_item_biaya_dengan_unit_di_bawahnya(): void
    {
        $header = $this->siapkan();
        $rinci = $this->getJson('/api/v1/laporan/anggaran-tahunan?tahun=2026&rinci=A1', $header)
            ->assertOk()->assertJsonPath('data.rinci.pos', 'A1')->json('data.rinci.item');

        self::assertCount(1, $rinci);
        self::assertSame('Panen', $rinci[0]['pusat_biaya']);
        self::assertSame('600000.00', $rinci[0]['nilai']);
        // Unit menjadi rincian di bawah item (FR-LAP-08).
        self::assertSame([['unit' => 'BN', 'nilai' => '200000.00'], ['unit' => 'KP', 'nilai' => '400000.00']],
            collect($rinci[0]['unit'])->sortBy('unit')->values()->all());
        $this->getJson('/api/v1/laporan/anggaran-tahunan?tahun=2026&filter=ho&rinci=A1', $header)->assertNotFound();
    }

    public function test_api70_tampilan_unit_mengirim_rp_ha_dan_rp_kg_per_unit(): void
    {
        $header = $this->siapkan();
        $data = $this->getJson('/api/v1/laporan/anggaran-tahunan?tahun=2026&tampilan=unit', $header)->assertOk()->json('data');
        $a1 = collect($data['pos'])->firstWhere('kode', 'A1');
        $sel = collect($a1['unit'])->keyBy('unit');

        self::assertSame('400000.00', $sel['KP']['nilai']);
        self::assertSame('66667', $sel['KP']['rp_ha']);
        self::assertSame('571.43', $sel['KP']['rp_kg']);
        // Unit tanpa nilai tetap dikirim dengan terisi: false (SRS-37).
        self::assertFalse($sel['HO']['terisi']);
        self::assertSame('0', $sel['HO']['nilai']);
        self::assertNull($sel['HO']['rp_kg']);
        // Kolom total memuat % pendapatan.
        self::assertSame('30.00', $a1['persen_pendapatan']);

        // tampilan=unit hanya untuk filter semua atau satu kebun.
        $this->getJson('/api/v1/laporan/anggaran-tahunan?tahun=2026&tampilan=unit&filter=ho', $header)->assertStatus(422);
    }

    public function test_api70_tampilan_bulan_dan_cakupan_unit_serta_versi_draf(): void
    {
        $header = $this->siapkan();
        $bulan = collect($this->getJson('/api/v1/laporan/anggaran-tahunan?tahun=2026&tampilan=bulan', $header)
            ->assertOk()->json('data.pos'))->firstWhere('kode', 'A1');
        self::assertCount(12, $bulan['bulan']);
        self::assertSame(600000, array_sum($bulan['bulan']));

        // SRS-07: cakupan unit dibatasi untuk peran tanpa akses semua unit. Manajer Kebun
        // berkedudukan di HO dan lintas unit (X-07), jadi ia melihat seluruh unit; yang dibatasi
        // adalah peran yang memang terikat satu kebun.
        $this->app['auth']->forgetGuards();
        $kebun = $this->token('MANAJER_KEBUN', [self::KP]);
        $data = $this->getJson('/api/v1/laporan/anggaran-tahunan?tahun=2026', $kebun)->assertOk()->json('data');
        self::assertContains('KP', array_column($data['unit'], 'unit'));
        self::assertGreaterThan(1, count($data['unit']));

        // SRS-37: versi Draf dipakai bila belum ada versi Berlaku, dengan label_versi.
        DB::table('rkap_versi')->where('id', $this->versi)->update(['status' => 'draf', 'disahkan_pada' => null]);
        $this->app['auth']->forgetGuards();
        $this->getJson('/api/v1/laporan/anggaran-tahunan?tahun=2026', $this->token('MANAJER_KEUANGAN'))
            ->assertOk()->assertJsonPath('data.label_versi', 'Draf — belum disahkan');
        $this->app['auth']->forgetGuards();
        $this->getJson('/api/v1/laporan/anggaran-tahunan?tahun=2026', $this->token('STAFF_KEUANGAN'))
            ->assertOk()->assertJsonPath('data.versi', null)->assertJsonCount(0, 'data.unit');
    }

    public function test_api65_ekspor_anggaran_tahunan_per_lembar(): void
    {
        $header = $this->siapkan();
        $lembar = app(LembarEksporRkap::class)->anggaranTahunan(
            $this->permintaan($header), ['tahun' => 2026]);

        $nama = array_keys($lembar);
        self::assertSame('Konsolidasi', $nama[0]);
        // Kebun dengan lebih dari satu unit mendapat lembar sendiri, lalu lembar per unit.
        self::assertSame('Kebun BN', $nama[1]);
        self::assertContains('KP KP', $nama);
        self::assertContains('HO HO', $nama);
        foreach ($nama as $n) {
            self::assertLessThanOrEqual(31, mb_strlen($n));
        }
        self::assertSame(['Pos', 'Uraian', 'Rp setahun', 'Rp/ha TM', 'Rp/kg TBS', '% pendapatan'], $lembar['Konsolidasi'][0]);
        $uraian = array_column($lembar['Konsolidasi'], 1);
        self::assertContains('PENDAPATAN', $uraian);
        self::assertContains('CAPEX — tidak masuk laba rugi', $uraian);
        self::assertContains('Total CAPEX', $uraian);
        // Rincian `unit › pusat biaya › kelompok` di bawah pos.
        self::assertContains('   KP › Panen › Panen', $uraian);
    }

    /** RKAP 2026 Berlaku: KP & BN berproduksi, proyek BN, unit ternak, dan HO. */
    private function siapkan(): array
    {
        config(['mcp.fake' => true, 'rkap_auth.driver' => 'fake']);
        $this->travelTo(now()->setDate(2026, 11, 27));
        $oleh = (string) Str::uuid();
        $tahun = KonteksRkap::kolom($oleh);
        DB::table('tahun_anggaran')->insert([...$tahun, 'tahun' => 2026, 'status' => 'dibuka', 'dibuka_pada' => now()]);
        $v = KonteksRkap::kolom($oleh);
        $this->versi = $v['id'];
        DB::table('rkap_versi')->insert([...$v, 'tahun_anggaran_id' => $tahun['id'], 'kode' => 'v0',
            'status' => 'disahkan', 'disahkan_pada' => now()]);

        $kp = PenyusunanRkap::buatUnit($v['id'], self::KP, 'KP', 'KP', 'kebun', $oleh);
        $bn = PenyusunanRkap::buatUnit($v['id'], self::BN, 'BN', 'BN', 'kebun', $oleh);
        PenyusunanRkap::buatUnit($v['id'], self::TERNAK, 'KP-Ternak', 'KP', 'ternak', $oleh);
        PenyusunanRkap::buatUnit($v['id'], self::HO, 'HO', 'HO', 'ho', $oleh);
        $rpl = PenyusunanRkap::buatUnit($v['id'], self::JM, 'BN-RPL', 'BN', 'proyek', $oleh);

        // Areal: KP 6 ha TM + 5 ha TBM; BN 4 ha TM.
        foreach ([[self::KP, 'TM', '6'], [self::KP, 'TBM1', '5'], [self::BN, 'TM', '4']] as [$ref, $fase, $luas]) {
            DB::table('areal_statemen')->insert([...KonteksRkap::kolom($oleh), 'tahun_anggaran_id' => $tahun['id'],
                'unit_ref' => $ref, 'blok_ref' => $ref.$fase, 'blok_kode' => $fase, 'fase' => $fase,
                'luas_ha' => $luas, 'pokok' => 0, 'snapshot_pada' => now()]);
        }
        // Produksi: KP 700 kg, BN 300 kg (Januari), harga TBS Rp 2.000 per kebun.
        foreach ([[$kp, 700], [$bn, 300]] as [$unit, $kg]) {
            foreach (range(1, 12) as $m) {
                DB::table('produksi_rencana')->insert([...KonteksRkap::kolom($oleh), 'rkap_unit_id' => $unit,
                    'bulan' => $m, 'sebaran_persen' => $m === 1 ? '100.00' : '0.00', 'target_kg_ha' => 0, 'bjr' => 1,
                    'luas_tm' => 0, 'tandan' => 0, 'kg' => $m === 1 ? $kg : 0, 'hari_panen' => 25]);
            }
        }
        foreach (['KP' => '00000000-0000-4000-8000-000000000011', 'BN' => '00000000-0000-4000-8000-000000000012'] as $kebun => $ref) {
            DB::table('asumsi_tahunan')->insert([...KonteksRkap::kolom($oleh), 'tahun_anggaran_id' => $tahun['id'],
                'kunci' => 'harga_tbs', 'kebun_kode' => $kebun, 'kebun_ref' => $ref, 'nilai' => 2000, 'satuan' => 'Rp/kg']);
        }

        // Biaya: A1 (Panen) KP 400.000 & BN 200.000; A3 (TM pemupukan) KP 300.000;
        // B1 (HO gaji) HO 50.000; C1 (TBM) KP 240.000; C4 (INN) KP 50.000.
        foreach ([[$kp, 'PNN', 'A1', 400000], [$bn, 'PNN', 'A1', 200000], [$kp, 'TM', 'A3', 300000],
            [$kp, 'TBM1', 'C1', 240000], [$kp, 'INN', 'C4', 50000]] as [$unit, $pusat, $pos, $nilai]) {
            $this->baris($unit, $pusat, $pos, $nilai, $oleh);
        }
        $this->baris(DB::table('rkap_unit')->where('rkap_versi_id', $v['id'])->where('unit_kode', 'HO')->value('id'),
            'HGS', 'B1', 50000, $oleh);
        unset($rpl);

        return $this->token('MANAJER_KEUANGAN');
    }

    private function baris(string $unit, string $pusat, string $pos, int $nilai, string $oleh): void
    {
        $g = DB::table('kelompok_kegiatan as g')->join('pusat_biaya as p', 'p.id', '=', 'g.pusat_biaya_id')
            ->where('p.rkap_unit_id', $unit)->where('p.kode', $pusat)->value('g.id');
        DB::table('kelompok_kegiatan')->where('id', $g)->update(['pos_anggaran_kode' => $pos]);
        $b = KonteksRkap::kolom($oleh);
        DB::table('baris_rincian')->insert([...$b, 'kelompok_id' => $g, 'uraian' => $pusat.' uji', 'total' => $nilai,
            'metode_fasing' => 'rata', 'subkategori_ref' => self::SUB, 'subkategori_nama' => 'UJI']);
        foreach (MesinAnggaranBulan::rata($nilai) as $i => $v) {
            DB::table('baris_bulan')->insert([...KonteksRkap::kolom($oleh), 'baris_id' => $b['id'], 'bulan' => $i + 1, 'nilai' => $v]);
        }
    }

    private function permintaan(array $header): Request
    {
        $token = str_replace('Bearer ', '', $header['Authorization']);
        $user = PersonalAccessToken::findToken($token)?->tokenable;
        $request = Request::create('/', 'GET', ['tahun' => 2026]);
        $request->setUserResolver(fn () => $user);

        return $request;
    }

    private function token(string $peran, array $unit = []): array
    {
        $id = (string) Str::uuid();
        $u = PenggunaSesi::create(['pdo_user_id' => $id, 'email' => "$id@rkap.test", 'nama' => $peran,
            'peran' => $peran, 'unit_refs' => $unit, 'diperbarui_pada' => now()]);

        return ['Authorization' => 'Bearer '.$u->createToken(Otentikasi::namaToken(), ['*'], now()->addHour())->plainTextToken];
    }
}

/** Pembantu uji: bagi rata 12 bulan dengan metode sisa terbesar (CALC-05 b). */
final class MesinAnggaranBulan
{
    public static function rata(int $total): array
    {
        return MesinAnggaran::fasing($total, 'rata');
    }
}
