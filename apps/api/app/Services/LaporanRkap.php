<?php

namespace App\Services;

use App\Domain\Hitung\ArusKas;
use App\Domain\Hitung\MesinAnggaran;
use App\Domain\Hitung\PosAnggaran;
use App\Integrasi\GalatMcp;
use App\Integrasi\McpClient;
use Brick\Math\BigDecimal;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

// API-60..64, SRS-30/31; semua anggaran laporan memakai RKAP Berlaku.
final class LaporanRkap
{
    public function __construct(private PenyusunanRkap $anggaran, private RealisasiRkap $realisasi, private McpClient $mcp) {}

    public function dasbor(Request $request, int $tahun): array
    {
        $versi = PublikasiRkap::berlaku($tahun);

        if ($versi) {
            return $this->anggaran->daftar($request, $versi->id);
        }
        if (in_array($request->user()->peran, ['MANAJER_KEBUN', 'STAFF_AGRONOMI', 'MANAJER_KEUANGAN', 'DIREKTUR_OPERASIONAL', 'DIREKTUR_KEUANGAN'], true)) {
            $draf = DB::table('rkap_versi as v')->join('tahun_anggaran as t', 't.id', '=', 'v.tahun_anggaran_id')
                ->where('t.tahun', $tahun)->where('v.status', 'draf')->orderByDesc('v.created_at')->orderByDesc('v.id')->value('v.id');
            if ($draf !== null) {
                return ['label_versi' => 'Draf — belum disahkan', ...$this->anggaran->daftar($request, $draf)];
            }
        }

        return ['versi' => null, 'keterangan' => 'Belum ada RKAP Berlaku untuk tahun ini.', 'unit' => [],
            'total' => ['kg' => null, 'pendapatan' => null, 'biaya' => null, 'opex' => null, 'capex' => null,
                'cop_kebun' => null, 'hpp_lapangan' => null, 'hpp' => null, 'ebitda' => null,
                'laba_sebelum_penyusutan_pajak' => null, 'belum_terpetakan' => null, 'laba' => null, 'profit_loss' => null]];
    }

    public function serapan(Request $request, int $tahun, ?string $unit, int $bulan): array
    {
        [$versi, $units] = $this->cakupan($request, $tahun, $unit);
        $hasil = $this->realisasi->ambil($tahun, $units->all(), $bulan, ['pdo']);
        $ref = $this->unitPdo($units);
        $nama = array_column($this->subkategori(), 'name', 'id');
        $rows = [];
        if ($versi) {
            foreach (DB::table('pagu')->where('rkap_versi_id', $versi->id)->whereIn('unit_ref', array_keys($ref))->get() as $b) {
                $rows[$b->unit_ref][$b->subkategori_ref][$b->bulan]['anggaran'] = $b->nilai;
                $nama[$b->subkategori_ref] ??= $b->subkategori_nama;
            }
        }
        foreach ($hasil['pdo'] as $b) {
            if (! isset($ref[$b['unit_ref']])) {
                continue;
            }
            $data = &$rows[$b['unit_ref']][$b['subkategori_ref']][$b['bulan']];
            $data['pengajuan'] = $b['pengajuan'];
            // SRS-31, MCP-04: bulan pengelompokan = bulan periode PDO.
            $data['ditransfer'] = $b['ditransfer'] ?? null;
            $data['realisasi'] = $b['realisasi'];
            unset($data);
        }
        $baris = [];
        $kartuTotal = ['pengajuan' => [], 'ditransfer' => []];
        foreach ($rows as $id => $kategori) {
            foreach ($kategori as $sub => $r) {
                $bulanData = array_map(fn ($i) => ($r[$i] ?? []) + ['anggaran' => $versi ? 0 : null,
                    'pengajuan' => null, 'ditransfer' => null, 'realisasi' => null], range(1, 12));
                $bulanData = array_map(fn (array $b): array => [...$b, 'belum_ditransfer' => self::belum($b)], $bulanData);
                $total = [];
                foreach (['anggaran', 'pengajuan', 'ditransfer', 'realisasi'] as $kunci) {
                    $total[$kunci] = ArusKas::jumlah(array_column(array_slice($bulanData, 0, $bulan), $kunci));
                }
                $total['anggaran_setahun'] = ArusKas::jumlah(array_column($bulanData, 'anggaran'));
                $total['belum_ditransfer'] = self::belum($total);
                $total['serapan'] = $total['realisasi'] !== null && $total['anggaran'] !== null
                    ? MesinAnggaran::rasio((string) BigDecimal::of($total['realisasi'])->multipliedBy(100), $total['anggaran']) : null;
                foreach (['pengajuan', 'ditransfer'] as $kunci) {
                    $kartuTotal[$kunci][] = $total[$kunci];
                }
                $baris[] = ['unit_kode' => $ref[$id], 'subcategory_id' => $sub, 'subcategory_name' => $nama[$sub] ?? null,
                    'bulan' => $bulanData, 'total' => $total];
            }
        }
        // SRS-31: kartu ringkasan Ditransfer s.d. <bulan> — nilai, % dari pengajuan, belum ditransfer.
        $pengajuan = ArusKas::jumlah($kartuTotal['pengajuan']);
        $ditransfer = ArusKas::jumlah($kartuTotal['ditransfer']);
        $kartu = [
            'kode' => 'ditransfer', 'nama' => 'Ditransfer', 'bulan_sd' => $bulan,
            'nilai' => $ditransfer, 'pengajuan' => $pengajuan,
            'persen_pengajuan' => $ditransfer !== null && $pengajuan !== null && BigDecimal::of($pengajuan)->isPositive()
                ? MesinAnggaran::rasio((string) BigDecimal::of($ditransfer)->multipliedBy(100), $pengajuan) : null,
            'belum_ditransfer' => self::belum(['pengajuan' => $pengajuan, 'ditransfer' => $ditransfer]),
            // X-01: sumber PDO belum mengirim `ditransfer`; layar menulis "—" dengan catatan sumber.
            'tersedia' => $ditransfer !== null,
        ];

        return ['versi' => $versi, 'bulan_sd' => $bulan, 'baris' => $baris, 'kartu' => $kartu, 'meta' => $hasil['meta']];
    }

    public function produksi(Request $request, int $tahun, string $unit): array
    {
        [$versi, $units] = $this->cakupan($request, $tahun, $unit);
        $u = $units->first();
        if (! $versi) {
            return ['versi' => null, 'unit' => null, 'bulan' => [], 'meta' => []];
        }
        abort_unless($u?->jenis === 'kebun', 404);
        $rencana = DB::table('produksi_rencana')->where('rkap_unit_id', $u->id)->get()->keyBy('bulan');
        $hasil = $this->realisasi->ambil($tahun, [$u], 12, ['panen']);
        $aktual = array_column($hasil['panen'], null, 'bulan');
        $kunci = array_flip(['kg', 'tandan', 'bjr', 'hari_panen', 'harga_tbs']);
        foreach ($aktual as $bulan => $row) {
            $nilai = array_intersect_key($row, $kunci);
            $aktual[$bulan] = array_filter($nilai, fn ($v) => $v !== null) === [] ? null : $nilai;
        }

        return ['versi' => $versi, 'unit' => ['unit_kode' => $u->unit_kode],
            'bulan' => array_map(fn ($i) => ['bulan' => $i,
                'anggaran' => isset($rencana[$i]) ? array_intersect_key((array) $rencana[$i], $kunci) : null,
                'realisasi' => $aktual[$i] ?? null], range(1, 12)),
            'meta' => $hasil['meta']];
    }

    public function konsolidasi(Request $request, int $tahun, string $tingkat): array
    {
        [$versi, $units] = $this->cakupan($request, $tahun);
        $hasil = [];
        if ($tingkat === 'pusat') {
            foreach ($units as $u) {
                foreach ($this->anggaran->pohon($u)['pusat_biaya'] as $p) {
                    $kode = $p['kode'];
                    $hasil[$kode] ??= ['kode' => $kode, 'nama' => $p['nama'], 'total' => '0', 'bulan' => array_fill(0, 12, 0)];
                    $hasil[$kode]['total'] = ArusKas::jumlah([$hasil[$kode]['total'], $p['total']]);
                    $hasil[$kode]['bulan'] = array_map(fn ($a, $b) => $a + $b, $hasil[$kode]['bulan'], $p['bulan']);
                }
            }
        } elseif ($versi) {
            $nama = $this->subkategori();
            foreach (DB::table('pagu')->where('rkap_versi_id', $versi->id)->whereIn('unit_ref', array_keys($this->unitPdo($units)))->get() as $b) {
                $sub = $nama[$b->subkategori_ref] ?? [];
                $kategori = $sub['category'] ?? [];
                $kode = $tingkat === 'kategori' ? ($kategori['id'] ?? 'belum_dipetakan') : $b->subkategori_ref;
                $label = $tingkat === 'kategori' ? ($kategori['name'] ?? 'Kategori belum dipetakan') : ($b->subkategori_nama ?? $sub['name'] ?? $kode);
                $hasil[$kode] ??= ['kode' => $kode, 'nama' => $label, 'total' => '0', 'bulan' => array_fill(0, 12, 0)];
                $hasil[$kode]['total'] = ArusKas::jumlah([$hasil[$kode]['total'], $b->nilai]);
                $hasil[$kode]['bulan'][$b->bulan - 1] += $b->nilai;
            }
        }

        return ['versi' => $versi, 'tingkat' => $tingkat, 'baris' => array_values($hasil)];
    }

    public function arusKas(Request $request, int $tahun, string $filter, int $bulan, bool $rinci): array
    {
        [$versi, $units] = $this->cakupan($request, $tahun, filter: $filter);
        $ho = $filter === 'ho' || ($units->isNotEmpty() && $units->every(fn ($u) => $u->jenis === 'ho'));
        $hasil = $this->realisasi->ambil($tahun, $units->all(), $bulan, $ho ? ['pdo', 'mekari'] : ['pdo', 'panen', 'pmo', 'mekari']);
        $nol = array_fill(0, 12, 0);
        $kosong = array_fill(0, 12, null);
        $anggaranBiaya = $rilBiaya = $anggaranKg = $anggaranPend = $rilKg = $rilSp = $rilTransfer = $pusat = $peta = $perUnit = [];
        $anggaranPosPend = $rilPos = [];
        $pdoUnit = $this->unitPdo($units);
        $proyekRef = [];
        foreach ($units as $u) {
            $uid = $u->unit_kode;
            $ref = $u->jenis === 'proyek' ? $u->unit_pdo_pengendali_ref : $u->unit_ref;
            if ($u->jenis === 'proyek' && $ref) {
                $proyekRef[$ref] = true;
                $peta[$ref]['*']['INV'] = true;
            }
            foreach ($this->anggaran->pohon($u)['pusat_biaya'] as $p) {
                $kode = $p['kode'];
                // K-35: pusat biaya pendapatan (PDL/PTR) masuk bagian PENDAPATAN, bukan BIAYA.
                if (PosAnggaran::golonganPusat($kode) === 'pendapatan') {
                    foreach ($p['bulan'] as $i => $n) {
                        $anggaranPosPend[$kode][$i][] = $n;
                    }

                    continue;
                }
                $pusat[$kode][$uid]['anggaran'] = $p['bulan'];
                foreach ($p['kelompok'] as $g) {
                    foreach ($g['baris'] as $r) {
                        if ($ref && ($r['subkategori_ref'] ?? null)) {
                            $peta[$ref][$r['subkategori_ref']][$kode] = true;
                        }
                    }
                }
                foreach ($p['bulan'] as $i => $n) {
                    $anggaranBiaya[$i][] = $n;
                }
            }
            if ($u->jenis !== 'kebun') {
                continue;
            }
            $kg = DB::table('produksi_rencana')->where('rkap_unit_id', $u->id)->pluck('kg', 'bulan');
            $harga = DB::table('asumsi_tahunan')->where('kebun_kode', $u->kebun_kode)->where('kunci', 'harga_tbs')
                ->where('ref_tidak_ditemukan', false)->where('tahun_anggaran_id',
                    DB::table('tahun_anggaran')->where('tahun', $tahun)->value('id'))->value('nilai');
            $perUnit = array_map(fn ($i) => $kg[$i] ?? 0, range(1, 12));
            $pend = MesinAnggaran::pendapatan($perUnit, $harga);
            foreach ($perUnit as $i => $n) {
                $anggaranKg[$i][] = $n;
                $anggaranPend[$i][] = $pend[$i] ?? ($n == 0 ? 0 : null);
            }
        }
        $tanpaPusat = false;
        foreach ($hasil['pdo'] as $r) {
            $ref = $r['unit_ref'];
            if (! isset($pdoUnit[$ref]) || ($hasil['rpl_sumber'] === 'pmo' && isset($proyekRef[$ref]))) {
                continue;
            }
            $i = $r['bulan'] - 1;
            if ($i >= $bulan || $r['realisasi'] === null) {
                continue;
            }
            $rilBiaya[$i][] = $r['realisasi'];
            $opsi = array_keys($peta[$ref][$r['subkategori_ref']] ?? $peta[$ref]['*'] ?? []);
            if (count($opsi) === 1) {
                $pusat[$opsi[0]][$pdoUnit[$ref]]['realisasi'][$i][] = $r['realisasi'];
            } else {
                $tanpaPusat = true;
                $pusat['TANPA_PUSAT'][$pdoUnit[$ref]]['realisasi'][$i][] = $r['realisasi'];
            }
        }
        if ($hasil['rpl_sumber'] === 'pmo') {
            $kodeProyek = $units->where('jenis', 'proyek')->pluck('unit_kode', 'id');
            foreach ($hasil['pmo'] as $r) {
                $uid = $kodeProyek[$r['rkap_unit_id']] ?? null;
                $i = $r['bulan'] - 1;
                if ($uid !== null && $i < $bulan && $r['nilai'] !== null) {
                    $rilBiaya[$i][] = $r['nilai'];
                    $pusat['INV'][$uid]['realisasi'][$i][] = $r['nilai'];
                }
            }
        }
        foreach ($hasil['panen'] as $r) {
            $i = $r['bulan'] - 1;
            if (! $ho && $i < $bulan) {
                $rilKg[$i][] = $r['kg'] ?? null;
                $rilSp[$i][] = $r['pendapatan_sp'] ?? null;
            }
        }
        // K-36 / MCP-13: pendapatan lain-lain, pendapatan ternak, dan beban bunga dari Mekari.
        foreach ($hasil['mekari_pos'] as $r) {
            $i = $r['bulan'] - 1;
            if ($i < $bulan && $r['nilai'] !== null) {
                $rilPos[$r['jenis']][$i][] = $r['nilai'];
                if ($r['jenis'] === 'beban_bunga') {
                    $rilBiaya[$i][] = $r['nilai'];
                }
            }
        }

        $seri = fn ($v) => array_map(fn ($i) => ArusKas::jumlah($v[$i] ?? []), range(0, 11));
        $aBiaya = $versi ? array_map(fn ($n) => $n ?? 0, $seri($anggaranBiaya)) : $kosong;
        $rBiaya = $seri($rilBiaya);
        // SRS-30 (K-35): BIAYA dipisah OPEX dan CAPEX, masing-masing bersubtotal; total = OPEX + CAPEX.
        $kelompokBiaya = ['opex' => [], 'capex' => []];
        $subtotal = ['opex' => ['a' => [], 'r' => []], 'capex' => ['a' => [], 'r' => []]];
        foreach ($pusat as $kode => $us) {
            $label = PenyusunanRkap::PUSAT[$kode] ?? 'Pusat biaya belum terpetakan';
            $bagianKode = PosAnggaran::golonganPusat($kode) === 'capex' ? 'capex' : 'opex';
            $aPusat = $rPusat = [];
            foreach ($us as $u => $data) {
                foreach ($data['anggaran'] ?? [] as $i => $n) {
                    $aPusat[$i][] = $n;
                }
                foreach ($data['realisasi'] ?? [] as $i => $rr) {
                    $rPusat[$i] = [...($rPusat[$i] ?? []), ...$rr];
                }
            }
            // K-36: realisasi beban bunga & bank berasal dari Mekari, bukan PDO.
            $aSeri = $versi ? array_map(fn ($n) => $n ?? 0, $seri($aPusat)) : $kosong;
            $rSeri = $kode === 'HBB' ? $seri($rilPos['beban_bunga'] ?? []) : $seri($rPusat);
            $kelompokBiaya[$bagianKode][] = ArusKas::baris($kode, $label, $aSeri, $rSeri, $bulan);
            foreach (range(0, 11) as $i) {
                $subtotal[$bagianKode]['a'][$i][] = $aSeri[$i];
                $subtotal[$bagianKode]['r'][$i][] = $rSeri[$i];
            }
            if ($rinci) {
                foreach ($us as $u => $data) {
                    $kelompokBiaya[$bagianKode][] = ArusKas::baris($kode.'_'.$u, '↳ '.$u,
                        $data['anggaran'] ?? ($versi ? $nol : $kosong), $seri($data['realisasi'] ?? []), $bulan);
                }
            }
        }
        if (isset($rilPos['beban_bunga']) && ! isset($pusat['HBB'])) {
            $kelompokBiaya['opex'][] = ArusKas::baris('HBB', PenyusunanRkap::PUSAT['HBB'],
                $versi ? $nol : $kosong, $seri($rilPos['beban_bunga']), $bulan);
            foreach (range(0, 11) as $i) {
                $subtotal['opex']['a'][$i][] = $versi ? 0 : null;
                $subtotal['opex']['r'][$i][] = $seri($rilPos['beban_bunga'])[$i];
            }
        }
        $barisBiaya = [];
        foreach (['opex' => 'Biaya operasional (OPEX)', 'capex' => 'Investasi (CAPEX)'] as $golongan => $judul) {
            if ($kelompokBiaya[$golongan] === []) {
                continue;
            }
            $barisBiaya = [...$barisBiaya, ...$kelompokBiaya[$golongan],
                ArusKas::baris('subtotal_'.$golongan, 'Subtotal '.$judul,
                    $seri($subtotal[$golongan]['a']), $seri($subtotal[$golongan]['r']), $bulan)];
        }
        $biaya = ArusKas::baris('total_biaya', 'Total biaya', $aBiaya, $rBiaya, $bulan);
        $bagian = ['biaya' => ['kode' => 'biaya', 'nama' => 'Biaya', 'baris' => [...$barisBiaya, $biaya]]];
        $kartu = [ArusKas::kartu('biaya', 'Biaya', $biaya, true)];
        $data = ['versi' => $versi, 'filter' => $filter, 'bulan_sd' => $bulan, 'meta' => [
            ...$hasil['meta'], 'pusat_tidak_terpetakan' => $tanpaPusat,
        ]];
        if ($ho) {
            $kartu[] = ['kode' => 'selisih_biaya', 'nama' => 'Selisih biaya', ...$biaya['total'], 'capaian' => null, 'status' => $kartu[0]['status']];
            $kartu[] = ['kode' => 'sisa_anggaran', 'nama' => 'Sisa anggaran setahun', 'anggaran' => $biaya['setahun'],
                'realisasi' => ArusKas::beda($biaya['setahun'], $biaya['total']['realisasi']), 'selisih' => null, 'capaian' => null, 'status' => null];

            return [...$data, 'anggaran_kosong' => (float) $biaya['setahun'] === 0.0, 'kartu' => $kartu, 'bagian' => array_values($bagian)];
        }

        $aPend = $versi ? array_map(fn ($i) => in_array(null, $anggaranPend[$i] ?? [], true) ? null
            : (ArusKas::jumlah($anggaranPend[$i] ?? []) ?? 0), range(0, 11)) : $kosong;
        $ton = fn ($n) => $n === null ? null : MesinAnggaran::rasio($n, 1000, 3);
        $aKg = $versi ? array_map(fn ($n) => $ton($n ?? 0), $seri($anggaranKg)) : $kosong;
        $rKg = array_map($ton, $seri($rilKg));
        $sp = $seri($rilSp);
        $unitKebun = $units->where('jenis', 'kebun')->pluck('unit_ref')->unique()->count();
        foreach ($hasil['mekari'] as $r) {
            $rilTransfer[$r['bulan'] - 1][] = $r['nilai'];
        }
        $transfer = array_map(function ($i) use ($rilTransfer, $unitKebun) {
            $v = $rilTransfer[$i] ?? [];

            return count($v) === $unitKebun && $v !== [] && ! in_array(null, $v, true) ? array_sum($v) : null;
        }, range(0, 11));
        // K-35/K-36: pendapatan lain-lain (P2) dan pendapatan ternak (P3) — anggaran dari pusat biaya
        // PDL/PTR, realisasi dari Mekari (MCP-13).
        $barisPendLain = [];
        $aPendTotal = $aPend;
        $rPendTotal = $transfer;
        foreach (['PDL' => ['P2', 'pendapatan_lain', 'Pendapatan lain-lain'],
            'PTR' => ['P3', 'pendapatan_ternak', 'Pendapatan ternak']] as $pusatKode => [$pos, $jenis, $label]) {
            if (! isset($anggaranPosPend[$pusatKode]) && ! isset($rilPos[$jenis])) {
                continue;
            }
            $aPos = $versi ? array_map(fn ($n) => $n ?? 0, $seri($anggaranPosPend[$pusatKode] ?? [])) : $kosong;
            $rPos = $seri($rilPos[$jenis] ?? []);
            $barisPendLain[] = ArusKas::baris($pos, $label, $aPos, $rPos, $bulan);
            $aPendTotal = array_map(ArusKas::jumlah(...), array_map(fn ($a, $b) => [$a, $b], $aPendTotal, $aPos));
            $rPendTotal = array_map(ArusKas::jumlah(...), array_map(fn ($a, $b) => [$a, $b], $rPendTotal, $rPos));
        }
        $pend = ArusKas::baris('total_pendapatan', 'Total pendapatan (Mekari)', $aPendTotal, $rPendTotal, $bulan);
        $bagian['pendapatan'] = ['kode' => 'pendapatan', 'nama' => 'Pendapatan', 'baris' => [
            ArusKas::baris('produksi', 'Produksi TBS', $aKg, $rKg, $bulan, 'ton'),
            ArusKas::baris('pendapatan_sp', 'Pendapatan — SP', $aPend, $sp, $bulan),
            ArusKas::baris('pendapatan_mekari', 'Pendapatan — Mekari', $aPend, $transfer, $bulan),
            ArusKas::baris('selisih_sp', 'Selisih Mekari − SP', $kosong, array_map(ArusKas::beda(...), $transfer, $sp), $bulan),
            ...$barisPendLain,
            $pend,
        ]];
        $aCash = array_map(ArusKas::beda(...), $aPendTotal, $aBiaya);
        $rCash = array_map(ArusKas::beda(...), $rPendTotal, $rBiaya);
        $cash = ArusKas::baris('cash_bulan', 'Posisi cash bulan berjalan', $aCash, $rCash, $bulan);
        $bagian['posisi_cash'] = ['kode' => 'posisi_cash', 'nama' => 'Posisi cash', 'baris' => [
            $cash, ArusKas::baris('cash_kumulatif', 'Posisi cash kumulatif', ArusKas::kumulatif($aCash), ArusKas::kumulatif($rCash), $bulan, kumulatif: true),
        ]];

        return [...$data, 'anggaran_kosong' => false, 'pendapatan_mekari_status' => ($unitKebun === 0 || ! empty($hasil['mekari_belum_dipetakan'])) ? 'belum dipetakan' : null,
            'kartu' => [ArusKas::kartu('pendapatan', 'Pendapatan (transfer)', $pend), $kartu[0], ArusKas::kartu('surplus', 'Surplus / Minus', $cash)],
            'bagian' => [$bagian['pendapatan'], $bagian['biaya'], $bagian['posisi_cash']]];
    }

    /** SRS-31: selisih pengajuan − ditransfer; `null` bila salah satu belum tersedia. */
    private static function belum(array $nilai): ?string
    {
        if ($nilai['pengajuan'] === null || ($nilai['ditransfer'] ?? null) === null) {
            return null;
        }
        $selisih = BigDecimal::of($nilai['pengajuan'])->minus($nilai['ditransfer']);

        return $selisih->isPositive() ? (string) $selisih : null;
    }

    private function cakupan(Request $request, int $tahun, ?string $unit = null, string $filter = 'semua'): array
    {
        $versi = PublikasiRkap::berlaku($tahun);
        if (! $versi) {
            return [null, collect()];
        }
        $q = DB::table('rkap_unit as u')->leftJoin('proyek_tanam_ulang as p', 'p.rkap_unit_id', '=', 'u.id')
            ->where('u.rkap_versi_id', $versi->id)->select('u.*', 'p.unit_pdo_pengendali_ref', 'p.pmo_proyek_sumber_ref');
        if (! $request->user()->punyaAksesSemuaUnit()) {
            $q->whereIn('u.unit_ref', $request->user()->unit_refs ?? []);
        }
        if ($unit !== null) {
            if (Str::isUuid($unit)) {
                $q->where('u.unit_ref', strtolower($unit))->where('u.jenis', '!=', 'proyek');
            } else {
                $q->where('u.unit_kode', strtoupper($unit));
            }
        }
        if (str_starts_with($filter, 'unit:')) {
            $unit = strtoupper(substr($filter, 5));
            $q->where('u.unit_kode', $unit);
        } elseif ($filter === 'ho') {
            $q->where('u.jenis', 'ho');
        } elseif (str_starts_with($filter, 'kebun:')) {
            $q->where('u.jenis', '!=', 'ho')->where('u.kebun_kode', strtoupper(substr($filter, 6)));
        }
        $rows = $q->orderBy('u.unit_kode')->get();
        abort_if($unit !== null && $rows->isEmpty(), 404);

        return [$versi, $rows];
    }

    private function unitPdo(Collection $units): array
    {
        return $units->reduce(function (array $peta, object $u): array {
            $ref = $u->jenis === 'proyek' ? $u->unit_pdo_pengendali_ref : $u->unit_ref;
            if ($ref) {
                $peta[$ref] ??= $u->unit_kode;
            }

            return $peta;
        }, []);
    }

    private function subkategori(): array
    {
        try {
            return array_column($this->mcp->panggil('list_subcategories', ['include_inactive' => true])['data'], null, 'id');
        } catch (GalatMcp) {
            return [];
        }
    }
}
