<?php

namespace Tests\Feature;

use App\Auth\Otentikasi;
use App\Models\PenggunaSesi;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

// FR-DAT-03, ENT-15/16 — isi areal statemen dari lembar areal statemen workbook.
final class IsiArealStatemenTest extends TestCase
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
        config(['mcp.fake' => true]);
    }

    public function test_frdat03_menolak_tanpa_identitas(): void
    {
        [$kode, $keluaran] = $this->jalankan([]);

        self::assertSame(self::GAGAL, $kode);
        self::assertStringContainsString('dicatat atas nama pengguna', $keluaran);
    }

    /**
     * Fase diturunkan dari umur tanaman, luas dan pokok diambil dari workbook, `blok_ref` tetap
     * memakai id blok Panen. Tanpa --terapkan tidak ada yang ditulis.
     */
    public function test_frdat03_menurunkan_fase_dari_umur_dan_memakai_angka_workbook(): void
    {
        $this->bukaRkap();
        // SRS-06: hanya MANAJER_KEBUN yang boleh mengubah areal, dan hanya unit dalam cakupannya.
        $pengguna = $this->sesi('MANAJER_KEBUN', DB::table('rkap_unit')->pluck('unit_ref')->all());
        // Referensi blok uji memakai kode contoh, jadi dipasangkan lewat --alias — jalur yang sama
        // dengan Kota Pinang sungguhan, yang menamai blok TBM-nya III-A dan IV-A.
        $alias = tempnam(sys_get_temp_dir(), 'alias').'.json';
        file_put_contents($alias, json_encode(['alias' => ['KP' => [
            'II - A' => 'DEMO-01', 'III - A' => 'DEMO-02',
        ]]], JSON_THROW_ON_ERROR));
        $argumen = ['--sebagai' => $pengguna->email, '--unit' => ['KP'],
            '--alias' => $alias, '--dir' => base_path('../../DOCS/data')];

        [$kode, $keluaran] = $this->jalankan($argumen);
        self::assertSame(self::SUKSES, $kode, $keluaran);
        self::assertStringContainsString('Pratinjau saja', $keluaran);
        self::assertSame(0, DB::table('areal_statemen')->count(), 'pratinjau tidak boleh menulis');

        [$kode, $keluaran] = $this->jalankan($argumen + ['--terapkan' => true]);
        self::assertSame(self::SUKSES, $kode, $keluaran);

        $baris = DB::table('areal_statemen')->get()->keyBy('blok_kode');
        self::assertCount(2, $baris, $keluaran);

        // Kota Pinang: II-A tanam 1989 → TM; III-A tanam 2024 → TBM3 pada tahun anggaran 2027.
        self::assertSame('TM', $baris['DEMO-01']->fase);
        self::assertSame('TBM3', $baris['DEMO-02']->fase);

        // Luas dan pokok berasal dari workbook, bukan dari angka Panen yang belum mutakhir
        // (fixture menulis 18,5 ha / 2.460 pokok dan 6,2 ha / 825 pokok).
        self::assertEqualsWithDelta(26.94, (float) $baris['DEMO-01']->luas_ha, 0.001);
        self::assertSame(3062, (int) $baris['DEMO-01']->pokok);
        self::assertEqualsWithDelta(31.68, (float) $baris['DEMO-02']->luas_ha, 0.001);
        self::assertSame(4549, (int) $baris['DEMO-02']->pokok);

        // Luas lain-lain ikut terbaca dari lembar yang sama.
        self::assertSame(4, DB::table('luas_non_tanaman')->count(), $keluaran);

        // Dijalankan ulang: menggantikan, tidak menggandakan.
        [$kode] = $this->jalankan($argumen + ['--terapkan' => true]);
        self::assertSame(self::SUKSES, $kode);
        self::assertSame(2, DB::table('areal_statemen')->count());
    }

    /**
     * ENT-15 — blok Binanga I A memuat 1998, 2009, 2023, dan sisipan 2025 sekaligus. Komposisinya
     * harus tersimpan apa adanya, bukan diratakan menjadi satu fase.
     */
    public function test_ent15_satu_blok_dengan_beberapa_tahun_tanam(): void
    {
        $this->bukaRkap();
        $pengguna = $this->sesi('MANAJER_KEBUN', DB::table('rkap_unit')->pluck('unit_ref')->all());
        $peta = tempnam(sys_get_temp_dir(), 'alias').'.json';
        file_put_contents($peta, json_encode(['alias' => ['BN' => []]], JSON_THROW_ON_ERROR));

        [$kode, $keluaran] = $this->jalankan([
            '--sebagai' => $pengguna->email, '--unit' => ['BN'], '--alias' => $peta,
            '--dir' => base_path('../../DOCS/data'), '--terapkan' => true,
        ]);
        self::assertSame(self::SUKSES, $kode, $keluaran);

        $ia = DB::table('areal_statemen')->where('blok_ref', 'DEMO-BN-01')->orderBy('tahun_tanam')->get();
        self::assertCount(4, $ia, $keluaran);
        self::assertSame([1998, 2009, 2023, 2025], $ia->pluck('tahun_tanam')->map(intval(...))->all());
        // 2027 − 2025 = 2 → TBM II; sisanya sudah menghasilkan.
        self::assertSame(['TM', 'TM', 'TM', 'TBM2'], $ia->pluck('fase')->all());
        self::assertEqualsWithDelta(10.6, (float) $ia->sum('luas_ha'), 0.01);
        self::assertSame(1678, (int) $ia->sum('pokok'));

        // Blok yang hanya punya satu tahun tanam tetap satu baris.
        self::assertSame(1, DB::table('areal_statemen')->where('blok_ref', 'DEMO-BN-02')->count());
    }

    /**
     * @param  array<string, mixed>  $argumen
     * @return array{0: int, 1: string}
     */
    private function jalankan(array $argumen): array
    {
        $kode = $this->artisan('rkap:isi-areal', $argumen);

        return [$kode, Artisan::output()];
    }

    /** @param list<string> $unit */
    private function sesi(string $peran, array $unit = []): PenggunaSesi
    {
        return PenggunaSesi::create([
            'pdo_user_id' => Str::uuid(), 'nama' => 'Penguji', 'email' => 'penguji@rkap.test',
            'peran' => $peran, 'unit_refs' => $unit, 'diperbarui_pada' => now(),
        ]);
    }

    private function bukaRkap(): void
    {
        $finance = PenggunaSesi::create([
            'pdo_user_id' => Str::uuid(), 'nama' => 'Keuangan', 'email' => 'keuangan@rkap.test',
            'peran' => 'MANAJER_KEUANGAN', 'unit_refs' => [], 'diperbarui_pada' => now(),
        ]);
        $token = ['Authorization' => 'Bearer '.$finance->createToken(Otentikasi::namaToken(), expiresAt: now()->addHour())->plainTextToken];
        $this->postJson('/api/v1/tahun', ['tahun' => 2027], $token)->assertCreated();
        $this->app['auth']->forgetGuards();
    }
}
