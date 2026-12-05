<?php

namespace Tests\Feature;

use App\Models\PenggunaSesi;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

// API-12, ENT-09, FR-DAT-04 — perintah isi master satuan.
final class IsiMasterDasarTest extends TestCase
{
    use RefreshDatabase;

    private const SUKSES = 0;

    private const GAGAL = 1;

    protected function beforeRefreshingDatabase(): void
    {
        $this->withoutMockingConsoleOutput();
    }

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutMockingConsoleOutput();
    }

    public function test_api12_menolak_tanpa_identitas(): void
    {
        [$kode, $keluaran] = $this->jalankan([]);

        self::assertSame(self::GAGAL, $kode);
        self::assertStringContainsString('dicatat atas nama pengguna', $keluaran);
    }

    public function test_srs06_menolak_peran_selain_admin(): void
    {
        $this->sesi('MANAJER_KEUANGAN');

        [$kode, $keluaran] = $this->jalankan([
            '--sebagai' => 'penguji@rkap.test',
            '--berkas' => $this->berkas([['kode' => 'KG', 'nama' => 'Kilogram']]),
        ]);

        self::assertSame(self::GAGAL, $kode);
        self::assertStringContainsString('tidak berhak mengubah master satuan', $keluaran);
    }

    public function test_frdat04_menolak_kunci_yang_dipakai_dua_satuan(): void
    {
        $this->sesi('ADMIN');

        [$kode, $keluaran] = $this->jalankan([
            '--sebagai' => 'penguji@rkap.test',
            '--berkas' => $this->berkas([
                ['kode' => 'KEP', 'nama' => 'Jirigen'],
                ['kode' => 'JRG', 'nama' => 'Jirigen'],
            ]),
        ]);

        self::assertSame(self::GAGAL, $kode);
        self::assertStringContainsString('dipakai dua satuan berbeda', $keluaran);
        self::assertSame(0, DB::table('satuan')->count(), 'tidak boleh menulis apa pun saat berkas ditolak');
    }

    public function test_api12_membuat_satuan_dan_melewati_yang_sudah_ada(): void
    {
        $this->sesi('ADMIN');
        $berkas = $this->berkas([
            ['kode' => 'KG', 'nama' => 'Kilogram', 'sinonim' => ['KGM']],
            ['kode' => 'HK', 'nama' => 'Hari Kerja'],
        ]);

        [$kode, $keluaran] = $this->jalankan(['--sebagai' => 'penguji@rkap.test', '--berkas' => $berkas]);
        self::assertSame(self::SUKSES, $kode, $keluaran);
        self::assertSame(2, DB::table('satuan')->count());
        self::assertSame('["KGM"]', DB::table('satuan')->where('kode', 'KG')->value('sinonim'));

        // Dijalankan ulang: tidak menggandakan, tidak menulis ulang tanpa --paksa.
        [$kode, $keluaran] = $this->jalankan(['--sebagai' => 'penguji@rkap.test', '--berkas' => $berkas]);
        self::assertSame(self::SUKSES, $kode, $keluaran);
        self::assertStringContainsString('sudah ada', $keluaran);
        self::assertSame(2, DB::table('satuan')->count());
    }

    /**
     * @param  array<string, mixed>  $argumen
     * @return array{0: int, 1: string}
     */
    private function jalankan(array $argumen): array
    {
        $kode = $this->artisan('rkap:isi-satuan', $argumen);

        return [$kode, Artisan::output()];
    }

    /** @param list<array<string, mixed>> $isi */
    private function berkas(array $isi): string
    {
        $jalur = tempnam(sys_get_temp_dir(), 'satuan').'.json';
        file_put_contents($jalur, json_encode($isi, JSON_THROW_ON_ERROR));

        return $jalur;
    }

    private function sesi(string $peran): void
    {
        PenggunaSesi::create([
            'pdo_user_id' => Str::uuid(), 'nama' => 'Penguji', 'email' => 'penguji@rkap.test',
            'peran' => $peran, 'unit_refs' => [], 'diperbarui_pada' => now(),
        ]);
    }
}
