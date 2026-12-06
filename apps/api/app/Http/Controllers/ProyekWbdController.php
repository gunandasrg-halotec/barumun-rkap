<?php

namespace App\Http\Controllers;

use App\Domain\Hitung\MesinAnggaran;
use App\Http\ApiResponse;
use App\Integrasi\McpClient;
use App\Otorisasi\AksesRkap;
use App\Services\AuditLog;
use App\Services\KonteksRkap;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

// API-28/29, ENT-20..22, FR-RKP-10/14
final class ProyekWbdController
{
    public function buat(Request $request, string $versi, McpClient $mcp): JsonResponse
    {
        abort_unless(AksesRkap::boleh($request->user(), 'investasi'), 403);
        $input = $request->validate([
            'nama' => 'required|string|max:255',
            'unit_induk_ref' => 'required|uuid',
            'unit_pdo_pengendali_ref' => 'nullable|uuid|different:unit_induk_ref',
            'blok_refs' => 'required|list|max:250',
            'blok_refs.*' => 'required|string|max:255|distinct',
            'salin_dari_pmo' => 'nullable|string|max:255',
        ]);
        $induk = KonteksRkap::unit($request, $versi, $input['unit_induk_ref']);
        abort_unless($induk->jenis === 'kebun', 422);
        $pengendali = $input['unit_pdo_pengendali_ref'] ?? null;
        if ($pengendali !== null) {
            $pdo = $mcp->panggil('list_units');
            if ($pdo['sumber_basi'] || ! collect($pdo['data'])->contains(fn ($u) => $u['id'] === $pengendali && $u['is_active'])) {
                throw ValidationException::withMessages(['unit_pdo_pengendali_ref' => 'Unit PDO pengendali tidak aktif atau tidak ditemukan.']);
            }
        }
        $sumber = isset($input['salin_dari_pmo']) ? $mcp->wbd($input['salin_dari_pmo']) : null;

        return DB::transaction(function () use ($request, $versi, $input, $sumber, $pengendali): JsonResponse {
            $induk = KonteksRkap::unit($request, $versi, $input['unit_induk_ref'], true);
            $areal = DB::table('areal_statemen')->where('tahun_anggaran_id', $induk->tahun_anggaran_id)->where('unit_ref', $induk->unit_ref)
                ->whereIn('blok_ref', $input['blok_refs'])->lockForUpdate()->get();
            // ENT-15: satu blok dapat punya beberapa baris (satu per tahun tanam), jadi yang
            // dibandingkan jumlah bloknya, bukan jumlah barisnya.
            if ($areal->pluck('blok_ref')->unique()->count() !== count($input['blok_refs'])
                || $areal->contains(fn ($bl) => $bl->fase === 'TANAM_ULANG')) {
                throw ValidationException::withMessages(['blok_refs' => 'Pilih blok terdaftar milik unit induk yang belum dialokasikan untuk tanam ulang.']);
            }
            $oleh = $request->user()->pdo_user_id;
            $proyek = KonteksRkap::kolom($oleh);
            $unit = KonteksRkap::kolom($oleh);
            $jumlahProyek = DB::table('proyek_tanam_ulang')->where('rkap_versi_id', $induk->rkap_versi_id)->count();
            $kode = 'RPL-'.substr((string) $induk->tahun, -2).($jumlahProyek === 0 ? '' : '-'.($jumlahProyek + 1));
            DB::table('rkap_unit')->insert([...$unit, 'rkap_versi_id' => $induk->rkap_versi_id, 'unit_ref' => $induk->unit_ref,
                'unit_kode' => $kode, 'kebun_kode' => $induk->kebun_kode, 'jenis' => 'proyek', 'status_siap' => 'draf']);
            DB::table('pusat_biaya')->insert([...KonteksRkap::kolom($oleh), 'rkap_unit_id' => $unit['id'], 'kode' => 'INV',
                'nama' => 'Investasi/Tanam Ulang']);
            DB::table('proyek_tanam_ulang')->insert([...$proyek,
                'rkap_unit_id' => $unit['id'], 'rkap_versi_id' => $induk->rkap_versi_id, 'nama' => $input['nama'],
                'unit_induk_ref' => $induk->unit_ref, 'unit_pdo_pengendali_ref' => $pengendali, 'blok_refs' => json_encode($input['blok_refs']),
                'luas_ha' => DB::table('areal_statemen')->whereIn('id', $areal->pluck('id'))->sum('luas_ha'),
                'pmo_proyek_sumber_ref' => $input['salin_dari_pmo'] ?? null,
            ]);
            foreach ($areal as $blok) {
                DB::table('areal_statemen')->where('id', $blok->id)->update(['fase' => 'TANAM_ULANG', 'updated_at' => now(), 'updated_by' => $oleh]);
                AuditLog::append('areal_statemen', $blok->id, 'ubah', ['fase' => $blok->fase], ['fase' => 'TANAM_ULANG'], $oleh, $request->ip());
            }
            foreach ($sumber['kelompok'] ?? [] as $i => $group) {
                $g = KonteksRkap::kolom($oleh);
                DB::table('wbd_kelompok')->insert([...$g, 'proyek_id' => $proyek['id'],
                    'kode' => $group['kode'], 'nama' => $group['nama'], 'urutan' => $i + 1, 'sumber' => 'pmo']);
                foreach ($group['item'] as $row) {
                    DB::table('wbd_item')->insert([...KonteksRkap::kolom($oleh), 'wbd_kelompok_id' => $g['id'],
                        'pmo_item_ref' => $row['id'], 'kode' => $row['kode'], 'uraian' => $row['uraian'], 'satuan' => $row['satuan'],
                        'volume' => $row['volume'], 'tarif' => $row['tarif'], 'biaya' => $row['biaya'],
                        'rencana_mulai' => $row['mulai'], 'rencana_selesai' => $row['selesai']]);
                }
            }
            $hasil = $this->data($proyek['id']);
            AuditLog::append('proyek_tanam_ulang', $proyek['id'], 'tambah', null, $hasil, $oleh, $request->ip());

            return ApiResponse::success($hasil, null, 201);
        });
    }

    public function baca(Request $request, string $id): JsonResponse
    {
        $proyek = $this->proyek($id);
        KonteksRkap::periksaUnit($request, $proyek->unit_induk_ref);

        return ApiResponse::success($this->data($id));
    }

    public function simpan(Request $request, string $id, McpClient $mcp): JsonResponse
    {
        abort_unless(AksesRkap::boleh($request->user(), 'investasi'), 403);
        $input = $request->validate([
            'kelompok' => 'present|list|max:100',
            'kelompok.*' => 'required|array:id,nama,item',
            'kelompok.*.id' => 'nullable|uuid|distinct',
            'kelompok.*.nama' => 'required|string|max:255',
            'kelompok.*.item' => 'present|list|max:500',
            'kelompok.*.item.*' => 'required|array:id,uraian,satuan,volume,tarif,rencana_mulai,rencana_selesai,subkategori_ref',
            'kelompok.*.item.*.id' => 'nullable|uuid|distinct',
            'kelompok.*.item.*.uraian' => 'required|string|max:255',
            'kelompok.*.item.*.satuan' => 'required|string|max:64',
            'kelompok.*.item.*.volume' => 'required|numeric|decimal:0,6|min:0|max:99999999999999',
            'kelompok.*.item.*.tarif' => 'required|numeric|decimal:0,6|min:0|max:99999999999999',
            'kelompok.*.item.*.rencana_mulai' => 'nullable|date_format:Y-m-d',
            'kelompok.*.item.*.rencana_selesai' => 'nullable|date_format:Y-m-d',
            'kelompok.*.item.*.subkategori_ref' => 'nullable|uuid',
        ]);
        $ref = collect($input['kelompok'])->pluck('item')->flatten(1)->pluck('subkategori_ref')->filter()->unique();
        if ($ref->isNotEmpty()) {
            $hasil = $mcp->panggil('list_subcategories', ['include_inactive' => false]);
            if ($hasil['sumber_basi'] || $ref->diff(array_column($hasil['data'], 'id'))->isNotEmpty()) {
                throw ValidationException::withMessages(['kelompok' => 'Sub-kategori PDO tidak aktif atau tidak ditemukan.']);
            }
        }

        return DB::transaction(function () use ($request, $id, $input): JsonResponse {
            $proyek = $this->proyek($id);
            KonteksRkap::versi($request, $proyek->rkap_versi_id, true);
            KonteksRkap::periksaUnit($request, $proyek->unit_induk_ref, true);
            $lama = $this->data($id);
            $oleh = $request->user()->pdo_user_id;
            $q = DB::table('wbd_kelompok')->where('proyek_id', $id);
            $kelompokLama = (clone $q)->get()->keyBy('id');
            $idKelompok = [];
            foreach ($input['kelompok'] as $i => $entry) {
                $gid = $entry['id'] ?? null;
                $row = $gid ? $kelompokLama->get($gid) : null;
                if ($gid !== null && ($row === null || $row->dihapus)) {
                    throw ValidationException::withMessages(['kelompok' => 'Kelompok tidak tersedia dalam proyek.']);
                }
                if ($gid === null) {
                    $g = KonteksRkap::kolom($oleh);
                    $gid = $g['id'];
                    for ($n = 1; (clone $q)->where('kode', $kode = $this->romawi($n))->exists(); $n++) {
                    }
                    DB::table('wbd_kelompok')->insert([...$g, 'proyek_id' => $id, 'kode' => $kode, 'nama' => $entry['nama'], 'urutan' => $i + 1, 'sumber' => 'baru']);
                } else {
                    DB::table('wbd_kelompok')->where('id', $gid)->update(['nama' => $entry['nama'], 'urutan' => $i + 1, 'updated_by' => $oleh, 'updated_at' => now()]);
                }
                $idKelompok[] = $gid;
                $this->tulisItem($gid, $entry['item'], $oleh);
            }
            $hapus = (clone $q)->whereNotIn('id', $idKelompok)->where('dihapus', false);
            DB::table('wbd_item')->whereIn('wbd_kelompok_id', (clone $hapus)->select('id'))->update(['dihapus' => true, 'updated_by' => $oleh, 'updated_at' => now()]);
            $hapus->update(['dihapus' => true, 'updated_by' => $oleh, 'updated_at' => now()]);
            KonteksRkap::tandaiDrafUnit($proyek->rkap_unit_id);
            $hasil = $this->data($id);
            AuditLog::append('proyek_tanam_ulang', $id, 'ubah', $lama, $hasil, $oleh, $request->ip());

            return ApiResponse::success($hasil);
        });
    }

    private function tulisItem(string $gid, array $items, string $oleh): void
    {
        $kodeKelompok = DB::table('wbd_kelompok')->where('id', $gid)->value('kode');
        $q = DB::table('wbd_item')->where('wbd_kelompok_id', $gid);
        $lama = (clone $q)->get()->keyBy('id');
        $max = $lama->max(fn ($r) => preg_match('/^'.preg_quote($kodeKelompok, '/').'\.(\d+)/', $r->kode, $match) ? (int) $match[1] : 0) ?? 0;
        $aktif = [];
        foreach ($items as $item) {
            $id = $item['id'] ?? null;
            $row = $id ? $lama->get($id) : null;
            if ($id !== null && ($row === null || $row->dihapus)) {
                throw ValidationException::withMessages(['kelompok' => 'Item tidak tersedia dalam kelompok.']);
            }
            $mulai = $item['rencana_mulai'] ?? null;
            $selesai = $item['rencana_selesai'] ?? null;
            if ($mulai !== null && $selesai !== null && $selesai < $mulai) {
                throw ValidationException::withMessages(['kelompok' => 'Tanggal selesai mendahului tanggal mulai.']);
            }
            $nilai = [
                'uraian' => $item['uraian'], 'satuan' => $item['satuan'], 'volume' => $item['volume'], 'tarif' => $item['tarif'],
                'rencana_mulai' => $mulai, 'rencana_selesai' => $selesai,
                'subkategori_ref' => $item['subkategori_ref'] ?? null, 'updated_at' => now(), 'updated_by' => $oleh,
                'biaya' => $row && $row->volume == $item['volume'] && $row->tarif == $item['tarif']
                    ? $row->biaya : MesinAnggaran::hitung(['volume' => $item['volume'], 'tarif' => $item['tarif']])['total'],
            ];
            if ($id === null) {
                $identitas = KonteksRkap::kolom($oleh);
                $id = $identitas['id'];
                DB::table('wbd_item')->insert([...$identitas, ...$nilai, 'wbd_kelompok_id' => $gid, 'kode' => $kodeKelompok.'.'.(++$max)]);
            } else {
                DB::table('wbd_item')->where('id', $id)->update($nilai);
            }
            $aktif[] = $id;
        }
        $q->whereNotIn('id', $aktif)->where('dihapus', false)->update(['dihapus' => true, 'updated_by' => $oleh, 'updated_at' => now()]);
    }

    private function proyek(string $id): object
    {
        return DB::table('proyek_tanam_ulang')->where('id', $id)->first() ?? abort(404);
    }

    private function data(string $id): array
    {
        $p = $this->proyek($id);
        $kelompok = DB::table('wbd_kelompok')->where('proyek_id', $id)->where('dihapus', false)->orderBy('urutan')->get();
        $item = DB::table('wbd_item')->whereIn('wbd_kelompok_id', $kelompok->pluck('id'))->where('dihapus', false)->orderBy('created_at')->orderBy('id')
            ->get()->groupBy('wbd_kelompok_id');
        $total = DB::table('wbd_item')->whereIn('wbd_kelompok_id', $kelompok->pluck('id'))->where('dihapus', false)->sum('biaya');

        return [...(array) $p, 'blok_refs' => json_decode($p->blok_refs, true),
            'kelompok' => $kelompok->map(fn ($g) => [...(array) $g, 'item' => $item->get($g->id, collect())->values()]),
            'total' => $total];
    }

    private function romawi(int $n): string
    {
        $out = '';
        foreach ([100 => 'C', 90 => 'XC', 50 => 'L', 40 => 'XL', 10 => 'X', 9 => 'IX', 5 => 'V', 4 => 'IV', 1 => 'I'] as $nilai => $kode) {
            while ($n >= $nilai) {
                $out .= $kode;
                $n -= $nilai;
            }
        }

        return $out;
    }
}
