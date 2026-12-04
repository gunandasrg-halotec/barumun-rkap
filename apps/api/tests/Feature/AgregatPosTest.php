<?php

namespace Tests\Feature;

use App\Domain\Hitung\AgregatPos;
use App\Domain\Hitung\RingkasanAnggaran;
use PHPUnit\Framework\TestCase;

// S1-02: CALC-04, CALC-10, BR-HIT-06/07, BR-STR-01 — angka acuan dari mockup `#/anggaran` (KP, BN, JM).
final class AgregatPosTest extends TestCase
{
    // Pohon anggaran KP 2027 di mockup, dipetakan per SRS-09a.
    private const KP_POS = [
        'A1' => '710902635',   // Panen: biaya panen + alat panen
        'A2' => '611405920',   // Angkutan + traksi
        'A3' => '1763926735',  // Pemupukan SM I & II + jangkos
        'A4' => '316355548',   // Gaji mandor + pemeliharaan tanaman + tunas + lain-lain
        'A5' => '194900000',   // Pemeliharaan jalan & parit
        'C1' => '845750489',   // Pemeliharaan TBM II + TBM III
        'C2' => '130890804',   // Bibitan
    ];

    private const KP_KG = 3527000;

    private const KP_LUAS_TM = '162.87';

    public function test_calc04_cop_kebun_hpp_lapangan_opex_capex_dan_laba_kp(): void
    {
        $pusat = ['TM' => '2275182283', 'PNN' => '710902635', 'ANG' => '611405920',
            'TBM3' => '725354718', 'TBM2' => '120395771', 'BIB' => '130890804'];
        $kg = array_fill(0, 12, 0);
        $kg[0] = self::KP_KG;
        $kp = RingkasanAnggaran::unit($pusat, self::KP_POS, $kg, self::KP_LUAS_TM, '3000', 'kebun');

        // BR-HIT-06: COP kebun KP = A1..A6 ÷ kg = Rp 1.020/kg.
        self::assertSame('3597490838', $kp['opex']);
        self::assertSame('1019.99', $kp['cop_kebun']);
        self::assertSame('1019.99', $kp['hpp_lapangan']);
        // BR-STR-01: CAPEX = C1 + C2, tidak masuk laba rugi.
        self::assertSame('976641293', $kp['capex']);
        // BR-HIT-07: laba KP = pendapatan (3.527.000 kg × Rp 3.000) − A1..A6 = Rp 6,98 M.
        self::assertSame('10581000000.00', $kp['pendapatan']);
        self::assertSame('6983509162.00', $kp['laba']);
    }

    public function test_calc04_laba_ho_null_dan_laba_ternak_dari_p3_dikurangi_t(): void
    {
        // BR-HO-01: Head Office tanpa pendapatan dan tanpa laba.
        $ho = RingkasanAnggaran::unit(['HGS' => '100'], ['B1' => '100'], [], null, null, 'ho');
        self::assertNull($ho['laba']);
        self::assertNull($ho['pendapatan']);
        self::assertNull($ho['cop_kebun']);
        self::assertSame('100', $ho['opex']);

        // BR-TRK-01: laba ternak = P3 − T; tanpa produksi TBS, ton/ha, COP.
        $ternak = RingkasanAnggaran::unit(['TRN' => '257680000'], ['T' => '257680000', 'P3' => '300000000'], [], null, null, 'ternak');
        self::assertSame('42320000', $ternak['laba']);
        self::assertNull($ternak['kg']);
        self::assertNull($ternak['cop_kebun']);

        // Seluruh biaya proyek tanam ulang CAPEX; laba tidak dihitung.
        $proyek = RingkasanAnggaran::unit(['INV' => '993135930'], ['C3' => '993135930'], [], null, null, 'proyek');
        self::assertNull($proyek['laba']);
        self::assertSame('993135930', $proyek['capex']);
        self::assertSame('0', $proyek['opex']);
    }

    public function test_calc10_ukuran_turunan_rp_ha_rp_kg_dan_persen_pendapatan(): void
    {
        $nilai = [...self::KP_POS, 'P1' => '10581000000'];
        $pos = array_column(AgregatPos::pos($nilai, [
            'luas_tm' => self::KP_LUAS_TM, 'luas_tbm' => '37.13', 'kg' => self::KP_KG, 'bibit' => 9000,
        ]), null, 'kode');

        // A3 Rp/ha TM = 1.763.926.735 ÷ 162,87 ha.
        self::assertSame('10830274', $pos['A3']['rp_ha']);
        self::assertSame('500.12', $pos['A3']['rp_kg']);
        self::assertSame('16.67', $pos['A3']['persen_pendapatan']);
        // C1 memakai luas TBM; C2 memakai jumlah bibit (CALC-10).
        self::assertSame('22778090', $pos['C1']['rp_ha']);
        self::assertSame('14543', $pos['C2']['rp_pokok']);
        // Pos tanpa nilai tetap dikirim dengan nilai 0 dan terisi: false (SRS-37).
        self::assertSame('0', $pos['B3']['nilai']);
        self::assertFalse($pos['B3']['terisi']);
        self::assertTrue($pos['A1']['terisi']);
        self::assertSame('Panen & potong buah', $pos['A1']['nama']);
    }

    public function test_calc10_baris_hasil_konsolidasi_ebitda_dan_belum_terpetakan(): void
    {
        $nilai = ['P1' => '1000', 'P2' => '100', 'P3' => '50', 'A1' => '400', 'A2' => '100',
            'T' => '30', 'B1' => '60', 'B2' => '40', 'B3' => '20', 'C1' => '500',
            AgregatPos::KUNCI_BELUM => '7'];
        $hasil = AgregatPos::hasil($nilai);

        self::assertSame('1150', $hasil['pendapatan']);
        self::assertSame('500', $hasil['biaya_produksi_kebun']);
        self::assertSame('600', $hasil['laba_kotor_kebun']);
        self::assertSame('20', $hasil['laba_ternak']);
        // EBITDA = pendapatan − A − T − B1 − B2 = 1150 − 500 − 30 − 100.
        self::assertSame('520', $hasil['ebitda']);
        self::assertSame('500', $hasil['laba_sebelum_penyusutan_pajak']);
        self::assertSame('500', $hasil['capex']);
        self::assertSame('650', $hasil['opex']);
        self::assertSame('7', $hasil[AgregatPos::KUNCI_BELUM]);
        // SRS-37: EBITDA hanya pada filter konsolidasi.
        self::assertNull(AgregatPos::hasil($nilai, false)['ebitda']);
    }

    public function test_calc10_angka_mockup_bn_dan_jm_terpisah_per_unit(): void
    {
        // BN (K-14/K-34): unit anggaran terpisah dari JM walau satu kebun.
        $bn = RingkasanAnggaran::unit(
            ['TM' => '594943080', 'PNN' => '205155949', 'ANG' => '186964000', 'TBM2' => '436007058'],
            ['A1' => '205155949', 'A2' => '186964000', 'A3' => '383443225', 'A4' => '92809855', 'A5' => '118690000', 'C1' => '436007058'],
            [...array_fill(0, 11, 0), 638950], '29.34', '2900', 'kebun',
        );
        self::assertSame('987063029', $bn['opex']);
        self::assertSame('1544.82', $bn['cop_kebun']);
        self::assertSame('436007058', $bn['capex']);

        $jm = RingkasanAnggaran::unit(
            ['TM' => '432621148', 'PNN' => '148788128', 'ANG' => '79490000'],
            ['A1' => '148788128', 'A2' => '79490000', 'A3' => '284082525', 'A4' => '89818623', 'A5' => '58720000'],
            [...array_fill(0, 11, 0), 282000], '31.92', '2900', 'kebun',
        );
        self::assertSame('660899276', $jm['opex']);
        self::assertSame('0', $jm['capex']);
        self::assertSame('817800000.00', $jm['pendapatan']);
    }
}
