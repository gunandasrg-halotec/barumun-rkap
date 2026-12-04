<?php

namespace App\Services;

use App\Domain\Hitung\MesinAnggaran;
use App\Domain\Hitung\PosAnggaran;
use App\Integrasi\McpClient;
use App\Otorisasi\AksesRkap;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

// API-30, FR-VAL-01/02, SRS-33/34.
final class ValidasiRkap
{
    public function __construct(private McpClient $mcp) {}

    public function periksa(Request $request, string $versi, string $unit): array
    {
        return DB::transaction(function () use ($request, $versi, $unit): array {
            $u = KonteksRkap::unit($request, $versi, $unit);
            DB::table('rkap_versi')->where('id', $u->rkap_versi_id)->lockForUpdate()->first();
            $u = KonteksRkap::unit($request, $versi, $unit);
            $temuan = [];
            $tambah = function (string $pesan, string $tingkat = 'galat') use (&$temuan): void {
                $temuan[] = ['kode' => $tingkat === 'galat' ? 'FR-VAL-01' : 'FR-VAL-02', 'pesan' => $pesan, 'tingkat' => $tingkat];
            };
            $baris = DB::table('baris_rincian as b')->join('kelompok_kegiatan as g', 'g.id', '=', 'b.kelompok_id')
                ->join('pusat_biaya as p', 'p.id', '=', 'g.pusat_biaya_id')->where('p.rkap_unit_id', $u->id)
                ->select('b.*', 'g.pos_anggaran_kode')->get();
            // SRS-33: batch yang dibatalkan/disimpan bukan lagi pekerjaan impor terbuka.
            $impor = DB::table('impor_batch')->where('rkap_unit_id', $u->id);
            if ((clone $impor)->where('status', 'diunggah')->exists()
                || (clone $impor)->where('status', 'divalidasi')->whereExists(fn ($q) => $q->selectRaw('1')
                    ->from('impor_temuan')->whereColumn('batch_id', 'impor_batch.id')
                    ->where(fn ($q) => $q->where('tingkat', 'galat')->orWhere('kode', 'ERR-IMP-10')))->exists()) {
                $tambah('Masih ada impor diproses atau galat impor terbuka.');
            }
            $subkategori = $this->mcp->panggil('list_subcategories', ['include_inactive' => false]);
            $aktif = array_column($subkategori['data'], 'is_active', 'id');
            if ($subkategori['sumber_basi']) {
                $tambah('Status sub-kategori PDO belum segar.');
            }
            if ($u->jenis === 'kebun') {
                $areal = DB::table('areal_statemen')->where('tahun_anggaran_id', $u->tahun_anggaran_id)->where('unit_ref', $u->unit_ref)->get();
                if ($areal->isEmpty()) {
                    $tambah('Areal statemen belum terisi.');
                } else {
                    $blok = $this->mcp->panggilPanen('list_blok', ['unit' => $u->unit_kode]);
                    $terdaftar = array_column($blok['data'], 'aktif', 'id');
                    if ($blok['sumber_basi'] || $areal->contains(fn ($a) => empty($terdaftar[$a->blok_ref]))) {
                        $tambah('Referensi blok hilang, tidak aktif, atau belum segar.');
                    }
                }
                if ($areal->where('fase', 'TM')->sum('luas_ha') > 0) {
                    $produksi = DB::table('produksi_rencana')->where('rkap_unit_id', $u->id);
                    if ($produksi->count() !== 12 || BigDecimal::of($produksi->sum('sebaran_persen'))->compareTo(100) !== 0) {
                        $tambah('Produksi belum lengkap atau sebaran tidak 100%.');
                    }
                }
            }
            if ($u->jenis === 'proyek') {
                $proyek = DB::table('proyek_tanam_ulang')->where('rkap_unit_id', $u->id)->first();
                if (! $proyek?->unit_pdo_pengendali_ref) {
                    $tambah('Unit PDO pengendali proyek belum terisi.');
                }
                if ($proyek) {
                    $items = DB::table('wbd_item as i')->join('wbd_kelompok as g', 'g.id', '=', 'i.wbd_kelompok_id')
                        ->where('g.proyek_id', $proyek->id)->where('i.dihapus', false)->select('i.*')->get();
                    foreach ($items as $item) {
                        if (! $item->subkategori_ref || empty($aktif[$item->subkategori_ref])) {
                            $tambah($item->uraian.': sub-kategori PDO belum aktif.');
                        }
                        if (! $item->rencana_mulai) {
                            $tambah($item->uraian.': jadwal fasing proyek belum terisi.');
                        }
                    }
                }
            }
            // SRS-33 syarat (7), K-35: setiap kelompok kegiatan harus punya pos anggaran.
            foreach (DB::table('kelompok_kegiatan as g')->join('pusat_biaya as p', 'p.id', '=', 'g.pusat_biaya_id')
                ->where('p.rkap_unit_id', $u->id)->whereNull('g.pos_anggaran_kode')
                ->select('g.nama', 'p.kode as pusat')->get() as $g) {
                $tambah($g->pusat.' › '.$g->nama.': pos anggaran belum ditetapkan.');
            }
            foreach ($baris as $b) {
                // SRS-33 (3): baris pos golongan pendapatan tidak memakai sub-kategori PDO (CALC-02, K-35).
                if (! PosAnggaran::pendapatan($b->pos_anggaran_kode) && (! $b->subkategori_ref || empty($aktif[$b->subkategori_ref]))) {
                    $tambah($b->uraian.': sub-kategori PDO belum aktif.');
                }
                $bulan = DB::table('baris_bulan')->where('baris_id', $b->id);
                if ($bulan->count() !== 12 || BigDecimal::of($b->total)->toScale(0, RoundingMode::HalfUp)->compareTo($bulan->sum('nilai')) !== 0) {
                    $tambah($b->uraian.': total fasing tidak sama dengan jumlah setahun.');
                }
                if ($b->tarif_ditimpa) {
                    $tambah($b->uraian.': tarif ditimpa manual.', 'peringatan');
                }
                if ($b->dosis && ($b->bahan_id || $b->kegiatan_id)) {
                    $norma = DB::table('norma_dosis')->where('tahun_anggaran_id', $u->tahun_anggaran_id)->where('unit_ref', $u->unit_ref)
                        ->where($b->bahan_id ? 'bahan_id' : 'kegiatan_id', $b->bahan_id ?? $b->kegiatan_id)->where('ref_tidak_ditemukan', false);
                    if ((clone $norma)->exists() && ! $norma->where('dosis', $b->dosis)->exists()) {
                        $tambah($b->uraian.': dosis berbeda dari norma.', 'peringatan');
                    }
                }
            }
            if ($u->jenis === 'kebun') {
                $this->kewajaran($u, $tambah);
            }
            $status = collect($temuan)->contains('tingkat', 'galat') ? 'draf' : 'siap';
            if (in_array($u->status_versi, ['draf', 'dikembalikan'], true) && AksesRkap::boleh($request->user(), 'susun', $u->unit_ref)) {
                DB::table('rkap_unit')->where('id', $u->id)->update([
                    'status_siap' => $status, 'hasil_validasi' => json_encode($temuan, JSON_THROW_ON_ERROR),
                ]);
            }

            return ['status_siap' => $status, 'temuan' => $temuan];
        });
    }

    private function kewajaran(object $u, callable $tambah): void
    {
        $ambang = Pengaturan::nilai('kewajaran_ambang_persen');
        $lama = DB::table('rkap_unit as u')->join('rkap_versi as v', 'v.id', '=', 'u.rkap_versi_id')
            ->join('tahun_anggaran as t', 't.id', '=', 'v.tahun_anggaran_id')
            ->where('u.unit_ref', $u->unit_ref)->where('t.tahun', $u->tahun - 1)
            ->orderByRaw("CASE WHEN v.status = 'disahkan' THEN 0 ELSE 1 END")->orderByDesc('v.created_at')
            ->first(['u.*', 'v.tahun_anggaran_id']);
        $sejenis = DB::table('rkap_unit')->where('rkap_versi_id', $u->rkap_versi_id)->where('jenis', 'kebun')
            ->where('id', '!=', $u->id)->get();
        foreach (['TM', 'TBM1', 'TBM2', 'TBM3', 'PNN', 'ANG'] as $kode) {
            $rasio = $this->rasio($u, $u->tahun_anggaran_id, $kode);
            $acuan = $lama ? $this->rasio($lama, $lama->tahun_anggaran_id, $kode) : null;
            if ($acuan === null || BigDecimal::of($acuan)->isZero()) {
                $rasioSejenis = $sejenis->map(fn ($peer) => $this->rasio($peer, $u->tahun_anggaran_id, $kode))
                    ->filter(fn ($nilai) => $nilai !== null && ! BigDecimal::of($nilai)->isZero())->values()->all();
                $acuan = $rasioSejenis ? MesinAnggaran::rasio((string) BigDecimal::sum(...$rasioSejenis), count($rasioSejenis), 6) : null;
            }
            if ($rasio !== null && $acuan !== null && ! BigDecimal::of($acuan)->isZero()
                && BigDecimal::of($rasio)->minus($acuan)->abs()->multipliedBy(100)->isGreaterThan(BigDecimal::of($acuan)->multipliedBy($ambang))) {
                $tambah($kode.': biaya satuan menyimpang lebih dari '.$ambang.'% dari acuan.', 'peringatan');
            }
        }
    }

    private function rasio(object $unit, string $tahun, string $kode): ?string
    {
        $biaya = DB::table('baris_rincian as b')->join('kelompok_kegiatan as g', 'g.id', '=', 'b.kelompok_id')
            ->join('pusat_biaya as p', 'p.id', '=', 'g.pusat_biaya_id')->where('p.rkap_unit_id', $unit->id)
            ->where('p.kode', $kode)->sum('b.total');
        $basis = in_array($kode, ['PNN', 'ANG'], true)
            ? DB::table('produksi_rencana')->where('rkap_unit_id', $unit->id)->sum('kg')
            : DB::table('areal_statemen')->where('tahun_anggaran_id', $tahun)->where('unit_ref', $unit->unit_ref)->where('fase', $kode)->sum('luas_ha');

        return MesinAnggaran::rasio($biaya, $basis, 6);
    }
}
