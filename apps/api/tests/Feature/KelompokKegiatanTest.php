<?php

namespace Tests\Feature;

use App\Auth\Otentikasi;
use App\Models\PenggunaSesi;
use App\Services\KonteksRkap;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * S2-06, K-42 — API-72: kelompok kegiatan dibuat dan dihapus lewat layar, dipilih dari master
 * kegiatan (FR-RKP-04, ENT-06, SRS-09a, ERR-RKP-01/02/05).
 */
final class KelompokKegiatanTest extends TestCase
{
    use RefreshDatabase;

    protected function beforeRefreshingDatabase(): void
    {
        $this->withoutMockingConsoleOutput();
    }

    public function test_s2_06_api72_membuat_kelompok_dari_master_dan_memakai_pos_default(): void
    {
        [$versi, $header] = $this->buka();
        $this->master();
        $pusat = $this->pusat($versi, 'KP', 'TM');

        $tersedia = $this->getJson("/api/v1/pusat-biaya/{$pusat}/kegiatan-tersedia", $header)->assertOk();
        $tersedia->assertJsonPath('data.pusat_biaya.kode', 'TM');
        // Pemeliharaan TM sudah punya kelompok bawaan bernama "Pemeliharaan TM"; kegiatan master
        // yang ditawarkan adalah yang belum dipakai, urut menurut kode.
        self::assertSame(['TM-JP', 'TM-PP'], array_column($tersedia->json('data.kegiatan'), 'kode'));

        $pupuk = collect($tersedia->json('data.kegiatan'))->firstWhere('kode', 'TM-PP');
        $hasil = $this->postJson("/api/v1/pusat-biaya/{$pusat}/kelompok", ['kegiatan_id' => $pupuk['id']], $header)
            ->assertCreated()->assertJsonPath('data.kelompok.nama', 'Pemupukan')
            ->assertJsonPath('data.kelompok.pos_anggaran_kode', 'A3');
        $kelompok = $hasil->json('data.kelompok.id');

        // Nama dan pos tidak diambil dari permintaan, melainkan dari master kegiatan.
        $baris = DB::table('kelompok_kegiatan')->where('id', $kelompok)->first();
        self::assertSame($pupuk['id'], $baris->kegiatan_id);
        self::assertSame('A3', $baris->pos_anggaran_kode);
        $this->assertDatabaseHas('audit_log', ['objek_jenis' => 'kelompok_kegiatan', 'objek_id' => $kelompok, 'aksi' => 'buat']);

        // Butir 3: kegiatan yang sama tidak dapat dipakai dua kali di satu pusat biaya.
        $this->postJson("/api/v1/pusat-biaya/{$pusat}/kelompok", ['kegiatan_id' => $pupuk['id']], $header)
            ->assertStatus(422)->assertJsonPath('error.code', 'ERR-HTTP-422');
        self::assertSame(['TM-JP'], array_column(
            $this->getJson("/api/v1/pusat-biaya/{$pusat}/kegiatan-tersedia", $header)->json('data.kegiatan'), 'kode'));

        // Butir 5: kelompok baru tampil kosong di pohon anggaran dan dapat diisi rincian.
        $pohon = $this->getJson("/api/v1/versi/{$versi}/unit/KP/pohon", $header)->assertOk()->json('data.pusat_biaya');
        $tm = collect($pohon)->firstWhere('kode', 'TM');
        self::assertSame(['Pemeliharaan TM', 'Pemupukan'], array_column($tm['kelompok'], 'nama'));
    }

    public function test_s2_06_api72_menolak_nama_bebas_dan_kegiatan_pusat_biaya_lain(): void
    {
        [$versi, $header] = $this->buka();
        $this->master();
        $pusat = $this->pusat($versi, 'KP', 'TM');
        $panen = DB::table('kegiatan')->where('kode', 'PN-BP')->value('id');

        // Kegiatan milik pusat biaya lain tidak boleh dipakai di sini.
        $this->postJson("/api/v1/pusat-biaya/{$pusat}/kelompok", ['kegiatan_id' => $panen], $header)
            ->assertStatus(422)->assertJsonPath('error.details.kegiatan_id.0',
                'Pilih kegiatan master pusat biaya ini yang belum dipakai.');

        // Tidak ada nama bebas: `nama` diabaikan, `kegiatan_id` wajib.
        $this->postJson("/api/v1/pusat-biaya/{$pusat}/kelompok", ['nama' => 'Kelompok karangan'], $header)
            ->assertStatus(422)->assertJsonStructure(['error' => ['details' => ['kegiatan_id']]]);
        self::assertFalse(DB::table('kelompok_kegiatan')->where('nama', 'Kelompok karangan')->exists());
    }

    public function test_s2_06_api72_tidak_untuk_pusat_biaya_templat_dan_nominal_bulanan(): void
    {
        [$versi, $header] = $this->buka();
        $this->master();
        foreach (['GSK', 'BUM', 'PDL'] as $kode) {
            $pusat = $this->pusat($versi, 'KP', $kode);
            $this->getJson("/api/v1/pusat-biaya/{$pusat}/kegiatan-tersedia", $header)
                ->assertStatus(422)->assertJsonPath('error.code', 'ERR-RKP-02');
        }
    }

    public function test_s2_06_api72_menghapus_kelompok_kosong_dan_menolak_yang_berisi(): void
    {
        [$versi, $header] = $this->buka();
        $this->master();
        $pusat = $this->pusat($versi, 'KP', 'TM');
        $pupuk = DB::table('kegiatan')->where('kode', 'TM-PP')->value('id');
        $kelompok = $this->postJson("/api/v1/pusat-biaya/{$pusat}/kelompok", ['kegiatan_id' => $pupuk], $header)
            ->assertCreated()->json('data.kelompok.id');

        $this->satuan();
        $this->postJson("/api/v1/kelompok/{$kelompok}/baris", [
            'uraian' => 'Urea', 'satuan_kode' => 'HA', 'sumber_volume' => 'manual', 'metode_fasing' => 'rata',
            'volume' => 2, 'tarif' => 1000, 'tarif_ditimpa' => true, 'alasan_tarif' => 'Harga uji',
        ], $header)->assertCreated();

        // ERR-RKP-05: kelompok berisi baris tidak dapat dihapus.
        $this->deleteJson("/api/v1/kelompok/{$kelompok}", [], $header)
            ->assertStatus(409)->assertJsonPath('error.code', 'ERR-RKP-05');
        $this->assertDatabaseHas('kelompok_kegiatan', ['id' => $kelompok]);

        $baris = DB::table('baris_rincian')->where('kelompok_id', $kelompok)->value('id');
        $this->deleteJson("/api/v1/baris/{$baris}", [], $header)->assertOk();
        $this->deleteJson("/api/v1/kelompok/{$kelompok}", [], $header)->assertOk();
        $this->assertDatabaseMissing('kelompok_kegiatan', ['id' => $kelompok]);
        $this->assertDatabaseHas('audit_log', ['objek_jenis' => 'kelompok_kegiatan', 'objek_id' => $kelompok, 'aksi' => 'hapus']);

        // Kegiatannya kembali tersedia sesudah kelompoknya dihapus.
        self::assertContains('TM-PP', array_column(
            $this->getJson("/api/v1/pusat-biaya/{$pusat}/kegiatan-tersedia", $header)->json('data.kegiatan'), 'kode'));
    }

    public function test_s2_06_api72_hanya_penyusun_pada_versi_yang_dapat_diubah(): void
    {
        [$versi, $header] = $this->buka();
        $this->master();
        $pusat = $this->pusat($versi, 'KP', 'TM');
        $pupuk = DB::table('kegiatan')->where('kode', 'TM-PP')->value('id');

        // Butir 4: peran tanpa hak menyusun ditolak 403.
        $direktur = $this->header('DIREKTUR_KEUANGAN');
        $this->app['auth']->forgetGuards();
        $this->postJson("/api/v1/pusat-biaya/{$pusat}/kelompok", ['kegiatan_id' => $pupuk], $direktur)->assertForbidden();
        $this->app['auth']->forgetGuards();

        // Versi terkunci: ERR-RKP-01, juga saat menghapus.
        $kelompok = $this->postJson("/api/v1/pusat-biaya/{$pusat}/kelompok", ['kegiatan_id' => $pupuk], $header)
            ->assertCreated()->json('data.kelompok.id');
        DB::table('rkap_versi')->where('id', $versi)->update(['status' => 'diajukan']);
        $jalan = DB::table('kegiatan')->where('kode', 'TM-JP')->value('id');
        $this->postJson("/api/v1/pusat-biaya/{$pusat}/kelompok", ['kegiatan_id' => $jalan], $header)
            ->assertStatus(409)->assertJsonPath('error.code', 'ERR-RKP-01');
        $this->deleteJson("/api/v1/kelompok/{$kelompok}", [], $header)
            ->assertStatus(409)->assertJsonPath('error.code', 'ERR-RKP-01');
    }

    /** ENT-06: kolom `kegiatan_id` dapat dipasang dan dicabut lagi. */
    public function test_s2_06_migrasi_kegiatan_id_dapat_dirollback(): void
    {
        $migrasi = require database_path('migrations/2026_12_07_000003_kelompok_dari_master_kegiatan.php');
        $migrasi->down();
        self::assertFalse(Schema::hasColumn('kelompok_kegiatan', 'kegiatan_id'));
        $migrasi->up();
        self::assertTrue(Schema::hasColumn('kelompok_kegiatan', 'kegiatan_id'));
    }

    /** Master kegiatan contoh: dua kegiatan TM yang belum dipakai dan satu kegiatan Panen. */
    private function master(): void
    {
        $oleh = (string) Str::uuid();
        $this->satuan();
        foreach ([['TM-PP', 'Pemupukan', 'TM', 'A3'], ['TM-JP', 'Pemeliharaan jalan & parit', 'TM', 'A5'],
            ['PN-BP', 'Biaya panen', 'PNN', 'A1']] as [$kode, $nama, $pusat, $pos]) {
            DB::table('kegiatan')->insert([...KonteksRkap::kolom($oleh), 'kode' => $kode, 'nama' => $nama,
                'pusat_biaya_kode' => $pusat, 'satuan_basis' => 'HA', 'aktif' => true, 'pos_anggaran_default' => $pos]);
        }
    }

    private function satuan(): void
    {
        DB::table('satuan')->insertOrIgnore([...KonteksRkap::kolom((string) Str::uuid()),
            'kode' => 'HA', 'nama' => 'Hektare', 'sinonim' => '[]']);
    }

    private function pusat(string $versi, string $unit, string $kode): string
    {
        return DB::table('pusat_biaya as p')->join('rkap_unit as u', 'u.id', '=', 'p.rkap_unit_id')
            ->where('u.rkap_versi_id', $versi)->where('u.unit_kode', $unit)->where('p.kode', $kode)->value('p.id');
    }

    private function buka(): array
    {
        config(['mcp.fake' => true]);
        $header = $this->header('MANAJER_KEUANGAN');
        $this->postJson('/api/v1/tahun', ['tahun' => 2027], $header)->assertCreated();

        return [DB::table('rkap_versi')->value('id'), $header];
    }

    private function header(string $peran): array
    {
        $sesi = PenggunaSesi::create([
            'pdo_user_id' => Str::uuid(), 'nama' => 'Penguji', 'email' => Str::uuid().'@rkap.test',
            'peran' => $peran, 'unit_refs' => [], 'diperbarui_pada' => now(),
        ]);

        return ['Authorization' => 'Bearer '.$sesi->createToken(Otentikasi::namaToken(), expiresAt: now()->addHour())->plainTextToken];
    }
}
