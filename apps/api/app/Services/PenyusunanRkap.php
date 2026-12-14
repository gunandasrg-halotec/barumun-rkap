<?php

namespace App\Services;

use App\Domain\Hitung\AgregatPos;
use App\Domain\Hitung\MesinAnggaran;
use App\Domain\Hitung\PosAnggaran;
use App\Domain\Hitung\RingkasanAnggaran;
use App\Domain\UnitRkap;
use App\Http\ApiResponse;
use App\Integrasi\McpClient;
use App\Otorisasi\AksesRkap;
use Brick\Math\BigDecimal;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

use function array_column;

// API-20..22; ENT-01/03..06; SRS-09; CALC-03/04/07.
final class PenyusunanRkap
{
    public const PUSAT = [
        'TM' => 'Pemeliharaan TM', 'TBM1' => 'Pemeliharaan TBM I', 'TBM2' => 'Pemeliharaan TBM II',
        'TBM3' => 'Pemeliharaan TBM III', 'BIB' => 'Bibitan', 'PNN' => 'Panen', 'ANG' => 'Angkutan TBS',
        'TRK' => 'Traksi & kendaraan', 'TRN' => 'Ternak', 'PTR' => 'Pendapatan ternak',
        'GSK' => 'Gaji staf & karyawan kebun', 'BUM' => 'Biaya umum', 'PDL' => 'Pendapatan lain-lain',
        'INV' => 'Investasi & tanam ulang', 'INN' => 'Investasi non-tanaman',
        'HGS' => 'Head Office - gaji staf', 'HBU' => 'Head Office - biaya umum',
        'HBB' => 'Head Office - beban bunga & bank',
    ];

    // SRS-09: pusat biaya yang diizinkan per jenis unit (ERR-RKP-02).
    public const PUSAT_JENIS = [
        'kebun' => ['TM', 'TBM1', 'TBM2', 'TBM3', 'BIB', 'PNN', 'ANG', 'TRK', 'GSK', 'BUM', 'INN', 'PDL'],
        'ho' => ['HGS', 'HBU', 'HBB', 'INN'],
        'proyek' => ['INV'],
        // S2-24, K-41: unit ternak punya gaji dan biaya umumnya sendiri (pos `T`, SRS-09a).
        'ternak' => ['TRN', 'PTR', 'GSK', 'BUM', 'INN'],
    ];

    public function buka(Request $request, McpClient $mcp): array
    {
        abort_unless(AksesRkap::boleh($request->user(), 'ajukan'), 403);
        $input = $request->validate(['tahun' => 'required|integer|between:1900,9999', 'salin_dari' => 'nullable|integer|between:1900,9999']);
        if (isset($input['salin_dari']) && $input['salin_dari'] !== $input['tahun'] - 1) {
            throw ValidationException::withMessages(['salin_dari' => 'Sumber harus tahun sebelumnya.']);
        }
        $ref = $mcp->panggil('list_estates');
        if ($ref['sumber_basi']) {
            throw new HttpResponseException(ApiResponse::error('ERR-MCP-01', 'Referensi kebun belum segar.', 503));
        }

        return DB::transaction(function () use ($request, $input, $ref): array {
            $oleh = $request->user()->pdo_user_id;
            DB::table('tahun_anggaran')->insertOrIgnore([
                ...KonteksRkap::kolom($oleh), 'tahun' => $input['tahun'], 'status' => 'dibuka', 'dibuka_pada' => now(),
            ]);
            $tahun = DB::table('tahun_anggaran')->where('tahun', $input['tahun'])->lockForUpdate()->first();
            abort_unless($tahun->status === 'dibuka', 409);
            abort_if(DB::table('rkap_versi')->where('tahun_anggaran_id', $tahun->id)->where('kode', 'v0')->exists(), 409);

            $asal = isset($input['salin_dari']) ? DB::table('rkap_versi as v')
                ->join('tahun_anggaran as t', 't.id', '=', 'v.tahun_anggaran_id')
                ->where('t.tahun', $input['salin_dari'])
                ->orderByRaw("CASE WHEN v.status = 'disahkan' THEN 0 ELSE 1 END")
                ->orderByDesc('v.created_at')->value('v.id') : null;
            abort_if(isset($input['salin_dari']) && ! $asal, 404);
            $versi = [...KonteksRkap::kolom($oleh), 'tahun_anggaran_id' => $tahun->id, 'kode' => 'v0', 'status' => 'draf'];
            DB::table('rkap_versi')->insert($versi);
            $asalUnit = $asal ? DB::table('rkap_unit')->where('rkap_versi_id', $asal)->get()->keyBy('unit_ref') : collect();

            foreach ($ref['data'] as $kebun) {
                foreach ($kebun['units'] as $unit) {
                    // Kode unit PDO dicocokkan tanpa memandang huruf besar/kecil: PDO menulis
                    // `KP-TERNAK` dan `SS-RPL`, sedangkan dokumen menulis `KP-Ternak`.
                    $kode = strtoupper($unit['code']);
                    // K-44: SS-RPL bukan unit RKAP; proyek tanam ulang dibuat di RKAP sendiri.
                    if (! $unit['is_active'] || str_ends_with($kode, '-RPL') || ! UnitRkap::dipakaiRkap($kode)) {
                        continue;
                    }
                    // BR-TRK-01, K-36: unit PDO `KP-Ternak` adalah unit usaha ternak tersendiri.
                    // S2-15: aturan jenis unit hanya ada di satu tempat.
                    $jenis = UnitRkap::jenis($kode);
                    $id = self::buatUnit($versi['id'], $unit['id'], $unit['code'], $kebun['code'], $jenis, $oleh, ! isset($asalUnit[$unit['id']]));
                    if (isset($asalUnit[$unit['id']])) {
                        $this->salinPohon($asalUnit[$unit['id']]->id, $id, $oleh);
                    }
                }
            }
            AuditLog::append('rkap_versi', $versi['id'], 'buat', null, ['tahun' => $input['tahun'], 'kode' => 'v0'], $oleh, $request->ip());

            return $this->daftar($request, $versi['id']);
        });
    }

    public static function buatUnit(string $versi, ?string $ref, string $kode, string $kebun, string $jenis, string $oleh, bool $pusat = true): string
    {
        $row = [...KonteksRkap::kolom($oleh), 'rkap_versi_id' => $versi, 'unit_ref' => $ref, 'unit_kode' => $kode, 'kebun_kode' => $kebun, 'jenis' => $jenis];
        DB::table('rkap_unit')->insert($row);
        if ($pusat) {
            foreach (self::PUSAT_JENIS[$jenis] as $kode) {
                $p = [...KonteksRkap::kolom($oleh), 'rkap_unit_id' => $row['id'], 'kode' => $kode, 'nama' => self::PUSAT[$kode],
                    'fase' => in_array($kode, ['TM', 'TBM1', 'TBM2', 'TBM3'], true) ? $kode : null,
                    'basis' => match ($kode) {
                        'TM', 'TBM1', 'TBM2', 'TBM3' => 'ha',
                        'BIB' => 'pokok', 'TRN' => 'ekor', 'PNN', 'ANG' => 'kg',
                        default => null,
                    },
                ];
                DB::table('pusat_biaya')->insert($p);
                if (! in_array($kode, ['GSK', 'BUM', 'INV'], true)) {
                    // SRS-09a: kelompok baru langsung mendapat pos anggaran default.
                    DB::table('kelompok_kegiatan')->insert([...KonteksRkap::kolom($oleh), 'pusat_biaya_id' => $p['id'],
                        'nama' => self::PUSAT[$kode], 'pos_anggaran_kode' => PosAnggaran::bawaan($kode)]);
                }
            }
        }

        return $row['id'];
    }

    private function salinPohon(string $asal, string $tujuan, string $oleh): void
    {
        $petaInduk = [];
        $induk = [];
        foreach (DB::table('pusat_biaya')->where('rkap_unit_id', $asal)->get() as $p) {
            $baru = [...(array) $p, ...KonteksRkap::kolom($oleh), 'rkap_unit_id' => $tujuan];
            DB::table('pusat_biaya')->insert($baru);
            foreach (DB::table('kelompok_kegiatan')->where('pusat_biaya_id', $p->id)->get() as $g) {
                $grup = [...(array) $g, ...KonteksRkap::kolom($oleh), 'pusat_biaya_id' => $baru['id']];
                DB::table('kelompok_kegiatan')->insert($grup);
                foreach (DB::table('baris_rincian')->where('kelompok_id', $g->id)->get() as $b) {
                    $row = [...(array) $b, ...KonteksRkap::kolom($oleh), 'kelompok_id' => $grup['id'], 'induk_upah_id' => null, 'impor_baris_id' => null, 'sumber' => 'layar'];
                    DB::table('baris_rincian')->insert($row);
                    $petaInduk[$b->id] = $row['id'];
                    $induk[$row['id']] = $b->induk_upah_id;
                    foreach (DB::table('baris_bulan')->where('baris_id', $b->id)->get() as $bulan) {
                        DB::table('baris_bulan')->insert([...KonteksRkap::kolom($oleh), 'baris_id' => $row['id'], 'bulan' => $bulan->bulan, 'nilai' => $bulan->nilai]);
                    }
                }
            }
        }
        foreach ($induk as $baru => $lama) {
            if (isset($petaInduk[$lama])) {
                DB::table('baris_rincian')->where('id', $baru)->update(['induk_upah_id' => $petaInduk[$lama]]);
            }
        }
    }

    public function daftar(Request $request, string $versi): array
    {
        $v = KonteksRkap::versi($request, $versi);
        $units = DB::table('rkap_unit')->where('rkap_versi_id', $v->id);
        if (! $request->user()->punyaAksesSemuaUnit()) {
            $units->whereIn('unit_ref', $request->user()->unit_refs);
        }
        $biaya = $hpp = $pendapatan = $opexKebun = BigDecimal::zero();
        $kg = 0;
        $hasil = [];
        $pos = [];
        // S2-02, BR-PND-01: kebun yang belum punya harga TBS. Selama daftarnya tidak kosong,
        // pendapatan dan laba gabungan **belum dihitung** — bukan Rp 0.
        $tanpaHarga = [];
        foreach ($units->orderBy('unit_kode')->get() as $u) {
            $baris = $this->ringkasan($u, $v->tahun_anggaran_id);
            $biaya = $biaya->plus($baris['biaya']);
            $pendapatan = $pendapatan->plus($baris['pendapatan'] ?? 0);
            foreach ($baris['pos_unit'] as $kode => $nilai) {
                $pos[$kode] = (string) BigDecimal::of($pos[$kode] ?? 0)->plus($nilai);
            }
            // BR-HIT-06: angka gabungan = Σ biaya unit berproduksi ÷ Σ kg, bukan rata-rata angka unit.
            $hpp = $hpp->plus($baris['kg'] > 0 ? $baris['biaya_hpp'] : 0);
            $opexKebun = $opexKebun->plus($baris['kg'] > 0 ? $baris['biaya_opex_kebun'] : 0);
            $kg += $baris['kg'] ?? 0;
            if ($u->jenis === 'kebun' && ($baris['rp_kg'] ?? null) === null) {
                $tanpaHarga[$u->kebun_kode] = true;
            }
            unset($baris['biaya_hpp'], $baris['biaya_opex_kebun'], $baris['pos_unit']);
            $hasil[] = $baris;
        }
        // CALC-04/CALC-10: EBITDA dan laba sebelum penyusutan & pajak hanya pada konsolidasi.
        $konsolidasi = AgregatPos::hasil($pos);
        $kebunTanpaHarga = array_keys($tanpaHarga);
        sort($kebunTanpaHarga);
        // Tanpa harga TBS, angka yang memuat pendapatan tidak dapat dihitung; nol di sini akan
        // terbaca sebagai hasil hitung (FR-RKP-01, BR-HIT-07).
        $belum = static fn (mixed $nilai): mixed => $kebunTanpaHarga === [] ? $nilai : null;

        return ['versi' => array_intersect_key((array) $v, array_flip(['id', 'kode', 'status', 'tahun'])), 'unit' => $hasil,
            'kebun_tanpa_harga' => $kebunTanpaHarga,
            'total' => ['kg' => $kg, 'pendapatan' => $belum((string) $pendapatan), 'biaya' => (string) $biaya,
                'opex' => $konsolidasi['opex'], 'capex' => $konsolidasi['capex'],
                'cop_kebun' => BigDecimal::of($opexKebun)->isZero() ? null : MesinAnggaran::rasio((string) $opexKebun, $kg),
                'hpp_lapangan' => MesinAnggaran::rasio((string) $hpp, $kg),
                'hpp' => MesinAnggaran::rasio((string) $hpp, $kg),
                'ebitda' => $belum($konsolidasi['ebitda']),
                'laba_sebelum_penyusutan_pajak' => $belum($konsolidasi['laba_sebelum_penyusutan_pajak']),
                'belum_terpetakan' => $konsolidasi[AgregatPos::KUNCI_BELUM],
                'laba' => $belum($konsolidasi['ebitda']),
                'profit_loss' => $belum($konsolidasi['ebitda'])]];
    }

    private function ringkasan(object $u, string $tahun): array
    {
        $pohon = $this->pohon($u);
        $pusat = $pohon['pusat_biaya'];
        $totalPusat = array_column($pusat, 'total', 'kode');
        $tanaman = $u->jenis === 'kebun';
        $kg = $tanaman ? DB::table('produksi_rencana')->where('rkap_unit_id', $u->id)->pluck('kg')->all() : [];
        $luas = $tanaman ? DB::table('areal_statemen')->where('tahun_anggaran_id', $tahun)
            ->where('unit_ref', $u->unit_ref)->where('fase', 'TM')->sum('luas_ha') : null;
        $harga = $tanaman ? DB::table('asumsi_tahunan')->where('tahun_anggaran_id', $tahun)->where('kebun_kode', $u->kebun_kode)
            ->where('kunci', 'harga_tbs')->where('ref_tidak_ditemukan', false)->value('nilai') : null;

        return [
            ...(array) $u,
            'proyek_id' => $u->jenis === 'proyek' ? DB::table('proyek_tanam_ulang')->where('rkap_unit_id', $u->id)->value('id') : null,
            // S2-01, FR-RKP-01, API-60: kemajuan pengisian unit, bukan hasil validasi (SRS-33).
            'kelengkapan' => KelengkapanUnit::persen($u, $pohon, $tahun),
            ...RingkasanAnggaran::unit($totalPusat, $pohon['pos_anggaran'], $kg, $luas, $harga, $u->jenis),
        ];
    }

    public function pohon(object $u): array
    {
        $pusatData = DB::table('pusat_biaya')->where('rkap_unit_id', $u->id)->get()->keyBy('kode');
        $grupData = DB::table('kelompok_kegiatan')->whereIn('pusat_biaya_id', $pusatData->pluck('id'))
            ->orderBy('urutan')->orderBy('id')->get()->groupBy('pusat_biaya_id');
        $barisData = DB::table('baris_rincian')->whereIn('kelompok_id', $grupData->flatten(1)->pluck('id'))
            ->orderBy('id')->get();
        $bulanData = DB::table('baris_bulan')->whereIn('baris_id', $barisData->pluck('id'))
            ->get()->groupBy('baris_id');
        $barisData = $barisData->groupBy('kelompok_id');
        $pusat = [];
        foreach (array_keys(self::PUSAT) as $kode) {
            $p = $pusatData[$kode] ?? null;
            if (! $p) {
                continue;
            }
            $grup = [];
            foreach ($grupData[$p->id] ?? [] as $g) {
                $baris = ($barisData[$g->id] ?? collect())->map(function ($b) use ($bulanData): array {
                    $nilai = ($bulanData[$b->id] ?? collect())->pluck('nilai', 'bulan');

                    return [...(array) $b, 'bulan' => array_map(fn ($i) => (int) ($nilai[$i] ?? 0), range(1, 12))];
                })->all();
                $grup[] = [...(array) $g, ...RingkasanAnggaran::agregat($baris), 'baris' => $baris];
            }
            if ($p->kode === 'INV') {
                $grup = $this->agregatWbd($u->id);
            }
            $pusat[] = [...(array) $p, ...RingkasanAnggaran::agregat($grup), 'kelompok' => $grup];
        }

        return ['unit' => (array) $u, 'pusat_biaya' => $pusat, 'pos_anggaran' => self::posDariPohon($pusat),
            // S2-21, FR-IMP-02: berkas impor yang berhenti di pratinjau/konfirmasi ditandai di
            // pohon anggaran, karena angkanya belum masuk dan unit tidak akan pernah lengkap.
            'batch_tertunda' => DB::table('impor_batch')->where('rkap_unit_id', $u->id)
                ->whereIn('status', ['diunggah', 'divalidasi'])->count(),
            ...RingkasanAnggaran::agregat($pusat)];
    }

    /** CALC-10: total per pos anggaran dari pohon; kelompok tanpa pos → `belum_terpetakan`. */
    public static function posDariPohon(array $pusat): array
    {
        $pos = [];
        foreach ($pusat as $p) {
            foreach ($p['kelompok'] as $g) {
                // Item WBD (ENT-22) tidak punya kelompok_kegiatan; seluruhnya pos C3 (BR-STR-01).
                $kode = $p['kode'] === 'INV' ? 'C3' : ($g['pos_anggaran_kode'] ?? null);
                $kode ??= AgregatPos::KUNCI_BELUM;
                $pos[$kode] = (string) BigDecimal::of($pos[$kode] ?? 0)->plus($g['total']);
            }
        }

        return $pos;
    }

    private function agregatWbd(string $unit): array
    {
        $rows = self::itemWbd()->where('p.rkap_unit_id', $unit)->get()->groupBy('kelompok');
        $grup = [];
        foreach ($rows as $id => $items) {
            $baris = $items->map(function ($i): array {
                return ['id' => $i->id, 'uraian' => $i->uraian, 'total' => $i->biaya,
                    'bulan' => MesinAnggaran::fasingWbd($i->biaya, $i->rencana_mulai, $i->rencana_selesai, $i->tahun, $i->awal_proyek)];
            })->all();
            $grup[] = ['id' => $id, 'nama' => $items[0]->nama, ...RingkasanAnggaran::agregat($baris), 'baris' => $baris];
        }

        return $grup;
    }

    public static function itemWbd(): Builder
    {
        return DB::table('wbd_item as i')->join('wbd_kelompok as g', 'g.id', '=', 'i.wbd_kelompok_id')
            ->join('proyek_tanam_ulang as p', 'p.id', '=', 'g.proyek_id')
            ->join('rkap_versi as v', 'v.id', '=', 'p.rkap_versi_id')
            ->join('tahun_anggaran as t', 't.id', '=', 'v.tahun_anggaran_id')
            ->where('g.dihapus', false)->where('i.dihapus', false)
            ->select('g.id as kelompok', 'g.nama', 'i.id', 'i.uraian', 'i.biaya', 'i.rencana_mulai', 'i.rencana_selesai',
                'p.unit_pdo_pengendali_ref', 'i.subkategori_ref', 't.tahun')
            ->selectRaw('MIN(COALESCE(i.rencana_mulai, i.rencana_selesai)) OVER (PARTITION BY p.id) AS awal_proyek');
    }

    public static function bulan(string $id): array
    {
        $peta = DB::table('baris_bulan')->where('baris_id', $id)->pluck('nilai', 'bulan');

        return array_map(fn ($b) => (int) ($peta[$b] ?? 0), range(1, 12));
    }
}
