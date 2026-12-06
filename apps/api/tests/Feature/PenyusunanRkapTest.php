<?php

namespace Tests\Feature;

use App\Auth\Otentikasi;
use App\Models\PenggunaSesi;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

// API-20..24, API-30/31, SRS-07/11, BR-HO-01.
final class PenyusunanRkapTest extends TestCase
{
    use RefreshDatabase;

    private const KP = '00000000-0000-4000-8000-000000000001';

    protected function beforeRefreshingDatabase(): void
    {
        $this->withoutMockingConsoleOutput();
    }

    public function test_buka_unit_dan_crud_baris_dengan_fasing_dan_penguncian(): void
    {
        config(['mcp.fake' => true]);
        $finance = $this->token('MANAJER_KEUANGAN', []);
        $sesi = $this->token('MANAJER_KEBUN', [self::KP]);
        $versi = $this->postJson('/api/v1/tahun', ['tahun' => 2027], $finance)->assertCreated()->json('data.versi.id');
        $this->postJson('/api/v1/tahun', ['tahun' => 2027], $finance)->assertConflict();
        $this->app['auth']->forgetGuards();
        // X-07: Manajer Kebun lintas unit, jadi seluruh unit versi ini terlihat olehnya.
        $this->getJson('/api/v1/versi/v0/unit?tahun=2027', $sesi)->assertOk()
            ->assertJsonFragment(['unit_kode' => 'KP']);
        $this->app['auth']->forgetGuards();
        $list = $this->getJson("/api/v1/versi/{$versi}/unit", $finance)->assertOk()->json('data.unit');
        $ho = collect($list)->firstWhere('jenis', 'ho');
        self::assertNull($ho['pendapatan']);
        self::assertNull($ho['hpp']);
        $this->app['auth']->forgetGuards();
        // X-07: Manajer Kebun lintas unit; yang ditolak adalah peran yang terikat satu kebun.
        $this->getJson("/api/v1/versi/{$versi}/unit/BN/pohon", $this->token('ASISTEN_KEBUN', [self::KP]))->assertForbidden();
        $this->app['auth']->forgetGuards();
        $pohon = $this->getJson("/api/v1/versi/{$versi}/unit/KP/pohon", $sesi)->assertOk()->json('data.pusat_biaya');
        $grup = collect($pohon)->firstWhere('kode', 'TM')['kelompok'][0]['id'];
        $this->app['auth']->forgetGuards();
        $this->postJson('/api/v1/satuan', ['kode' => 'HA', 'nama' => 'Hektare', 'sinonim' => []], $this->token('ADMIN', []))->assertCreated();
        $this->app['auth']->forgetGuards();
        $data = [
            'uraian' => 'Baris pengujian', 'satuan_kode' => 'HA', 'volume' => 1, 'sumber_volume' => 'manual', 'tarif' => 13,
            'tarif_ditimpa' => true, 'alasan_tarif' => 'Uji', 'metode_fasing' => 'rata',
        ];
        $row = $this->postJson("/api/v1/kelompok/{$grup}/baris", $data, $sesi)->assertCreated()->json('data');
        self::assertSame(13, array_sum($row['bulan']));
        self::assertSame(2, $row['bulan'][0]);
        $path = '/api/v1/baris/'.$row['id'];
        $this->getJson($path, $sesi)->assertOk()->assertJsonPath('data.rumus.total', '13.00');
        $this->putJson($path, [...$data, 'tarif' => 24], $sesi)->assertOk()->assertJsonPath('data.total', '24.00');
        $this->getJson("/api/v1/versi/{$versi}/unit/KP/validasi", $sesi)->assertOk()->assertJsonPath('data.status_siap', 'draf');
        $this->postJson('/api/v1/komentar', ['objek_jenis' => 'baris', 'objek_id' => $row['id'], 'isi' => 'Uji catatan'], $sesi)->assertCreated();
        $this->getJson('/api/v1/komentar?objek_jenis=baris&objek_id='.$row['id'], $sesi)->assertOk()->assertJsonCount(1, 'data');
        DB::table('rkap_versi')->where('id', $versi)->update(['status' => 'diajukan']);
        $this->deleteJson($path, [], $sesi)->assertConflict()->assertJsonPath('error.code', 'ERR-RKP-01');
        DB::table('rkap_versi')->where('id', $versi)->update(['status' => 'draf']);
        $this->deleteJson($path, [], $sesi)->assertOk();
        $this->getJson($path, $sesi)->assertNotFound();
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
