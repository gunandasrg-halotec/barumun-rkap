<?php

namespace Tests\Feature;

use App\Services\KonteksRkap;
use App\Services\PengolahanImpor;
use App\Services\PenyusunanRkap;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

// BR-HRG-02/03, SRS-28/29, CALC-01/02/05.
final class PengolahanImporTest extends TestCase
{
    use RefreshDatabase;

    protected function beforeRefreshingDatabase(): void
    {
        $this->withoutMockingConsoleOutput();
    }

    public function test_harga_termahal_tidak_memakai_dolomit_yang_belum_dikonfirmasi(): void
    {
        config(['mcp.fake' => true]);
        $oleh = (string) Str::uuid();
        $tahun = KonteksRkap::kolom($oleh);
        DB::table('tahun_anggaran')->insert([...$tahun, 'tahun' => 2027, 'status' => 'dibuka', 'dibuka_pada' => now()]);
        $versi = KonteksRkap::kolom($oleh);
        DB::table('rkap_versi')->insert([...$versi, 'tahun_anggaran_id' => $tahun['id'], 'kode' => 'v0', 'status' => 'draf']);
        $unit = PenyusunanRkap::buatUnit($versi['id'], (string) Str::uuid(), 'JM', 'BN', 'kebun', $oleh);
        DB::table('satuan')->insert([...KonteksRkap::kolom($oleh), 'kode' => 'SAK', 'nama' => 'Sak', 'sinonim' => '["Karung"]']);
        $dolomit = KonteksRkap::kolom($oleh);
        $rock = KonteksRkap::kolom($oleh);
        foreach ([[$dolomit, 'DOLOMIT', 'Dolomit'], [$rock, 'RP', 'Rock Phosphate']] as [$identitas, $kode, $nama]) {
            DB::table('bahan')->insert([...$identitas, 'kode' => $kode, 'nama' => $nama, 'jenis' => 'pupuk',
                'satuan_kode' => 'SAK', 'sinonim' => '[]', 'subkategori_ref_default' => '00000000-0000-4000-8000-000000000104']);
        }
        $konteks = (object) ['id' => $unit, 'unit_kode' => 'JM', 'kebun_kode' => 'BN', 'jenis' => 'kebun',
            'tahun_anggaran_id' => $tahun['id'], 'tahun' => 2027];
        $baris = array_map(fn ($tarif, $i) => ['lembar' => 'Pemel TM', 'baris_excel' => $i + 1, 'data_mentah' => [
            'jenis' => 'hitung', 'pusat_biaya_kode' => 'TM', 'kelompok_no' => 1, 'kelompok' => 'Pemupukan',
            'uraian' => 'Bahan: Dolomit', 'satuan' => 'Karung', 'volume' => 2, 'tarif' => $tarif, 'total' => $tarif * 2,
        ]], [43000, 34500, 147500], [0, 1, 2]);
        $olah = app(PengolahanImpor::class);
        DB::table('harga_satuan')->insert([...KonteksRkap::kolom($oleh), 'tahun_anggaran_id' => $tahun['id'],
            'kebun_ref' => (string) Str::uuid(), 'kebun_kode' => 'KP', 'bahan_id' => $dolomit['id'],
            'harga' => 40000, 'satuan_kode' => 'SAK', 'sumber' => 'manual']);
        $anomali = fn () => array_column($olah->pratinjau($konteks, [$baris[0]])['temuan'], 'kode');
        self::assertNotContains('ERR-IMP-11', $anomali()); // +7,5% < default 20%.
        DB::table('pengaturan')->where('kunci', 'kewajaran_ambang_persen')->update(['nilai' => '5']);
        self::assertContains('ERR-IMP-11', $anomali());
        $awal = $olah->pratinjau($konteks, $baris);
        self::assertContains('ERR-IMP-10', array_column($awal['temuan'], 'kode'));
        self::assertSame('43000.000000', $awal['ringkasan']['harga_tertinggi'][$dolomit['id']]);
        $benar = $olah->pratinjau($konteks, $baris, [2 => ['bahan_id' => $rock['id']]]);
        self::assertNotContains('ERR-IMP-10', array_column($benar['temuan'], 'kode'));
        self::assertSame('86000.00', $benar['baris'][1]['total_hitung']);
        self::assertSame('17000.00', $benar['baris'][1]['selisih']);
        self::assertSame(86000, array_sum($benar['baris'][1]['hasil_pemetaan']['bulan']));
        self::assertSame('295000.00', $benar['baris'][2]['total_hitung']);
        self::assertSame('147500.000000', $benar['ringkasan']['harga_tertinggi'][$rock['id']]);
    }
}
