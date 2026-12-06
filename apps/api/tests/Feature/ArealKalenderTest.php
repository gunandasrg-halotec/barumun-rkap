<?php

namespace Tests\Feature;

use App\Auth\Otentikasi;
use App\Domain\Hitung\KalenderKerja;
use App\Models\PenggunaSesi;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

// API-10/11/15, ENT-15/16, BR-PRD-02
final class ArealKalenderTest extends TestCase
{
    use RefreshDatabase;

    private const KP = '00000000-0000-4000-8000-000000000001';

    protected function beforeRefreshingDatabase(): void
    {
        $this->withoutMockingConsoleOutput();
    }

    public function test_api07_mendaftar_tahun_terbaru_dahulu(): void
    {
        $this->artisan('rkap:seed-tahun-demo');
        $response = $this->getJson('/api/v1/tahun', $this->token('KERANI', []))->assertOk();
        $response->assertJsonPath('data.0.tahun', 2027)->assertJsonPath('data.1.tahun', 2026)->assertJsonStructure(['data' => [['tahun', 'status']]]);
    }

    public function test_api10_11_memvalidasi_blok_mengaudit_dan_menyalin_fase(): void
    {
        config(['mcp.fake' => true]);
        self::assertSame(0, $this->artisan('rkap:seed-tahun-demo'));
        $headers = $this->token('MANAJER_KEBUN', [self::KP]);
        $unit = self::KP;
        $blok = $this->getJson("/api/v1/tahun/2026/areal?unit={$unit}", $headers)
            ->assertOk()->json('data.blok.0');
        self::assertNotEmpty($blok['id']);
        // ENT-15: satu blok dapat memuat beberapa tahun tanam sekaligus.
        $simpan = [
            'blok' => [['blok_ref' => $blok['id'], 'komposisi' => [
                ['tahun_tanam' => 2016, 'fase' => 'TM', 'luas_ha' => '12.5', 'pokok' => 1600],
                ['tahun_tanam' => 2025, 'fase' => 'TBM2', 'luas_ha' => '6', 'pokok' => 860],
            ]]],
            'luas_non_tanaman' => [['jenis' => 'kantor', 'luas_ha' => '1.25']],
        ];
        $this->putJson("/api/v1/tahun/2026/areal/{$unit}", $simpan, $headers)
            ->assertOk()
            ->assertJsonCount(2, 'data.blok.0.komposisi')
            ->assertJsonPath('data.blok.0.komposisi.0.tahun_tanam', 2016)
            ->assertJsonPath('data.blok.0.komposisi.0.fase', 'TM')
            ->assertJsonPath('data.blok.0.komposisi.1.fase', 'TBM2')
            ->assertJsonPath('data.blok.0.komposisi.1.pokok', 860);
        self::assertSame('18.500000', (string) DB::table('areal_statemen')->sum('luas_ha'));
        $this->putJson("/api/v1/tahun/2026/areal/{$unit}", [
            ...$simpan, 'blok' => [['blok_ref' => 'palsu', 'komposisi' => [['tahun_tanam' => 2016, 'fase' => 'TM', 'luas_ha' => '1', 'pokok' => 1]]]],
        ], $headers)->assertUnprocessable();
        // Tahun tanam ganda dalam satu blok ditolak.
        $this->putJson("/api/v1/tahun/2026/areal/{$unit}", [
            ...$simpan, 'blok' => [['blok_ref' => $blok['id'], 'komposisi' => [
                ['tahun_tanam' => 2016, 'fase' => 'TM', 'luas_ha' => '1', 'pokok' => 1],
                ['tahun_tanam' => 2016, 'fase' => 'TBM2', 'luas_ha' => '1', 'pokok' => 1],
            ]]],
        ], $headers)->assertUnprocessable();

        $this->postJson("/api/v1/tahun/2027/areal/{$unit}/salin-dari/2026", [], $headers)
            ->assertOk()->assertJsonCount(2, 'data.blok.0.komposisi')
            ->assertJsonPath('data.blok.0.komposisi.0.fase', 'TM')
            ->assertJsonCount(0, 'data.luas_non_tanaman');
        self::assertSame(5, DB::table('audit_log')->whereIn('objek_jenis', ['areal_statemen', 'luas_non_tanaman'])->count());
    }

    public function test_srs07_dan_api15_kalender_tidak_membuka_akses_unit(): void
    {
        config(['mcp.fake' => true]);
        $this->artisan('rkap:seed-tahun-demo');
        $headers = $this->token('ASISTEN_KEBUN', [self::KP]);
        $unit = self::KP;
        $lain = Str::uuid();
        $this->getJson("/api/v1/tahun/2027/areal?unit={$lain}", $headers)
            ->assertForbidden()->assertJsonPath('error.code', 'ERR-AUTH-03');
        $this->putJson("/api/v1/tahun/2027/areal/{$unit}", ['blok' => [], 'luas_non_tanaman' => []], $headers)->assertForbidden();
        $this->getJson("/api/v1/tahun/2027/kalender?unit={$lain}", $headers)->assertForbidden();
        $this->getJson("/api/v1/tahun/2027/kalender?unit={$unit}", $headers)->assertOk()->assertJsonCount(12, 'data.bulan');
    }

    public function test_calc06_hari_libur_minggu_tidak_dihitung_dua_kali(): void
    {
        $hasil = KalenderKerja::perBulan(2028, [
            ['tanggal' => '2028-02-06'], ['tanggal' => '2028-02-07'], ['tanggal' => '2028-02-07'],
        ]);
        self::assertSame(['bulan' => 2, 'hari_kalender' => 29, 'minggu' => 4, 'hari_libur' => 1, 'hari_efektif' => 24], $hasil[1]);
    }

    private function token(string $peran, array $unit): array
    {
        $sesi = PenggunaSesi::create([
            'pdo_user_id' => Str::uuid(), 'nama' => 'Penguji', 'email' => 'penguji@rkap.test',
            'peran' => $peran, 'unit_refs' => $unit, 'diperbarui_pada' => now(),
        ]);

        return ['Authorization' => 'Bearer '.$sesi->createToken(Otentikasi::namaToken(), expiresAt: now()->addHour())->plainTextToken];
    }
}
