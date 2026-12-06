<?php

namespace App\Services;

use App\Domain\Hitung\AgregatPos;
use App\Http\Controllers\BiayaUmumController;
use App\Http\Controllers\ProduksiRkbController;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

// SRS-32, SRS-37: ambil sumber dan hitungan yang sama dengan layar.
final class LembarEksporRkap
{
    public const BULAN = ['Jan', 'Feb', 'Mar', 'Apr', 'Mei', 'Jun', 'Jul', 'Agu', 'Sep', 'Okt', 'Nov', 'Des'];

    public function __construct(private readonly PenyusunanRkap $susun, private readonly ArealStatemen $areal) {}

    public function unit(Request $request, array $param): array
    {
        $u = KonteksRkap::unit($request, $param['versi'], $param['unit']);
        $hasil = [];
        if ($u->jenis === 'kebun') {
            $blok = $this->areal->baris('areal_statemen', $u->tahun_anggaran_id, $u->unit_ref);
            $non = $this->areal->baris('luas_non_tanaman', $u->tahun_anggaran_id, $u->unit_ref);
            $kodeBlok = array_column($blok, 'blok_kode', 'blok_ref');
            $hasil['Areal Statemen'] = [
                ['Blok', 'Tahun tanam', 'Fase atau penggunaan', 'Luas (ha)', 'Pokok'],
                ...array_map(fn ($b) => [$b['blok_kode'], $b['tahun_tanam'] ?: null, $b['fase'], $b['luas_ha'], $b['pokok']], $blok),
                ...array_map(fn ($b) => ['Non-tanaman', null, $b['jenis'], $b['luas_ha'], null], $non),
            ];
            $produksi = app(ProduksiRkbController::class)->produksi($request, $param['versi'], $u->id)->getData(true)['data'];
            $hasil['Produksi'] = [
                ['Bulan', 'Kg', 'Tandan', 'Hari panen', 'Sebaran (%)', 'Pendapatan (Rp)'],
                ...array_map(fn ($b) => [self::BULAN[$b['bulan'] - 1], $b['kg'], $b['tandan'], $b['hari_panen'],
                    $b['sebaran_persen'], $b['pendapatan']], $produksi['bulan']),
            ];
        }

        $pohon = $this->susun->pohon($u);
        $pusat = array_column($pohon['pusat_biaya'], null, 'kode');
        $lembarBiaya = [
            'TBM1' => 'Pemel. TBM I', 'TBM2' => 'Pemel. TBM II', 'TBM3' => 'Pemel. TBM III', 'BIB' => 'Bibitan',
            'TRK' => 'Traksi', 'TRN' => 'Ternak', 'INV' => 'Investasi', 'HGS' => 'Gaji HO', 'HBU' => 'Biaya Umum HO',
        ];
        foreach (['TM' => 'Pemel. TM', 'PNN' => 'Panen', 'ANG' => 'Angkutan'] as $kode => $nama) {
            if (isset($pusat[$kode])) {
                $hasil[$nama] = $this->biaya($pusat[$kode]);
            }
        }

        if ($u->jenis === 'kebun') {
            $rekap = collect($this->susun->daftar($request, $param['versi'])['unit'])->firstWhere('id', $u->id);
            $hasil['HPP'] = [
                ['Uraian', 'Nilai'],
                ['Pemeliharaan TM (Rp)', $pusat['TM']['total'] ?? null],
                ['Panen (Rp)', $pusat['PNN']['total'] ?? null],
                ['Angkutan (Rp)', $pusat['ANG']['total'] ?? null],
                ['Produksi (kg)', $rekap['kg']],
                ['HPP (Rp/kg)', $rekap['hpp']],
                ['Biaya unit (Rp)', $rekap['biaya']],
            ];
            $hasil['RKB'] = [
                ['Kegiatan', 'Blok', 'Bulan', 'Volume'],
                // ENT-15: satu blok bisa punya beberapa baris areal, jadi kodenya dipetakan di
                // sini — join langsung akan menggandakan baris RKB.
                ...DB::table('rkb as r')->join('kegiatan as k', 'k.id', '=', 'r.kegiatan_id')
                    ->where('r.rkap_unit_id', $u->id)->orderBy('r.bulan')->orderBy('k.kode')->orderBy('r.blok_ref')
                    ->get(['k.nama', 'r.blok_ref', 'r.bulan', 'r.volume'])
                    ->map(fn ($r) => [$r->nama, $kodeBlok[$r->blok_ref] ?? $r->blok_ref, self::BULAN[$r->bulan - 1], $r->volume])->all(),
            ];
            $hasil['Biaya Umum'] = $this->umum($request, $param, $u);
        }
        foreach ($lembarBiaya as $kode => $nama) {
            if (isset($pusat[$kode])) {
                $hasil[$nama] = $this->biaya($pusat[$kode]);
            }
        }

        return array_replace(['Ringkasan' => [
            ['Unit', 'Tahun', 'Versi', 'Status', 'Biaya (Rp)'],
            [$u->unit_kode, $u->tahun, KonteksRkap::versi($request, $param['versi'])->kode, $u->status_versi, $pohon['total']],
        ]], $hasil);
    }

    public function arusKas(Request $request, array $param): array
    {
        $data = app(LaporanRkap::class)->arusKas($request, (int) $param['tahun'], strtolower($param['filter'] ?? 'semua'),
            (int) ($param['bulan_sd'] ?? now()->month), (bool) ($param['rinci_unit'] ?? false));
        $pembuka = [
            ['Filter', 'Bulan s.d.', 'Versi'],
            [$data['filter'], $data['bulan_sd'], ((array) $data['versi'])['kode'] ?? 'Belum ada versi berlaku'],
        ];
        $header = ['Uraian', 'Satuan'];
        foreach ([...self::BULAN, 'Total s.d.'] as $label) {
            array_push($header, "$label A", "$label R", "$label S");
        }
        $header[] = 'Anggaran setahun';

        $tabel = [$header];
        foreach ($data['bagian'] as $bagian) {
            $tabel[] = [$bagian['nama']];
            foreach ($bagian['baris'] as $baris) {
                $row = [$baris['nama'], $baris['satuan']];
                foreach ([...$baris['bulan'], $baris['total']] as $b) {
                    array_push($row, $b['anggaran'] ?? null, $b['realisasi'] ?? null, $b['selisih'] ?? null);
                }
                $row[] = $baris['setahun'];
                $tabel[] = $row;
            }
        }

        return ['Ringkasan' => $pembuka, 'Arus Kas' => $tabel];
    }

    /**
     * SRS-37 Ekspor: satu berkas, lembar `Konsolidasi` → `Kebun <nama>` (kebun > 1 unit) →
     * satu lembar per unit (≤ 31 karakter). Kolom: Pos, Uraian, Rp setahun, Rp/ha TM,
     * Rp/kg TBS, % pendapatan; setiap pos diikuti rincian `unit › pusat biaya › kelompok`.
     */
    public function anggaranTahunan(Request $request, array $param): array
    {
        $tahun = (int) $param['tahun'];
        $anggaran = app(AnggaranTahunan::class);
        $konsolidasi = $anggaran->laporan($request, $tahun, 'semua', 'pos', null);
        $judul = ['Anggaran Tahunan '.$tahun.' — '.($konsolidasi['versi']['kode'] ?? 'belum ada versi')
            .' · '.($konsolidasi['label_versi'] ?? 'Berlaku')];
        $lembar = ['Konsolidasi' => $this->lembarPos($judul, 'Konsolidasi', $konsolidasi, $anggaran, $request, $tahun, 'semua')];

        $unit = collect($konsolidasi['unit']);
        foreach ($unit->groupBy('kebun_kode') as $kebun => $anggota) {
            if ($anggota->count() < 2 || $kebun === null || $kebun === '') {
                continue;
            }
            $filter = 'kebun:'.strtolower($kebun);
            $lembar[$this->namaLembar('Kebun '.$kebun)] = $this->lembarPos($judul, 'Kebun '.$kebun,
                $anggaran->laporan($request, $tahun, $filter, 'pos', null), $anggaran, $request, $tahun, $filter);
        }
        foreach ($unit as $u) {
            $filter = 'unit:'.strtolower($u['unit']);
            $lembar[$this->namaLembar($u['unit'].' '.$u['nama'])] = $this->lembarPos($judul, $u['unit'],
                $anggaran->laporan($request, $tahun, $filter, 'pos', null), $anggaran, $request, $tahun, $filter);
        }

        return $lembar;
    }

    private function lembarPos(array $judul, string $nama, array $data, AnggaranTahunan $anggaran, Request $request, int $tahun, string $filter): array
    {
        $tabel = [['Pos', 'Uraian', 'Rp setahun', 'Rp/ha TM', 'Rp/kg TBS', '% pendapatan'], [...$judul, $nama]];
        $golongan = ['pendapatan' => 'PENDAPATAN', 'opex_kebun' => 'OPEX — A. Biaya produksi kebun',
            'opex_ternak' => 'OPEX — Ternak', 'opex_ho' => 'OPEX — B. G&A Head Office',
            'capex' => 'CAPEX — tidak masuk laba rugi'];
        $terakhir = null;
        foreach ($data['pos'] as $pos) {
            if ($pos['golongan'] !== $terakhir) {
                $terakhir = $pos['golongan'];
                $tabel[] = [null, $golongan[$terakhir] ?? $terakhir];
            }
            $tabel[] = [$pos['kode'], $pos['nama'], $pos['nilai'], $pos['rp_ha'], $pos['rp_kg'], $pos['persen_pendapatan']];
            foreach ($anggaran->laporan($request, $tahun, $filter, 'pos', $pos['kode'])['rinci']['item'] as $item) {
                foreach ($item['unit'] as $baris) {
                    $tabel[] = [null, '   '.$baris['unit'].' › '.$item['pusat_biaya'].' › '.$item['kelompok'], $baris['nilai']];
                }
            }
        }
        foreach (['pendapatan' => 'Total pendapatan', 'biaya_produksi_kebun' => 'Total biaya produksi kebun',
            'laba_kotor_kebun' => 'Laba kotor kebun (P1 + P2 − A)', 'laba_ternak' => 'Laba ternak (P3 − T)',
            'ebitda' => 'EBITDA', 'laba_sebelum_penyusutan_pajak' => 'Laba sebelum penyusutan & pajak',
            'capex' => 'Total CAPEX', AgregatPos::KUNCI_BELUM => 'Belum terpetakan'] as $kunci => $label) {
            if (($data['hasil'][$kunci] ?? null) !== null) {
                $tabel[] = [null, $label, $data['hasil'][$kunci]];
            }
        }

        return $tabel;
    }

    private function namaLembar(string $nama): string
    {
        return mb_substr(str_replace(['/', '\\', '?', '*', '[', ']', ':'], '-', $nama), 0, 31);
    }

    private function biaya(array $pusat): array
    {
        $tabel = [['Kelompok / uraian', 'Satuan', 'Volume', 'Dosis', 'Konversi', 'Rotasi', 'Tarif', 'Alokasi', ...self::BULAN, 'Setahun']];
        foreach ($pusat['kelompok'] as $g) {
            $tabel[] = [$g['nama'], ...array_fill(0, 7, null), ...$g['bulan'], $g['total']];
            foreach ($g['baris'] as $b) {
                $tabel[] = ['  '.$b['uraian'], $b['satuan_kode'] ?? null, $b['volume'] ?? null, $b['dosis'] ?? null,
                    $b['konversi'] ?? null, $b['rotasi'] ?? null, $b['tarif'] ?? null, $b['faktor_alokasi'] ?? null, ...$b['bulan'], $b['total']];
            }
        }
        $tabel[] = ['Total', ...array_fill(0, 7, null), ...$pusat['bulan'], $pusat['total']];

        return $tabel;
    }

    private function umum(Request $request, array $param, object $u): array
    {
        $grid = app(BiayaUmumController::class)->baca($request, $param['versi'], $u->id)->getData(true)['data']['kelompok'];
        $tabel = [
            [],
            [null, null, 'RENCANA ANGGARAN BIAYA UMUM'],
            [null, null, $u->unit_kode.' Tahun '.$u->tahun],
            [],
            [null, null, 'NO', 'URAIAN', 'JABATAN', 'ITEM', ...array_map('strtoupper', self::BULAN), 'JLH'],
            [],
            [],
        ];
        foreach ($grid as $g) {
            $tabel[] = [null, null, $g['kelompok_no'], $g['nama']];
            $jabatan = null;
            foreach ($g['item'] as $b) {
                if ($b['jabatan'] !== null && $b['jabatan'] !== $jabatan) {
                    $tabel[] = [null, null, null, null, $b['jabatan']];
                }
                $jabatan = $b['jabatan'];
                $tabel[] = [null, null, null, null, null, $b['uraian'], ...$b['bulan'], $b['total']];
            }
            $tabel[] = [];
        }

        return $tabel;
    }
}
