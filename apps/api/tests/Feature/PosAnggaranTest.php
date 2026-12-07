<?php

namespace Tests\Feature;

use App\Auth\Otentikasi;
use App\Domain\Hitung\PosAnggaran;
use App\Models\PenggunaSesi;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

// S1-01: ENT-35, ENT-06/09/23, SRS-09, SRS-09a, SRS-33 (7), API-71, ERR-RKP-04.
final class PosAnggaranTest extends TestCase
{
    use RefreshDatabase;

    private const KP = '00000000-0000-4000-8000-000000000001';

    protected function beforeRefreshingDatabase(): void
    {
        $this->withoutMockingConsoleOutput();
    }

    public function test_ent35_seeder_memuat_seluruh_pos_br_str_01(): void
    {
        self::assertSame(17, DB::table('pos_anggaran')->count());
        self::assertSame(
            ['P1', 'P2', 'P3', 'A1', 'A2', 'A3', 'A4', 'A5', 'A6', 'T', 'B1', 'B2', 'B3', 'C1', 'C2', 'C3', 'C4'],
            DB::table('pos_anggaran')->orderBy('urutan')->pluck('kode')->all(),
        );
        self::assertSame('capex', DB::table('pos_anggaran')->where('kode', 'C4')->value('golongan'));
        // ENT-23: templat biaya umum kelompok 4–6 → A5; lainnya → A6.
        self::assertSame(['A5'], DB::table('templat_biaya_umum')->whereBetween('kelompok_no', [4, 6])
            ->distinct()->pluck('pos_anggaran_kode')->all());
        self::assertSame(['A6'], DB::table('templat_biaya_umum')->whereNotBetween('kelompok_no', [4, 6])
            ->distinct()->pluck('pos_anggaran_kode')->all());
    }

    public function test_srs09a_pemetaan_default_pemeliharaan_tm_dan_pusat_biaya_lain(): void
    {
        // Pemeliharaan TM mengikuti master kegiatan: pupuk & jangkos → A3; jalan & parit → A5; lainnya → A4.
        self::assertSame('A3', PosAnggaran::bawaan('TM', 'A3'));
        self::assertSame('A5', PosAnggaran::bawaan('TM', 'A5'));
        self::assertSame('A4', PosAnggaran::bawaan('TM', 'A4'));
        self::assertNull(PosAnggaran::bawaan('TM'));
        self::assertSame('A1', PosAnggaran::bawaan('PNN'));
        self::assertSame('A2', PosAnggaran::bawaan('ANG'));
        self::assertSame('A2', PosAnggaran::bawaan('TRK'));
        self::assertSame('A6', PosAnggaran::bawaan('GSK'));
        self::assertSame('A5', PosAnggaran::bawaan('BUM', null, 5));
        self::assertSame('A6', PosAnggaran::bawaan('BUM', null, 7));
        self::assertSame('T', PosAnggaran::bawaan('TRN'));
        self::assertSame(['B1', 'B2', 'B3'], array_map(PosAnggaran::bawaan(...), ['HGS', 'HBU', 'HBB']));
        self::assertSame(['C1', 'C1', 'C1', 'C2', 'C3', 'C4'],
            array_map(PosAnggaran::bawaan(...), ['TBM1', 'TBM2', 'TBM3', 'BIB', 'INV', 'INN']));
        self::assertSame(['P2', 'P3'], array_map(PosAnggaran::bawaan(...), ['PDL', 'PTR']));
    }

    /**
     * S2-11, SRS-09a — nama kegiatan Pemeliharaan TM menentukan pos defaultnya (S1-01 butir 4).
     * Inilah yang membuat kelompok TM tidak lagi masuk `belum_terpetakan`.
     */
    public function test_s2_11_pos_default_kegiatan_tm_dari_namanya(): void
    {
        foreach (['Memupuk NPK 13-6-27-4', 'Pemupukan SM I', 'Bahan : Dolomit  (pupuk)', '- Serak Jangkos'] as $nama) {
            self::assertSame('A3', PosAnggaran::bawaanKegiatanTm($nama), $nama);
        }
        foreach (['Pemeliharaan Jalan Manual', 'Cuci Parit Mekanis', 'Bahan gorong gorong', 'Titi Panen'] as $nama) {
            self::assertSame('A5', PosAnggaran::bawaanKegiatanTm($nama), $nama);
        }
        foreach (['Gaji Mandor Pemeliharaan', 'Tunas Pokok', 'Babat Gawangan', 'Sensus Pokok', ''] as $nama) {
            self::assertSame('A4', PosAnggaran::bawaanKegiatanTm($nama), $nama);
        }
        // Pos hasil aturan ini mengalir ke kelompok lewat PosAnggaran::bawaan('TM', …).
        self::assertSame('A3', PosAnggaran::bawaan('TM', PosAnggaran::bawaanKegiatanTm('Memupuk Urea')));
    }

    public function test_err_rkp_04_pos_pendapatan_hanya_untuk_pdl_dan_ptr(): void
    {
        self::assertTrue(PosAnggaran::sesuaiPusat('PDL', 'P2'));
        self::assertTrue(PosAnggaran::sesuaiPusat('PTR', 'P3'));
        self::assertFalse(PosAnggaran::sesuaiPusat('PDL', 'A1'));
        self::assertFalse(PosAnggaran::sesuaiPusat('TM', 'P2'));
        self::assertTrue(PosAnggaran::sesuaiPusat('TM', null));
    }

    public function test_srs09_pusat_biaya_unit_kebun_dan_ho_mendapat_pos_default(): void
    {
        [$versi] = $this->buka();
        $kebun = DB::table('rkap_unit')->where('rkap_versi_id', $versi)->where('unit_kode', 'KP')->value('id');
        $pos = $this->posPerPusat($kebun);
        self::assertSame('A1', $pos['PNN']);
        self::assertSame('A2', $pos['ANG']);
        self::assertSame('A2', $pos['TRK']);
        self::assertSame('C1', $pos['TBM1']);
        self::assertSame('C2', $pos['BIB']);
        self::assertSame('C4', $pos['INN']);
        self::assertSame('P2', $pos['PDL']);
        // SRS-09a: kelompok Pemeliharaan TM menunggu pos dari master kegiatan.
        self::assertNull($pos['TM']);
        // SRS-09: unit kebun tidak lagi memiliki pusat biaya Ternak (K-35, BR-TRK-01).
        self::assertArrayNotHasKey('TRN', $pos);

        $ho = DB::table('rkap_unit')->where('rkap_versi_id', $versi)->where('unit_kode', 'HO')->value('id');
        self::assertSame(['HBB' => 'B3', 'HBU' => 'B2', 'HGS' => 'B1', 'INN' => 'C4'], $this->posPerPusat($ho));
    }

    public function test_api71_hanya_admin_diaudit_dan_menolak_pos_pendapatan(): void
    {
        [$versi] = $this->buka();
        $kelompok = DB::table('kelompok_kegiatan as g')->join('pusat_biaya as p', 'p.id', '=', 'g.pusat_biaya_id')
            ->join('rkap_unit as u', 'u.id', '=', 'p.rkap_unit_id')
            ->where('u.rkap_versi_id', $versi)->where('u.unit_kode', 'KP')->where('p.kode', 'TM')->value('g.id');
        $path = "/api/v1/kelompok/{$kelompok}/pos-anggaran";

        // API-71: hanya ADMIN.
        auth()->forgetGuards();
        $keuangan = $this->header('MANAJER_KEUANGAN');
        $this->getJson($path, $keuangan)->assertForbidden();
        $this->putJson($path, ['pos_anggaran_kode' => 'A3'], $keuangan)->assertForbidden();

        auth()->forgetGuards();
        $admin = $this->header('ADMIN');
        $this->getJson($path, $admin)->assertOk()->assertJsonPath('data.pos_anggaran_kode', null);
        $this->putJson($path, ['pos_anggaran_kode' => 'P2'], $admin)
            ->assertUnprocessable()->assertJsonPath('error.code', 'ERR-RKP-04');
        $this->putJson($path, ['pos_anggaran_kode' => 'A3'], $admin)
            ->assertOk()->assertJsonPath('data.pos_anggaran_kode', 'A3');
        $this->assertDatabaseHas('audit_log', ['objek_jenis' => 'kelompok_kegiatan', 'objek_id' => $kelompok, 'aksi' => 'ubah-pos-anggaran']);
        $this->assertDatabaseHas('kelompok_kegiatan', ['id' => $kelompok, 'pos_anggaran_kode' => 'A3']);

        DB::table('rkap_versi')->where('id', $versi)->update(['status' => 'diajukan']);
        $this->putJson($path, ['pos_anggaran_kode' => 'A4'], $admin)
            ->assertStatus(409)->assertJsonPath('error.code', 'ERR-RKP-01');
    }

    public function test_srs33_syarat_7_unit_tidak_siap_tanpa_pos_anggaran(): void
    {
        [$versi, $header] = $this->buka();
        $unit = DB::table('rkap_unit')->where('rkap_versi_id', $versi)->where('unit_kode', 'HO')->value('id');
        $pusat = DB::table('pusat_biaya')->where('rkap_unit_id', $unit)->where('kode', 'HGS')->value('id');
        DB::table('kelompok_kegiatan')->where('pusat_biaya_id', $pusat)->update(['pos_anggaran_kode' => null]);
        $temuan = $this->getJson("/api/v1/versi/{$versi}/unit/HO/validasi", $header)->assertOk()->json('data');
        self::assertSame('draf', $temuan['status_siap']);
        self::assertTrue(collect($temuan['temuan'])->contains(fn (array $t): bool => str_contains($t['pesan'], 'pos anggaran belum ditetapkan')));

        DB::table('kelompok_kegiatan')->where('pusat_biaya_id', $pusat)->update(['pos_anggaran_kode' => 'B1']);
        $temuan = $this->getJson("/api/v1/versi/{$versi}/unit/HO/validasi", $header)->assertOk()->json('data');
        self::assertFalse(collect($temuan['temuan'])->contains(fn (array $t): bool => str_contains($t['pesan'], 'pos anggaran belum ditetapkan')));
    }

    /** @return array<string, string|null> */
    private function posPerPusat(string $unit): array
    {
        return DB::table('kelompok_kegiatan as g')->join('pusat_biaya as p', 'p.id', '=', 'g.pusat_biaya_id')
            ->where('p.rkap_unit_id', $unit)->orderBy('p.kode')->pluck('g.pos_anggaran_kode', 'p.kode')->all();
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

    private function header(string $peran, array $unit = []): array
    {
        $sesi = PenggunaSesi::create([
            'pdo_user_id' => Str::uuid(), 'nama' => 'Penguji', 'email' => Str::uuid().'@rkap.test',
            'peran' => $peran, 'unit_refs' => $unit, 'diperbarui_pada' => now(),
        ]);

        return ['Authorization' => 'Bearer '.$sesi->createToken(Otentikasi::namaToken(), expiresAt: now()->addHour())->plainTextToken];
    }
}
