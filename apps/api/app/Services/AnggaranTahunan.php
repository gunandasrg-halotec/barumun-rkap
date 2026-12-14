<?php

namespace App\Services;

use App\Domain\Hitung\AgregatPos;
use App\Domain\Hitung\MesinAnggaran;
use App\Domain\Hitung\PosAnggaran;
use Brick\Math\BigDecimal;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

// API-70, SRS-37, CALC-10, FR-LAP-08, BR-STR-01/02, K-35.
final class AnggaranTahunan
{
    /** SRS-37: pos yang dikirim per filter. */
    private const POS_UNIT_KEBUN = ['P1', 'P2', 'A1', 'A2', 'A3', 'A4', 'A5', 'A6', 'C1', 'C2', 'C4'];

    private const POS_HO = ['B1', 'B2', 'B3', 'C4'];

    private const POS_TERNAK = ['P3', 'T', 'C4'];

    private const POS_PROYEK = ['C3'];

    public function __construct(private readonly PenyusunanRkap $susun, private readonly RealisasiRkap $realisasi) {}

    public function laporan(Request $request, int $tahun, string $filter, string $tampilan, ?string $rinci): array
    {
        [$versi, $label] = $this->versi($request, $tahun);
        $units = $versi === null ? collect() : $this->cakupan($request, $versi, $filter);
        $data = $units->map(fn (object $u): array => $this->unit($u, $versi->tahun_anggaran_id))->values();
        $kode = $this->posFilter($filter, $data);
        $nilai = $this->jumlahPos($data);
        $basis = $this->jumlahBasis($data);
        $konsolidasi = $filter === 'semua';

        $hasil = [
            'versi' => $versi === null ? null : array_intersect_key((array) $versi, array_flip(['id', 'kode', 'status', 'tahun'])),
            'filter' => $filter,
            'tampilan' => $tampilan,
            'pos' => match ($tampilan) {
                'unit' => $this->tampilanUnit($kode, $data, $nilai, $basis),
                'bulan' => $this->tampilanBulan($kode, $data, $nilai),
                default => AgregatPos::pos($nilai, $basis, $kode),
            },
            'hasil' => $this->hasil($nilai, $konsolidasi, $filter),
            'unit' => $data->map(fn (array $u): array => [
                'unit' => $u['unit_kode'], 'nama' => $u['nama'], 'jenis' => $u['jenis'], 'kebun_kode' => $u['kebun_kode'],
                'terisi' => $u['terisi'], ...$u['basis'],
            ])->all(),
            'asumsi' => $this->asumsi($versi, $data, $basis),
            'kpi' => $this->kpi($nilai, $basis, $konsolidasi, $this->jumlahPusat($data), $this->sortasi($versi, $units, $data, $nilai, $basis)),
        ];
        if ($label !== null) {
            $hasil['label_versi'] = $label;
        }
        if ($rinci !== null) {
            abort_unless(in_array($rinci, $kode, true), 404);
            $hasil['rinci'] = ['pos' => $rinci, 'item' => $this->rinci($rinci, $data)];
        }

        return $hasil;
    }

    /** SRS-37: versi sama dengan API-60 — Berlaku; bila belum ada, Draf terakhir dengan `label_versi`. */
    private function versi(Request $request, int $tahun): array
    {
        $query = fn (): Builder => DB::table('rkap_versi as v')
            ->join('tahun_anggaran as t', 't.id', '=', 'v.tahun_anggaran_id')
            ->where('t.tahun', $tahun)->select('v.*', 't.tahun');
        $berlaku = $query()->where('v.status', 'disahkan')->first();
        if ($berlaku) {
            return [$berlaku, null];
        }
        if (! in_array($request->user()->peran, ['MANAJER_KEBUN', 'STAFF_AGRONOMI', 'MANAJER_KEUANGAN', 'DIREKTUR_OPERASIONAL', 'DIREKTUR_KEUANGAN'], true)) {
            return [null, null];
        }
        $draf = $query()->where('v.status', 'draf')
            ->orderByDesc('v.created_at')->orderByDesc('v.id')->first();

        return [$draf, $draf === null ? null : 'Draf — belum disahkan'];
    }

    private function cakupan(Request $request, object $versi, string $filter): Collection
    {
        $q = DB::table('rkap_unit')->where('rkap_versi_id', $versi->id);
        if (! $request->user()->punyaAksesSemuaUnit()) {
            $q->whereIn('unit_ref', $request->user()->unit_refs ?? []);
        }
        // Kode unit dan kebun dicocokkan tanpa memandang huruf besar/kecil (mis. `KP-Ternak`).
        if (str_starts_with($filter, 'unit:')) {
            $q->whereRaw('upper(unit_kode) = ?', [strtoupper(substr($filter, 5))]);
        } elseif ($filter === 'ho') {
            $q->where('jenis', 'ho');
        } elseif ($filter === 'ternak') {
            $q->where('jenis', 'ternak');
        } elseif (str_starts_with($filter, 'kebun:')) {
            // K-17: proyek tanam ulang ikut kebun lokasinya.
            $q->where('jenis', '!=', 'ho')->whereRaw('upper(kebun_kode) = ?', [strtoupper(substr($filter, 6))]);
        }
        $rows = $q->orderByRaw("CASE jenis WHEN 'kebun' THEN 0 WHEN 'ternak' THEN 1 WHEN 'ho' THEN 2 ELSE 3 END")
            ->orderBy('unit_kode')->get();
        abort_if(str_starts_with($filter, 'unit:') && $rows->isEmpty(), 404);

        return $rows;
    }

    /** Nilai per pos, per bulan, item biaya, dan basis ukuran satu unit (CALC-10). */
    private function unit(object $u, string $tahunId): array
    {
        $pohon = $this->susun->pohon($u);
        $nilai = [];
        $bulan = [];
        $item = [];
        $pusat = [];
        foreach ($pohon['pusat_biaya'] as $p) {
            $pusat[$p['kode']] = $p['total'];
            foreach ($p['kelompok'] as $g) {
                $pos = $p['kode'] === 'INV' ? 'C3' : ($g['pos_anggaran_kode'] ?? AgregatPos::KUNCI_BELUM);
                $nilai[$pos] = (string) BigDecimal::of($nilai[$pos] ?? 0)->plus($g['total']);
                $bulan[$pos] = array_map(fn ($a, $b) => $a + $b, $bulan[$pos] ?? array_fill(0, 12, 0), $g['bulan']);
                $kunci = $pos.'|'.$p['nama'].'|'.$g['nama'];
                $item[$kunci] ??= ['pos' => $pos, 'pusat_biaya' => $p['nama'], 'kelompok' => $g['nama'], 'nilai' => '0'];
                $item[$kunci]['nilai'] = (string) BigDecimal::of($item[$kunci]['nilai'])->plus($g['total']);
            }
        }

        $kebun = $u->jenis === 'kebun';
        $kg = $kebun ? (int) DB::table('produksi_rencana')->where('rkap_unit_id', $u->id)->sum('kg') : 0;
        $areal = DB::table('areal_statemen')->where('tahun_anggaran_id', $tahunId)->where('unit_ref', $u->unit_ref);
        $luasTm = $kebun ? (string) (clone $areal)->where('fase', 'TM')->sum('luas_ha') : '0';
        $luasTbm = $kebun ? (string) (clone $areal)->whereIn('fase', ['TBM1', 'TBM2', 'TBM3'])->sum('luas_ha') : '0';
        $basisPusat = DB::table('pusat_biaya')->where('rkap_unit_id', $u->id)->pluck('nilai_basis', 'kode');
        $asumsiKebun = fn (string $kunci) => $kebun ? DB::table('asumsi_tahunan')->where('tahun_anggaran_id', $tahunId)
            ->where('kebun_kode', $u->kebun_kode)->where('kunci', $kunci)
            ->where('ref_tidak_ditemukan', false)->value('nilai') : null;
        $harga = $asumsiKebun('harga_tbs');
        // ENT-14 (K-37): target potongan sortasi per kebun.
        $targetSortasi = $asumsiKebun('target_potongan_sortasi');
        // CALC-07: P1 = Σ (kg bulan × harga TBS kebun).
        if ($kebun && $harga !== null) {
            $perBulan = DB::table('produksi_rencana')->where('rkap_unit_id', $u->id)->pluck('kg', 'bulan');
            $p1 = MesinAnggaran::pendapatan(array_map(fn (int $m) => (int) ($perBulan[$m] ?? 0), range(1, 12)), $harga) ?? [];
            $nilai['P1'] = (string) BigDecimal::sum(0, ...$p1);
            $bulan['P1'] = array_map(fn ($n) => (int) BigDecimal::of($n)->toScale(0)->toInt(), $p1);
        }

        return [
            'unit_kode' => $u->unit_kode, 'nama' => $u->unit_kode, 'jenis' => $u->jenis, 'kebun_kode' => $u->kebun_kode,
            'nilai' => $nilai, 'bulan' => $bulan, 'item' => array_values($item), 'pusat' => $pusat,
            'terisi' => $nilai !== [],
            'basis' => [
                'luas_tm' => $luasTm, 'luas_tbm' => $luasTbm, 'kg' => $kg,
                'bibit' => (string) ($basisPusat['BIB'] ?? 0), 'ekor' => (string) ($basisPusat['TRN'] ?? 0),
                'harga_tbs' => $harga, 'target_potongan_sortasi' => $targetSortasi,
            ],
        ];
    }

    /** @return list<string> */
    private function posFilter(string $filter, Collection $data): array
    {
        $kode = match (true) {
            $filter === 'ho' => self::POS_HO,
            $filter === 'ternak' => self::POS_TERNAK,
            str_starts_with($filter, 'unit:') => match ($data->first()['jenis'] ?? 'kebun') {
                'ho' => self::POS_HO, 'ternak' => self::POS_TERNAK, 'proyek' => self::POS_PROYEK,
                default => self::POS_UNIT_KEBUN,
            },
            str_starts_with($filter, 'kebun:') => [...self::POS_UNIT_KEBUN, 'C3'],
            default => PosAnggaran::kode(),
        };

        return array_values(array_filter(PosAnggaran::kode(), fn (string $p): bool => in_array($p, $kode, true)));
    }

    private function jumlahPos(Collection $data): array
    {
        $nilai = [];
        foreach ($data as $u) {
            foreach ($u['nilai'] as $pos => $n) {
                $nilai[$pos] = (string) BigDecimal::of($nilai[$pos] ?? 0)->plus($n);
            }
        }

        return $nilai;
    }

    private function jumlahBasis(Collection $data): array
    {
        $basis = ['luas_tm' => '0', 'luas_tbm' => '0', 'kg' => '0', 'bibit' => '0', 'ekor' => '0'];
        foreach ($data as $u) {
            foreach ($basis as $k => $n) {
                $basis[$k] = (string) BigDecimal::of($n)->plus($u['basis'][$k]);
            }
        }

        return $basis;
    }

    /** SRS-37 `tampilan=unit`: tiap sel memuat nilai, Rp/ha TM, dan Rp/kg TBS unit. */
    private function tampilanUnit(array $kode, Collection $data, array $nilai, array $basis): array
    {
        $total = AgregatPos::pos($nilai, $basis, $kode);

        return array_map(function (array $pos) use ($data): array {
            $pos['unit'] = $data->map(function (array $u) use ($pos): array {
                $sel = AgregatPos::pos([$pos['kode'] => $u['nilai'][$pos['kode']] ?? 0], $u['basis'], [$pos['kode']])[0];

                return ['unit' => $u['unit_kode'], 'terisi' => $u['terisi'] && array_key_exists($pos['kode'], $u['nilai']),
                    ...array_intersect_key($sel, array_flip(['nilai', 'rp_ha', 'rp_kg', 'rp_pokok', 'rp_ekor']))];
            })->all();

            return $pos;
        }, $total);
    }

    /** SRS-37 `tampilan=bulan`: 12 kolom bulan + total. */
    private function tampilanBulan(array $kode, Collection $data, array $nilai): array
    {
        $bulan = [];
        foreach ($data as $u) {
            foreach ($u['bulan'] as $pos => $seri) {
                $bulan[$pos] = array_map(fn ($a, $b) => $a + $b, $bulan[$pos] ?? array_fill(0, 12, 0), $seri);
            }
        }

        return array_map(fn (string $pos): array => [
            'kode' => $pos, ...PosAnggaran::DAFTAR[$pos],
            'nilai' => (string) BigDecimal::of($nilai[$pos] ?? 0),
            'terisi' => array_key_exists($pos, $nilai),
            'bulan' => $bulan[$pos] ?? array_fill(0, 12, 0),
        ], $kode);
    }

    /**
     * SRS-37 `rinci=<pos>`: item biaya (pusat biaya › kelompok) lintas unit dengan
     * subtotal dan rincian per unit di bawahnya.
     */
    private function rinci(string $pos, Collection $data): array
    {
        $item = [];
        foreach ($data as $u) {
            foreach ($u['item'] as $row) {
                if ($row['pos'] !== $pos) {
                    continue;
                }
                $kunci = $row['pusat_biaya'].'|'.$row['kelompok'];
                $item[$kunci] ??= ['pusat_biaya' => $row['pusat_biaya'], 'kelompok' => $row['kelompok'], 'nilai' => '0', 'unit' => []];
                $item[$kunci]['nilai'] = (string) BigDecimal::of($item[$kunci]['nilai'])->plus($row['nilai']);
                $item[$kunci]['unit'][] = ['unit' => $u['unit_kode'], 'nilai' => $row['nilai']];
            }
        }

        return array_values($item);
    }

    private function hasil(array $nilai, bool $konsolidasi, string $filter): array
    {
        $hasil = AgregatPos::hasil($nilai, $konsolidasi);
        if ($filter === 'ho') {
            // BR-HO-01: Head Office tidak punya baris laba.
            foreach (['laba_kotor_kebun', 'laba_ternak'] as $kunci) {
                $hasil[$kunci] = null;
            }
        }

        return $hasil;
    }

    /** SRS-37 blok `asumsi`. */
    private function asumsi(?object $versi, Collection $data, array $basis): array
    {
        $harga = [];
        foreach ($data as $u) {
            if ($u['basis']['harga_tbs'] !== null || $u['jenis'] === 'kebun') {
                $harga[$u['kebun_kode']] ??= $u['basis']['harga_tbs'];
            }
        }
        $lain = $versi === null ? collect() : DB::table('asumsi_tahunan')
            ->where('tahun_anggaran_id', $versi->tahun_anggaran_id)
            // S2-18 (K-43): `umk` tidak lagi menjadi asumsi RKAP.
            ->whereIn('kunci', ['upah_hk', 'harga_pupuk_utama', 'harga_bbm'])
            ->get()->groupBy('kunci');

        return [
            'harga_tbs' => $harga,
            'luas_tm' => $basis['luas_tm'],
            'luas_tbm' => $basis['luas_tbm'],
            'produksi_kg' => $basis['kg'],
            ...collect(['upah_hk', 'harga_pupuk_utama', 'harga_bbm'])
                ->mapWithKeys(fn (string $k): array => [$k => $lain->get($k)?->first()?->nilai])->all(),
        ];
    }

    /** SRS-37 blok `kpi` (BR-STR-02). KPI K-37 menyusul pada S1-14. */
    private function jumlahPusat(Collection $data): array
    {
        $pusat = [];
        foreach ($data as $u) {
            foreach ($u['pusat'] as $kode => $n) {
                $pusat[$kode] = (string) BigDecimal::of($pusat[$kode] ?? 0)->plus($n);
            }
        }

        return $pusat;
    }

    /**
     * BR-STR-02 / K-37: target potongan sortasi (ditimbang kg) dan realisasi dari SP PKS (MCP-08).
     * Realisasi `null` sampai X-02 (PNN-T-04 `kg_kirim`/`potongan_kg`) tersedia.
     */
    private function sortasi(?object $versi, Collection $units, Collection $data, array $nilai, array $basis): array
    {
        $kosong = ['target_persen' => null, 'realisasi_persen' => null, 'kg_kirim' => null, 'pendapatan_sp' => null];
        $target = BigDecimal::zero();
        $kg = BigDecimal::zero();
        foreach ($data as $u) {
            if ($u['jenis'] !== 'kebun' || $u['basis']['target_potongan_sortasi'] === null || (int) $u['basis']['kg'] <= 0) {
                continue;
            }
            $target = $target->plus(BigDecimal::of($u['basis']['target_potongan_sortasi'])->multipliedBy($u['basis']['kg']));
            $kg = $kg->plus($u['basis']['kg']);
        }
        if ($versi === null || $kg->isZero()) {
            return $kosong;
        }
        // Nilai gabungan ditimbang dengan kg (SRS-37).
        $hasil = [...$kosong, 'target_persen' => MesinAnggaran::rasio((string) $target, (string) $kg)];

        $kebun = $units->where('jenis', 'kebun')->values()->all();
        $bulan = min(12, now(config('realisasi.zona_waktu'))->month);
        $panen = $kebun === [] ? [] : $this->realisasi->ambil((int) $versi->tahun, $kebun, $bulan, ['panen'])['panen'];
        $kirim = BigDecimal::zero();
        $potongan = BigDecimal::zero();
        $sp = BigDecimal::zero();
        $ada = false;
        foreach ($panen as $r) {
            if (($r['kg_kirim'] ?? null) === null || ($r['potongan_kg'] ?? null) === null) {
                continue;
            }
            $ada = true;
            $kirim = $kirim->plus($r['kg_kirim']);
            $potongan = $potongan->plus($r['potongan_kg']);
            $sp = $sp->plus($r['pendapatan_sp'] ?? 0);
        }
        if (! $ada || $kirim->isZero()) {
            return $hasil;
        }
        unset($nilai, $basis);

        return [...$hasil, 'realisasi_persen' => MesinAnggaran::rasio((string) $potongan->multipliedBy(100), (string) $kirim),
            'kg_kirim' => (string) $kirim, 'pendapatan_sp' => (string) $sp];
    }

    private function kpi(array $nilai, array $basis, bool $konsolidasi, array $pusat, array $sortasi): array
    {
        $hasil = AgregatPos::hasil($nilai, $konsolidasi);
        $kg = $basis['kg'];
        $ha = $basis['luas_tm'];
        // BR-HIT-06: HPP lapangan = (Pemeliharaan TM + Panen + Angkutan) ÷ kg.
        $hpp = (string) BigDecimal::sum(0, ...array_map(
            fn (string $p): string => (string) BigDecimal::of($pusat[$p] ?? 0), ['TM', 'PNN', 'ANG']));

        return [
            'cop_kebun' => MesinAnggaran::rasio($hasil['biaya_produksi_kebun'], $kg),
            'hpp_lapangan' => MesinAnggaran::rasio($hpp, $kg),
            'harga_jual' => MesinAnggaran::rasio((string) BigDecimal::of($nilai['P1'] ?? 0), $kg),
            'biaya_produksi_per_ha' => MesinAnggaran::rasio($hasil['biaya_produksi_kebun'], $ha, 0),
            'ebitda_per_ha' => $konsolidasi ? MesinAnggaran::rasio($hasil['ebitda'], $ha, 0) : null,
            'laba_kotor_per_ha' => $konsolidasi ? null : MesinAnggaran::rasio($hasil['laba_kotor_kebun'], $ha, 0),
            'capex' => $hasil['capex'],
            'capex_per_ha' => MesinAnggaran::rasio($hasil['capex'], $ha, 0),
            // BR-STR-02 (K-37): potongan sortasi dan harga bersih.
            'potongan_sortasi_persen' => [
                'anggaran' => $sortasi['target_persen'],
                'realisasi' => $sortasi['realisasi_persen'],
            ],
            'harga_bersih' => [
                // Anggaran = (P1 − A2) ÷ kg × (1 − target ÷ 100).
                'anggaran' => $sortasi['target_persen'] === null ? null : MesinAnggaran::rasio(
                    (string) BigDecimal::of($nilai['P1'] ?? 0)->minus($nilai['A2'] ?? 0)
                        ->multipliedBy(BigDecimal::of(100)->minus($sortasi['target_persen'])),
                    (string) BigDecimal::of($kg === null || (string) $kg === '0' ? 0 : $kg)->multipliedBy(100)),
                // Realisasi = (Σ pendapatan SP − realisasi A2) ÷ Σ kg kirim; realisasi A2
                // belum tersedia di blok ini, jadi tetap `null` sampai X-02 (SRS-37).
                'realisasi' => null,
            ],
        ];
    }
}
