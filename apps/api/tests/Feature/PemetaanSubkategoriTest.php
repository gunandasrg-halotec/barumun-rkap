<?php

namespace Tests\Feature;

use App\Auth\Otentikasi;
use App\Domain\Hitung\MesinAnggaran;
use App\Models\PenggunaSesi;
use App\Services\KonteksRkap;
use App\Services\PaguRkap;
use App\Services\PenyusunanRkap;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

// FR-PDO-06, BR-PGU-05, SRS-38, CALC-11, API-33..35, K-39.
final class PemetaanSubkategoriTest extends TestCase
{
    use RefreshDatabase;

    private const KP = '00000000-0000-4000-8000-000000000001';

    private const LAMA = '00000000-0000-4000-8000-000000000100';

    private const BARU = '00000000-0000-4000-8000-000000000101';

    protected function beforeRefreshingDatabase(): void
    {
        $this->withoutMockingConsoleOutput();
    }

    public function test_memindahkan_subkategori_pada_versi_berlaku_tanpa_mengubah_nilai_anggaran(): void
    {
        config(['mcp.fake' => true]);
        $oleh = (string) Str::uuid();
        [$versi, $baris] = $this->rkapBerlaku($oleh, 120);

        // API-33: sub-kategori tujuan muncul sebagai belum dianggarkan, baris tampil dengan nilainya.
        $layar = $this->getJson('/api/v1/pemetaan?tahun=2027&unit=KP', $this->token('MANAJER_KEUANGAN'))
            ->assertOk()
            ->assertJsonPath('data.baris.0.id', $baris)
            ->assertJsonPath('data.baris.0.setahun', 120)
            ->json('data');
        self::assertArrayHasKey('kategori_nama', $layar['baris'][0]);
        self::assertContains(self::BARU, array_column($layar['belum_dianggarkan'], 'id'));
        self::assertNotContains(self::LAMA, array_column($layar['belum_dianggarkan'], 'id'));

        // API-35: pratinjau dampak tidak menyimpan apa pun.
        $this->getJson("/api/v1/pemetaan/baris/$baris/dampak?subkategori_ref=".self::BARU, $this->token('MANAJER_KEUANGAN'))
            ->assertOk()
            ->assertJsonPath('data.asal.setahun_sebelum', 120)
            ->assertJsonPath('data.asal.setahun_sesudah', 0)
            ->assertJsonPath('data.tujuan.setahun_sesudah', 120);
        self::assertSame(120, (int) DB::table('pagu')->where('subkategori_ref', self::LAMA)->sum('nilai'));

        $sebelum = (int) DB::table('pagu')->where('rkap_versi_id', $versi)->sum('nilai');

        // API-34
        $this->putJson("/api/v1/pemetaan/baris/$baris", ['subkategori_ref' => self::BARU,
            'alasan' => 'Biaya ini memang dipakai sub-kategori baru di PDO.'], $this->token('MANAJER_KEUANGAN'))
            ->assertOk();

        self::assertSame(0, DB::table('pagu')->where('subkategori_ref', self::LAMA)->count());
        self::assertSame(120, (int) DB::table('pagu')->where('subkategori_ref', self::BARU)->sum('nilai'));
        // BR-PGU-05: total anggaran unit tidak berubah.
        self::assertSame($sebelum, (int) DB::table('pagu')->where('rkap_versi_id', $versi)->sum('nilai'));
        self::assertSame(self::BARU, DB::table('baris_rincian')->where('id', $baris)->value('subkategori_ref'));
        self::assertSame(1, DB::table('audit_log')->where('objek_jenis', 'baris_rincian')
            ->where('aksi', 'pemetaan_subkategori')->count());

        // get_pagu (RKT-01) langsung mengikuti — cache dibatalkan (SRS-23).
        $pagu = app(PaguRkap::class)->baca('KP', 2027, 12, null);
        self::assertSame([self::BARU], array_column($pagu['baris'], 'subcategory_id'));
    }

    public function test_peran_lain_alasan_pendek_dan_versi_draf_ditolak(): void
    {
        config(['mcp.fake' => true]);
        $oleh = (string) Str::uuid();
        [$versi, $baris] = $this->rkapBerlaku($oleh, 60);
        $isi = ['subkategori_ref' => self::BARU, 'alasan' => 'Alasan yang cukup panjang untuk diterima.'];

        $this->putJson("/api/v1/pemetaan/baris/$baris", $isi, $this->token('MANAJER_KEBUN'))
            ->assertForbidden()->assertJsonPath('error.code', 'ERR-AUTH-02');
        $this->putJson("/api/v1/pemetaan/baris/$baris", [...$isi, 'alasan' => 'pendek'], $this->token('MANAJER_KEUANGAN'))
            ->assertStatus(422)->assertJsonPath('error.code', 'ERR-PMT-03');

        // Versi draf diubah lewat layar Rincian, bukan layar ini.
        DB::table('rkap_versi')->where('id', $versi)->update(['status' => 'draf', 'disahkan_pada' => null]);
        $this->putJson("/api/v1/pemetaan/baris/$baris", $isi, $this->token('MANAJER_KEUANGAN'))
            ->assertStatus(409)->assertJsonPath('error.code', 'ERR-PMT-01');
        $this->getJson('/api/v1/pemetaan?tahun=2027&unit=KP', $this->token('MANAJER_KEUANGAN'))
            ->assertStatus(409)->assertJsonPath('error.code', 'ERR-PMT-01');
    }

    /** @return array{0:string,1:string} [versi_id, baris_id] */
    private function rkapBerlaku(string $oleh, int $nominal): array
    {
        $tahun = KonteksRkap::kolom($oleh);
        DB::table('tahun_anggaran')->insert([...$tahun, 'tahun' => 2027, 'status' => 'dibuka', 'dibuka_pada' => now()]);
        $versi = KonteksRkap::kolom($oleh);
        DB::table('rkap_versi')->insert([...$versi, 'tahun_anggaran_id' => $tahun['id'], 'kode' => 'v0', 'status' => 'draf']);

        $unit = PenyusunanRkap::buatUnit($versi['id'], self::KP, 'KP', 'KP', 'kebun', $oleh);
        $pusat = DB::table('pusat_biaya')->where('rkap_unit_id', $unit)->where('kode', 'TM')->value('id');
        $kelompok = DB::table('kelompok_kegiatan')->where('pusat_biaya_id', $pusat)->value('id');
        $baris = KonteksRkap::kolom($oleh);
        DB::table('baris_rincian')->insert([...$baris, 'kelompok_id' => $kelompok, 'uraian' => 'Biaya uji',
            'total' => $nominal, 'metode_fasing' => 'rata', 'subkategori_ref' => self::LAMA,
            'subkategori_nama' => 'TANAMAN MENGHASILKAN']);
        foreach (MesinAnggaran::fasing($nominal, 'rata') as $i => $nilai) {
            DB::table('baris_bulan')->insert([...KonteksRkap::kolom($oleh), 'baris_id' => $baris['id'],
                'bulan' => $i + 1, 'nilai' => $nilai]);
        }

        app(PaguRkap::class)->materialisasi((object) ['id' => $versi['id']], $oleh);
        DB::table('rkap_versi')->where('id', $versi['id'])->update(['status' => 'disahkan', 'disahkan_pada' => now()]);

        return [$versi['id'], $baris['id']];
    }

    /** @return array<string,string> */
    private function token(string $peran): array
    {
        $this->app['auth']->forgetGuards();
        $sesi = PenggunaSesi::create(['pdo_user_id' => (string) Str::uuid(), 'nama' => $peran,
            'email' => strtolower($peran).'@rkap.test', 'peran' => $peran, 'unit_refs' => [self::KP],
            'diperbarui_pada' => now()]);

        return ['Authorization' => 'Bearer '.$sesi->createToken(Otentikasi::namaToken(), expiresAt: now()->addHour())->plainTextToken];
    }
}
