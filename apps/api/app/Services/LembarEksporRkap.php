<?php

namespace App\Services;

use App\Http\Controllers\BiayaUmumController;
use App\Http\Controllers\ProduksiRkbController;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

// SRS-32: ambil sumber dan hitungan yang sama dengan layar.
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
            $hasil['Areal Statemen'] = [
                ['Blok', 'Fase atau penggunaan', 'Luas (ha)', 'Pokok'],
                ...array_map(fn ($b) => [$b['blok_kode'], $b['fase'], $b['luas_ha'], $b['pokok']], $blok),
                ...array_map(fn ($b) => ['Non-tanaman', $b['jenis'], $b['luas_ha'], null], $non),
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
                ...DB::table('rkb as r')->join('kegiatan as k', 'k.id', '=', 'r.kegiatan_id')
                    ->leftJoin('areal_statemen as a', function ($join) use ($u): void {
                        $join->on('a.blok_ref', '=', 'r.blok_ref')->where('a.tahun_anggaran_id', $u->tahun_anggaran_id)
                            ->where('a.unit_ref', $u->unit_ref);
                    })->where('r.rkap_unit_id', $u->id)->orderBy('r.bulan')->orderBy('k.kode')->orderBy('r.blok_ref')
                    ->get(['k.nama', 'r.blok_ref', 'a.blok_kode', 'r.bulan', 'r.volume'])
                    ->map(fn ($r) => [$r->nama, $r->blok_kode ?? $r->blok_ref, self::BULAN[$r->bulan - 1], $r->volume])->all(),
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
