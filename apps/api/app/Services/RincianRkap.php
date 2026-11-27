<?php

namespace App\Services;

use App\Domain\Hitung\MesinAnggaran;
use App\Integrasi\McpClient;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

// API-23/24, ENT-07/08, CALC-01/05, BR-HIT-02, SRS-11.
final class RincianRkap
{
    public static function konteks(Request $request, string $id, string $jenis, bool $ubah = false): object
    {
        abort_unless(Str::isUuid($id), 404);
        $q = DB::table('rkap_unit as u')->join('pusat_biaya as p', 'p.rkap_unit_id', '=', 'u.id')
            ->join('kelompok_kegiatan as g', 'g.pusat_biaya_id', '=', 'p.id')
            ->select('g.id as kelompok_id', 'u.rkap_versi_id', 'u.id as unit_id', 'p.kode as pusat');
        if ($jenis === 'baris') {
            $q->join('baris_rincian as b', 'b.kelompok_id', '=', 'g.id')->where('b.id', $id);
        } else {
            $q->where('g.id', $id);
        }
        $g = $q->first();
        abort_unless($g, 404);
        $u = KonteksRkap::unit($request, $g->rkap_versi_id, $g->unit_id, $ubah);

        return (object) [...(array) $u, 'kelompok_id' => $g->kelompok_id, 'pusat' => $g->pusat];
    }

    public function detail(string $id): array
    {
        $row = (array) DB::table('baris_rincian')->where('id', $id)->first();
        $row['bulan_tertentu'] = json_decode($row['bulan_tertentu'] ?? '[]', true);
        $row['bulan'] = PenyusunanRkap::bulan($id);
        $row['rumus'] = $row['jenis'] === 'hitung' ? MesinAnggaran::hitung($row) : null;
        $row['sumber_angka'] = ['volume' => $row['sumber_volume'], 'dosis' => 'input per baris',
            'tarif' => $row['tarif_ditimpa'] ? 'manual' : ($row['bahan_id'] ? 'harga satuan' : 'Aplikasi Panen')];

        return $row;
    }

    public function simpan(Request $request, McpClient $mcp, string $id, bool $baru): array
    {
        $angka = 'nullable|numeric|decimal:0,6|min:0|max:99999999999999';
        $data = $request->validate([
            'uraian' => 'required|string|max:255', 'satuan_kode' => 'required|string|exists:satuan,kode',
            'kegiatan_id' => 'nullable|uuid|exists:kegiatan,id', 'bahan_id' => 'nullable|uuid|exists:bahan,id',
            'subkategori_ref' => 'nullable|uuid', 'induk_upah_id' => 'nullable|uuid',
            'sumber_volume' => 'required|in:manual,areal,produksi', 'volume' => $angka,
            'dosis' => $angka, 'rotasi' => $angka, 'konversi' => $angka, 'faktor_alokasi' => $angka,
            'tarif' => $angka, 'tarif_ditimpa' => 'sometimes|boolean', 'alasan_tarif' => 'nullable|string|max:1000',
            'metode_fasing' => 'required|in:rkb,rata,bulan_tertentu,produksi',
            'bulan_tertentu' => 'nullable|array|list|max:12', 'bulan_tertentu.*' => 'integer|min:1|max:12|distinct',
        ]);

        return DB::transaction(function () use ($request, $mcp, $id, $baru, $data): array {
            $u = self::konteks($request, $id, $baru ? 'kelompok' : 'baris', true);
            $sebelum = $baru ? null : $this->detail($id);
            abort_if($sebelum && $sebelum['jenis'] !== 'hitung', 409);
            $data = $this->angka($data, $u, $id, $mcp);
            $rumus = MesinAnggaran::hitung($data);
            $bulan = MesinAnggaran::fasing($rumus['total'], $data['metode_fasing'], $this->bobot($u, $data));
            $oleh = $request->user()->pdo_user_id;
            $row = [...$data, 'total' => $rumus['total'], 'kelompok_id' => $u->kelompok_id,
                'bulan_tertentu' => json_encode($data['bulan_tertentu'] ?? [], JSON_THROW_ON_ERROR)];
            if ($baru) {
                $identitas = KonteksRkap::kolom($oleh);
                $id = $identitas['id'];
                DB::table('baris_rincian')->insert([...$row, ...$identitas]);
            } else {
                DB::table('baris_rincian')->where('id', $id)->update([...$row, 'updated_at' => now(), 'updated_by' => $oleh]);
                DB::table('baris_bulan')->where('baris_id', $id)->delete();
            }
            foreach (array_values($bulan) as $indeks => $nilai) {
                DB::table('baris_bulan')->insert([...KonteksRkap::kolom($oleh), 'baris_id' => $id, 'bulan' => $indeks + 1, 'nilai' => $nilai]);
            }
            DB::table('rkap_unit')->where('id', $u->id)->update(['status_siap' => 'draf', 'hasil_validasi' => null]);
            $sesudah = $this->detail($id);
            AuditLog::append('baris_rincian', $id, $baru ? 'buat' : 'ubah', $sebelum, $sesudah, $oleh, $request->ip());

            return $sesudah;
        });
    }

    private function angka(array $data, object $u, string $id, McpClient $mcp): array
    {
        $kegiatan = isset($data['kegiatan_id']) ? DB::table('kegiatan')->find($data['kegiatan_id']) : null;
        $bahan = isset($data['bahan_id']) ? DB::table('bahan')->find($data['bahan_id']) : null;
        if ($kegiatan && (! $kegiatan->aktif || $kegiatan->pusat_biaya_kode !== $u->pusat)) {
            throw ValidationException::withMessages(['kegiatan_id' => 'Kegiatan harus aktif dan sesuai pusat biaya.']);
        }
        $data['induk_upah_id'] ??= null;
        $data['kegiatan_id'] ??= null;
        $data['bahan_id'] ??= null;
        $data['tarif_ditimpa'] ??= false;
        $data['alasan_tarif'] ??= null;
        $basis = strtolower($kegiatan->satuan_basis ?? $data['satuan_kode']);
        if ($data['induk_upah_id']) {
            $induk = DB::table('baris_rincian as b')->join('kelompok_kegiatan as g', 'g.id', '=', 'b.kelompok_id')
                ->join('pusat_biaya as p', 'p.id', '=', 'g.pusat_biaya_id')->where('p.rkap_unit_id', $u->id)
                ->where('b.id', $data['induk_upah_id'])->where('b.id', '!=', $id)->whereNull('b.bahan_id')
                ->where('b.jenis', 'hitung')->select('b.volume')->first();
            if (! $bahan || ! $induk) {
                throw ValidationException::withMessages(['induk_upah_id' => 'Induk upah harus berasal dari unit yang sama.']);
            }
            if ($data['sumber_volume'] === 'manual') {
                $data['volume'] ??= $induk->volume;
            }
        }
        if ($data['sumber_volume'] === 'areal') {
            if (! in_array($basis, ['ha', 'pokok'], true)) {
                throw ValidationException::withMessages(['satuan_kode' => 'Basis areal harus ha atau pokok.']);
            }
            $data['volume'] = DB::table('areal_statemen')->where('tahun_anggaran_id', $u->tahun_anggaran_id)
                ->where('unit_ref', $u->unit_ref)->where('fase', $u->pusat === 'BIB' ? 'BIBITAN' : $u->pusat)
                ->sum($basis === 'ha' ? 'luas_ha' : 'pokok');
        }
        if ($data['sumber_volume'] === 'produksi') {
            if (! in_array($basis, ['kg', 'tandan'], true)) {
                throw ValidationException::withMessages(['satuan_kode' => 'Basis produksi harus kg atau tandan.']);
            }
            $data['volume'] = DB::table('produksi_rencana')->where('rkap_unit_id', $u->id)->sum($basis);
        }
        if (! isset($data['volume'])) {
            throw ValidationException::withMessages(['volume' => 'Volume wajib diisi.']);
        }
        if (! $data['tarif_ditimpa']) {
            if ($bahan) {
                $data['tarif'] = DB::table('harga_satuan')->where('tahun_anggaran_id', $u->tahun_anggaran_id)
                    ->where('kebun_kode', $u->kebun_kode)->where('bahan_id', $bahan->id)->where('ref_tidak_ditemukan', false)->value('harga');
            } elseif ($kegiatan && $u->jenis === 'kebun') {
                $ref = $mcp->panggilPanen('list_tarif_pekerjaan', ['unit' => $u->unit_kode, 'tahun' => $u->tahun]);
                $data['tarif'] = collect($ref['data'])->where('kode_pekerjaan', $kegiatan->kode)
                    ->where('berlaku_mulai', '<=', $u->tahun.'-12-31')->sortByDesc('berlaku_mulai')->first()['tarif'] ?? null;
            } else {
                $data['tarif'] = null;
            }
        }
        if (! isset($data['tarif'])) {
            throw ValidationException::withMessages(['tarif' => 'Tarif belum tersedia; pilih harga master atau isi tarif dengan alasan.']);
        }
        $data['subkategori_ref'] ??= $bahan->subkategori_ref_default ?? $kegiatan->subkategori_ref_default ?? null;
        $data['subkategori_nama'] = null;
        if ($data['subkategori_ref']) {
            $ref = $mcp->panggil('list_subcategories', ['include_inactive' => false]);
            $sub = collect($ref['data'])->firstWhere('id', $data['subkategori_ref']);
            if (! $sub) {
                throw ValidationException::withMessages(['subkategori_ref' => 'Sub-kategori PDO tidak aktif atau tidak ditemukan.']);
            }
            $data['subkategori_nama'] = $sub['name'];
        }
        foreach (['dosis', 'konversi', 'rotasi', 'faktor_alokasi'] as $kolom) {
            $data[$kolom] ??= 1;
        }

        return $data;
    }

    private function bobot(object $u, array $data): array
    {
        $sql = match ($data['metode_fasing']) {
            'rkb' => DB::table('rkb')->where('rkap_unit_id', $u->id)->where('kegiatan_id', $data['kegiatan_id'])->selectRaw('bulan, SUM(volume) as bobot')->groupBy('bulan'),
            'produksi' => DB::table('produksi_rencana')->where('rkap_unit_id', $u->id)->selectRaw('bulan, kg as bobot'),
            default => null,
        };
        if ($sql) {
            $bobot = $sql->pluck('bobot', 'bulan');

            return array_map(fn ($b) => $bobot[$b] ?? 0, range(1, 12));
        }

        return $data['metode_fasing'] === 'bulan_tertentu' ? ($data['bulan_tertentu'] ?? []) : [];
    }

    public function hapus(Request $request, string $id): void
    {
        DB::transaction(function () use ($request, $id): void {
            $u = self::konteks($request, $id, 'baris', true);
            $row = $this->detail($id);
            abort_if($row['jenis'] !== 'hitung' || DB::table('baris_rincian')->where('induk_upah_id', $id)->exists(), 409);
            DB::table('baris_rincian')->where('id', $id)->delete();
            DB::table('rkap_unit')->where('id', $u->id)->update(['status_siap' => 'draf', 'hasil_validasi' => null]);
            AuditLog::append('baris_rincian', $id, 'hapus', $row, null, $request->user()->pdo_user_id, $request->ip());
        });
    }
}
