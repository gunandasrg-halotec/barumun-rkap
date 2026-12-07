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
        [$kode, $keluaran] = $this->jalankan(['master' => 'satuan']);

        self::assertSame(self::GAGAL, $kode);
        self::assertStringContainsString('dicatat atas nama pengguna', $keluaran);
    }

    public function test_srs06_menolak_peran_selain_admin(): void
    {
        $this->sesi('MANAJER_KEUANGAN');

        [$kode, $keluaran] = $this->jalankan([
            'master' => 'satuan',
            '--sebagai' => 'penguji@rkap.test',
            '--berkas' => $this->berkas([['kode' => 'KG', 'nama' => 'Kilogram']]),
        ]);

        self::assertSame(self::GAGAL, $kode);
        self::assertStringContainsString('tidak berhak mengubah master data dasar', $keluaran);
    }

    public function test_frdat04_menolak_kunci_yang_dipakai_dua_satuan(): void
    {
        $this->sesi('ADMIN');

        [$kode, $keluaran] = $this->jalankan([
            'master' => 'satuan',
            '--sebagai' => 'penguji@rkap.test',
            '--berkas' => $this->berkas([
                ['kode' => 'KEP', 'nama' => 'Jirigen'],
                ['kode' => 'JRG', 'nama' => 'Jirigen'],
            ]),
        ]);

        self::assertSame(self::GAGAL, $kode);
        self::assertStringContainsString('dipakai dua baris berbeda', $keluaran);
        self::assertSame(0, DB::table('satuan')->count(), 'tidak boleh menulis apa pun saat berkas ditolak');
    }

    public function test_api12_membuat_satuan_dan_melewati_yang_sudah_ada(): void
    {
        $this->sesi('ADMIN');
        $berkas = $this->berkas([
            ['kode' => 'KG', 'nama' => 'Kilogram', 'sinonim' => ['KGM']],
            ['kode' => 'HK', 'nama' => 'Hari Kerja'],
        ]);

        [$kode, $keluaran] = $this->jalankan(['master' => 'satuan', '--sebagai' => 'penguji@rkap.test', '--berkas' => $berkas]);
        self::assertSame(self::SUKSES, $kode, $keluaran);
        self::assertSame(2, DB::table('satuan')->count());
        self::assertSame('["KGM"]', DB::table('satuan')->where('kode', 'KG')->value('sinonim'));

        // Dijalankan ulang: tidak menggandakan, tidak menulis ulang tanpa --paksa.
        [$kode, $keluaran] = $this->jalankan(['master' => 'satuan', '--sebagai' => 'penguji@rkap.test', '--berkas' => $berkas]);
        self::assertSame(self::SUKSES, $kode, $keluaran);
        self::assertStringContainsString('sudah ada', $keluaran);
        self::assertSame(2, DB::table('satuan')->count());
    }

    public function test_frdat05_bahan_menolak_satuan_yang_belum_ada(): void
    {
        $this->sesi('ADMIN');

        [$kode, $keluaran] = $this->jalankan([
            'master' => 'bahan',
            '--sebagai' => 'penguji@rkap.test',
            '--berkas' => $this->berkas([
                ['kode' => 'UREA', 'nama' => 'Urea', 'jenis' => 'Pupuk', 'satuan_kode' => 'SAK'],
            ]),
        ]);

        self::assertSame(self::GAGAL, $kode);
        self::assertStringContainsString('belum ada di master satuan', $keluaran);
        self::assertSame(0, DB::table('bahan')->count());
    }

    public function test_frdat05_membuat_bahan_setelah_satuannya_ada(): void
    {
        $this->sesi('ADMIN');
        $this->jalankan([
            'master' => 'satuan', '--sebagai' => 'penguji@rkap.test',
            '--berkas' => $this->berkas([['kode' => 'SAK', 'nama' => 'Sak']]),
        ]);

        [$kode, $keluaran] = $this->jalankan([
            'master' => 'bahan',
            '--sebagai' => 'penguji@rkap.test',
            '--berkas' => $this->berkas([
                ['kode' => 'KCL', 'nama' => 'KCl', 'jenis' => 'Pupuk', 'satuan_kode' => 'SAK', 'sinonim' => ['MOP']],
            ]),
        ]);

        self::assertSame(self::SUKSES, $kode, $keluaran);
        $bahan = DB::table('bahan')->where('kode', 'KCL')->first();
        self::assertNotNull($bahan);
        self::assertSame('Pupuk', $bahan->jenis);
        self::assertSame('SAK', $bahan->satuan_kode);
        self::assertSame('["MOP"]', $bahan->sinonim);
    }

    /**
     * S2-11, SRS-09a — master kegiatan Pemeliharaan TM mendapat pos anggaran default dari
     * namanya (S1-01 butir 4: pupuk & jangkos A3, jalan & parit A5, sisanya A4), dan pos yang
     * disebut berkas tetap dipakai apa adanya supaya pilihan ADMIN tidak ditimpa.
     */
    public function test_s2_11_kegiatan_tm_mendapat_pos_anggaran_default(): void
    {
        $this->sesi('ADMIN');
        $this->jalankan([
            'master' => 'satuan', '--sebagai' => 'penguji@rkap.test',
            '--berkas' => $this->berkas([['kode' => 'HA', 'nama' => 'Hektar'], ['kode' => 'HK', 'nama' => 'Hari Kerja']]),
        ]);

        [$kode, $keluaran] = $this->jalankan([
            'master' => 'kegiatan',
            '--sebagai' => 'penguji@rkap.test',
            '--berkas' => $this->berkas([
                ['kode' => 'TM-PUPUK', 'nama' => 'Memupuk NPK', 'pusat_biaya_kode' => 'TM', 'satuan_basis' => 'HA'],
                ['kode' => 'TM-JANGKOS', 'nama' => 'Serak Jangkos', 'pusat_biaya_kode' => 'TM', 'satuan_basis' => 'HA'],
                ['kode' => 'TM-JALAN', 'nama' => 'Pemeliharaan Jalan Manual', 'pusat_biaya_kode' => 'TM', 'satuan_basis' => 'HK'],
                ['kode' => 'TM-PARIT', 'nama' => 'Cuci Parit Manual', 'pusat_biaya_kode' => 'TM', 'satuan_basis' => 'HK'],
                ['kode' => 'TM-TUNAS', 'nama' => 'Tunas Pokok', 'pusat_biaya_kode' => 'TM', 'satuan_basis' => 'HK'],
                ['kode' => 'TM-MANDOR', 'nama' => 'Gaji Mandor Pemeliharaan', 'pusat_biaya_kode' => 'TM', 'satuan_basis' => 'HK'],
                // Pos yang disebut berkas menang atas aturan nama.
                ['kode' => 'TM-KHUSUS', 'nama' => 'Memupuk Khusus', 'pusat_biaya_kode' => 'TM', 'satuan_basis' => 'HA',
                    'pos_anggaran_default' => 'A4'],
                // Pusat biaya selain TM memakai bawaan pusat biayanya (SRS-09a).
                ['kode' => 'PNN-POTONG', 'nama' => 'Potong Buah', 'pusat_biaya_kode' => 'PNN', 'satuan_basis' => 'HK'],
            ]),
        ]);

        self::assertSame(self::SUKSES, $kode, $keluaran);
        $pos = DB::table('kegiatan')->pluck('pos_anggaran_default', 'kode');
        self::assertSame([
            'TM-PUPUK' => 'A3', 'TM-JANGKOS' => 'A3', 'TM-JALAN' => 'A5', 'TM-PARIT' => 'A5',
            'TM-TUNAS' => 'A4', 'TM-MANDOR' => 'A4', 'TM-KHUSUS' => 'A4', 'PNN-POTONG' => 'A1',
        ], $pos->all(), $keluaran);
    }

    public function test_s2_11_kegiatan_menolak_pusat_biaya_dan_pos_yang_tidak_dikenal(): void
    {
        $this->sesi('ADMIN');
        $this->jalankan([
            'master' => 'satuan', '--sebagai' => 'penguji@rkap.test',
            '--berkas' => $this->berkas([['kode' => 'HA', 'nama' => 'Hektar']]),
        ]);
        $argumen = ['master' => 'kegiatan', '--sebagai' => 'penguji@rkap.test'];

        [$kode, $keluaran] = $this->jalankan($argumen + ['--berkas' => $this->berkas([
            ['kode' => 'X', 'nama' => 'Entah', 'pusat_biaya_kode' => 'ZZZ', 'satuan_basis' => 'HA'],
        ])]);
        self::assertSame(self::GAGAL, $kode);
        self::assertStringContainsString('pusat_biaya_kode yang dikenal', $keluaran);

        [$kode, $keluaran] = $this->jalankan($argumen + ['--berkas' => $this->berkas([
            ['kode' => 'X', 'nama' => 'Entah', 'pusat_biaya_kode' => 'TM', 'satuan_basis' => 'HA', 'pos_anggaran_default' => 'Z9'],
        ])]);
        self::assertSame(self::GAGAL, $kode);
        self::assertStringContainsString('bukan kode pos anggaran', $keluaran);
        self::assertSame(0, DB::table('kegiatan')->count(), 'tidak boleh menulis apa pun saat berkas ditolak');
    }

    /**
     * @param  array<string, mixed>  $argumen
     * @return array{0: int, 1: string}
     */
    private function jalankan(array $argumen): array
    {
        $kode = $this->artisan('rkap:isi-master', $argumen);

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
