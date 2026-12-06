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

// API-54/55, CALC-09, FR-APR-04; salinan dan pembatasan cakupan.
final class RevisiRkapTest extends TestCase
{
    use RefreshDatabase;

    private const KP = '00000000-0000-4000-8000-000000000001';

    private const BN = '00000000-0000-4000-8000-000000000002';

    private const SUB = '00000000-0000-4000-8000-000000000104';

    protected function beforeRefreshingDatabase(): void
    {
        $this->withoutMockingConsoleOutput();
    }

    public function test_api54_menyalin_rencana_dan_mempertahankan_versi_berlaku(): void
    {
        $v = $this->sumber();
        $buat = "/api/v1/versi/{$v['versi']}/revisi";
        $this->postJson($buat, ['alasan' => 'Tanpa akun'])->assertUnauthorized();
        $this->postJson($buat, ['alasan' => 'Akses terbatas'], $this->token('MANAJER_KEBUN', [self::KP]))->assertForbidden();
        $this->app['auth']->forgetGuards();
        $finance = $this->token('MANAJER_KEUANGAN', []);
        $this->postJson($buat, ['alasan' => '   '], $finance)->assertUnprocessable();
        $baru = $this->postJson($buat, ['alasan' => 'Harga pupuk baru'], $finance)->assertCreated()
            ->assertJsonPath('data.versi.kode', 'R1')
            ->assertJsonPath('data.versi.status', 'draf')
            ->assertJsonPath('data.versi.induk_versi_id', $v['versi'])
            ->assertJsonPath('data.versi.alasan_revisi', 'Harga pupuk baru')
            ->json('data.versi.id');
        $this->assertDatabaseHas('rkap_versi', ['id' => $v['versi'], 'status' => 'disahkan']);
        $this->assertDatabaseHas('audit_log', ['objek_id' => $baru, 'aksi' => 'revisi']);
        $this->postJson("/api/v1/versi/{$baru}/revisi", ['alasan' => 'Tolak sumber draf'], $finance)->assertConflict();
        $unit = DB::table('rkap_unit')->where('rkap_versi_id', $baru)->where('unit_ref', self::KP)->where('jenis', 'kebun')->first();
        self::assertSame('draf', $unit->status_siap);
        $this->assertDatabaseHas('rkb', ['rkap_unit_id' => $unit->id, 'volume' => 10]);
        $this->assertDatabaseHas('produksi_rencana', ['rkap_unit_id' => $unit->id, 'kg' => 15]);
        $upah = DB::table('baris_rincian')->where('asal_baris_id', $v['upah'])->value('id');
        $bahan = DB::table('baris_rincian')->where('asal_baris_id', $v['bahan'])->first();
        self::assertSame($upah, $bahan->induk_upah_id);
        self::assertSame(12, DB::table('baris_bulan')->where('baris_id', $bahan->id)->count());
        self::assertSame(50, (int) DB::table('baris_bulan')->where('baris_id', $bahan->id)->sum('nilai'));
        $proyek = DB::table('proyek_tanam_ulang')->where('rkap_versi_id', $baru)->first();
        $grup = DB::table('wbd_kelompok')->where('proyek_id', $proyek->id)->value('id');
        $this->assertDatabaseHas('wbd_item', ['wbd_kelompok_id' => $grup, 'kode' => 'I.1', 'biaya' => 40]);
        $this->assertDatabaseHas('wbd_item', ['wbd_kelompok_id' => $grup, 'kode' => 'I.2', 'dihapus' => true]);

        DB::table('rkap_versi')->where('id', $v['versi'])->update(['status' => 'diarsipkan']);
        DB::table('rkap_versi')->where('id', $baru)->update(['status' => 'disahkan']);
        $revisiDua = $this->postJson("/api/v1/versi/{$baru}/revisi", ['alasan' => 'Revisi kedua'], $finance)->assertCreated()
            ->assertJsonPath('data.versi.kode', 'R2')->json('data.versi.id');
        $pembanding = "/api/v1/versi/{$v['versi']}/banding/{$revisiDua}?tingkat=baris";
        $this->getJson($pembanding, $finance)->assertOk()->assertJsonCount(4, 'data.baris')->assertJsonFragment(['nama' => 'Bahan', 'selisih' => '0.00']);
    }

    public function test_api55_membedakan_baris_berubah_baru_dan_dihapus_tanpa_bocor_unit(): void
    {
        $v = $this->sumber();
        $finance = $this->token('MANAJER_KEUANGAN', []);
        $baru = $this->postJson("/api/v1/versi/{$v['versi']}/revisi", ['alasan' => 'Ganti rencana'], $finance)->assertCreated()->json('data.versi.id');
        $bahan = DB::table('baris_rincian')->where('asal_baris_id', $v['bahan'])->first();
        DB::table('baris_rincian')->where('id', $bahan->id)->delete();
        DB::table('baris_rincian')->where('asal_baris_id', $v['upah'])->update(['total' => 125]);
        DB::table('baris_rincian')->insert([...KonteksRkap::kolom(), 'kelompok_id' => $bahan->kelompok_id, 'uraian' => 'Bahan baru',
            'total' => 80, 'metode_fasing' => 'rata', 'subkategori_ref' => self::SUB, 'subkategori_nama' => 'Pemeliharaan TM']);
        $this->app['auth']->forgetGuards();
        // SRS-07: cakupan diuji dengan peran yang terikat unit (X-07).
        $kebun = $this->token('ASISTEN_KEBUN', [self::KP]);
        $banding = "/api/v1/versi/{$v['versi']}/banding/{$baru}";
        $this->getJson($banding.'?tingkat=baris', $kebun)->assertOk()
            ->assertJsonCount(4, 'data.baris')
            ->assertJsonFragment(['nama' => 'Bahan', 'nilai_lama' => '50.00', 'nilai_baru' => '0', 'persen' => '-100.00'])
            ->assertJsonFragment(['nama' => 'Bahan baru', 'nilai_lama' => '0', 'nilai_baru' => '80.00', 'persen' => null])
            ->assertJsonFragment(['nama' => 'Upah', 'selisih' => '25.00', 'persen' => '25.00'])
            ->assertJsonMissing(['unit_kode' => 'BN']);
        foreach (['pusat', 'kelompok', 'subkategori'] as $tingkat) {
            $this->getJson($banding.'?tingkat='.$tingkat, $kebun)->assertOk()
                ->assertJsonFragment(['selisih' => '55.00'])
                ->assertJsonMissing(['unit_kode' => 'BN']);
        }
        $this->getJson($banding.'?tingkat=asal', $kebun)->assertUnprocessable();
    }

    private function sumber(): array
    {
        $oleh = (string) Str::uuid();
        $tahun = KonteksRkap::kolom($oleh);
        DB::table('tahun_anggaran')->insert([...$tahun, 'tahun' => 2027, 'status' => 'dibuka', 'dibuka_pada' => now()]);
        $versi = KonteksRkap::kolom($oleh)['id'];
        DB::table('rkap_versi')->insert([...KonteksRkap::kolom($oleh), 'id' => $versi, 'tahun_anggaran_id' => $tahun['id'],
            'kode' => 'v0', 'status' => 'disahkan', 'disahkan_pada' => now()]);
        $kp = PenyusunanRkap::buatUnit($versi, self::KP, 'KP', 'KP', 'kebun', $oleh);
        $bn = PenyusunanRkap::buatUnit($versi, self::BN, 'BN', 'BN', 'kebun', $oleh);
        DB::table('rkap_unit')->where('id', $kp)->update(['status_siap' => 'siap']);
        $ids = [];
        foreach ([[$kp, 'Upah', 100], [$kp, 'Bahan', 50], [$bn, 'Rahasia BN', 200]] as [$unit, $uraian, $total]) {
            $pusat = DB::table('pusat_biaya')->where('rkap_unit_id', $unit)->where('kode', 'TM')->value('id');
            $kelompok = DB::table('kelompok_kegiatan')->where('pusat_biaya_id', $pusat)->value('id');
            $id = KonteksRkap::kolom($oleh);
            DB::table('baris_rincian')->insert([...$id, 'kelompok_id' => $kelompok, 'uraian' => $uraian, 'total' => $total,
                'metode_fasing' => 'rata', 'induk_upah_id' => $uraian === 'Bahan' ? $ids['Upah'] : null,
                'subkategori_ref' => self::SUB, 'subkategori_nama' => 'Pemeliharaan TM']);
            foreach (range(1, 12) as $bulan) {
                DB::table('baris_bulan')->insert([...KonteksRkap::kolom($oleh), 'baris_id' => $id['id'], 'bulan' => $bulan,
                    'nilai' => $bulan === 1 ? $total : 0]);
            }
            $ids[$uraian] = $id['id'];
        }
        $kegiatan = KonteksRkap::kolom($oleh);
        DB::table('satuan')->insert([...KonteksRkap::kolom($oleh), 'kode' => 'Ha', 'nama' => 'Ha', 'sinonim' => '[]']);
        DB::table('kegiatan')->insert([...$kegiatan, 'kode' => 'BABAT', 'nama' => 'Babat', 'satuan_basis' => 'Ha', 'pusat_biaya_kode' => 'TM']);
        DB::table('rkb')->insert([...KonteksRkap::kolom($oleh), 'rkap_unit_id' => $kp, 'kegiatan_id' => $kegiatan['id'],
            'blok_ref' => 'B-01', 'bulan' => 1, 'volume' => 10]);
        DB::table('produksi_rencana')->insert([...KonteksRkap::kolom($oleh), 'rkap_unit_id' => $kp,
            'bulan' => 1, 'sebaran_persen' => 100, 'kg' => 15, 'target_kg_ha' => 15, 'bjr' => 3, 'luas_tm' => 1, 'tandan' => 5, 'hari_panen' => 6]);
        $unitProyek = PenyusunanRkap::buatUnit($versi, self::KP, 'RPL-27', 'KP', 'proyek', $oleh);
        $proyek = KonteksRkap::kolom($oleh);
        DB::table('proyek_tanam_ulang')->insert([...$proyek, 'rkap_versi_id' => $versi, 'rkap_unit_id' => $unitProyek, 'nama' => 'Tanam Ulang',
            'unit_induk_ref' => self::KP, 'unit_pdo_pengendali_ref' => self::BN, 'blok_refs' => '[]', 'luas_ha' => 1]);
        $grup = KonteksRkap::kolom($oleh);
        DB::table('wbd_kelompok')->insert([...$grup, 'proyek_id' => $proyek['id'], 'kode' => 'I', 'nama' => 'Persiapan', 'urutan' => 1, 'sumber' => 'pmo']);
        foreach ([1, 2] as $urutan) {
            DB::table('wbd_item')->insert([...KonteksRkap::kolom($oleh), 'wbd_kelompok_id' => $grup['id'], 'kode' => 'I.'.$urutan,
                'uraian' => 'Persiapan areal', 'satuan' => 'Ha', 'volume' => 4, 'tarif' => 10, 'biaya' => 40,
                'dihapus' => $urutan === 2, 'subkategori_ref' => self::SUB]);
        }

        return ['versi' => $versi, 'upah' => $ids['Upah'], 'bahan' => $ids['Bahan']];
    }

    private function token(string $peran, array $unit): array
    {
        $sesi = PenggunaSesi::create([
            'pdo_user_id' => Str::uuid(), 'nama' => 'Penguji', 'email' => Str::uuid().'@rkap.test',
            'peran' => $peran, 'unit_refs' => $unit, 'diperbarui_pada' => now(),
        ]);

        return ['Authorization' => 'Bearer '.$sesi->createToken(Otentikasi::namaToken(), expiresAt: now()->addHour())->plainTextToken];
    }
}
