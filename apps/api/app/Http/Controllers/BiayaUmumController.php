<?php

namespace App\Http\Controllers;

use App\Domain\Hitung\MesinAnggaran;
use App\Domain\Hitung\PosAnggaran;
use App\Http\ApiResponse;
use App\Integrasi\McpClient;
use App\Otorisasi\AksesRkap;
use App\Services\AuditLog;
use App\Services\KonteksRkap;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

// API-25, ENT-23, SRS-28, CALC-02
final class BiayaUmumController
{
    public function baca(Request $request, string $versi, string $unit): JsonResponse
    {
        $u = KonteksRkap::unit($request, $versi, $unit);
        // S2-24, K-41: unit ternak punya Gaji & Biaya Umum sendiri (SRS-09, pos `T`).
        abort_unless(in_array($u->jenis, ['kebun', 'ternak'], true), 404);

        return ApiResponse::success($this->grid($u->id));
    }

    public function simpan(Request $request, string $versi, string $unit, McpClient $mcp): JsonResponse
    {
        abort_unless(AksesRkap::boleh($request->user(), 'biaya-umum'), 403);
        $input = $request->validate([
            'sel' => 'sometimes|list|max:1200',
            'sel.*' => 'required|array:item_id,bulan,nilai',
            'sel.*.item_id' => 'required|uuid',
            'sel.*.bulan' => 'required|integer|between:1,12',
            'sel.*.nilai' => 'required|integer|min:0|max:99999999999999',
            'item_baru' => 'sometimes|array:kelompok_no,uraian,subkategori_ref',
            'item_baru.kelompok_no' => 'required_with:item_baru|integer|between:1,15',
            'item_baru.uraian' => 'required_with:item_baru|string|max:255',
            'item_baru.subkategori_ref' => 'nullable|uuid',
        ]);
        $ref = $input['item_baru']['subkategori_ref'] ?? null;
        $namaRef = null;
        if ($ref !== null) {
            $hasil = $mcp->panggil('list_subcategories', ['include_inactive' => false]);
            $namaRef = collect($hasil['data'])->firstWhere('id', $ref)['name'] ?? null;
            if ($namaRef === null || $hasil['sumber_basi']) {
                throw ValidationException::withMessages(['item_baru.subkategori_ref' => 'Pilih sub-kategori PDO aktif.']);
            }
        }

        return DB::transaction(function () use ($request, $versi, $unit, $input, $ref, $namaRef): JsonResponse {
            $u = KonteksRkap::unit($request, $versi, $unit, true);
            abort_unless(in_array($u->jenis, ['kebun', 'ternak'], true), 404);
            $oleh = $request->user()->pdo_user_id;
            $awal = collect($this->grid($u->id)['kelompok']);
            $items = $awal->flatMap(fn (array $kelompok) => array_map(
                fn (array $row) => [...$row, 'kelompok' => $kelompok], $kelompok['item'],
            ))->keyBy('id');
            $perItem = [];
            foreach ($input['sel'] ?? [] as $sel) {
                if (! $items->has($sel['item_id']) || isset($perItem[$sel['item_id']][$sel['bulan']])) {
                    throw ValidationException::withMessages(['sel' => 'Item di luar grid unit atau sel ganda.']);
                }
                $perItem[$sel['item_id']][$sel['bulan']] = (int) $sel['nilai'];
            }
            foreach ($perItem as $itemId => $sel) {
                $item = $items[$itemId];
                $bulan = $item['bulan'];
                foreach ($sel as $b => $nilai) {
                    $bulan[$b - 1] = $nilai;
                }
                $this->tulis($request, $u->id, $item['kelompok'], $item, $bulan, $u->jenis);
            }
            if (isset($input['item_baru'])) {
                $baru = $input['item_baru'];
                $kelompok = $awal->firstWhere('kelompok_no', $baru['kelompok_no']);
                $this->tulis($request, $u->id, $kelompok, [
                    'baris_id' => null, 'templat_item_id' => null, 'uraian' => $baru['uraian'],
                    'subkategori_ref' => $ref, 'subkategori_nama' => $namaRef,
                ], array_fill(0, 12, 0), $u->jenis);
            }

            if ($perItem !== [] || isset($input['item_baru'])) {
                KonteksRkap::tandaiDrafUnit($u->id);
            }

            return ApiResponse::success($this->grid($u->id));
        });
    }

    private function tulis(Request $request, string $unit, array $kelompok, array $item, array $bulan, string $jenisUnit): void
    {
        $oleh = $request->user()->pdo_user_id;
        $id = $item['baris_id'];
        if ($id === null) {
            $pusat = DB::table('pusat_biaya')->where('rkap_unit_id', $unit)->where('kode', $kelompok['pusat_biaya_kode'])->value('id');
            if ($pusat === null) {
                $data = KonteksRkap::kolom($oleh);
                DB::table('pusat_biaya')->insert([...$data, 'rkap_unit_id' => $unit,
                    'kode' => $kelompok['pusat_biaya_kode'], 'nama' => $kelompok['pusat_biaya_kode'] === 'GSK' ? 'Gaji staf' : 'Biaya umum']);
                $pusat = $data['id'];
            }
            $kode = 'BU-2027-'.$kelompok['kelompok_no'];
            $g = DB::table('kelompok_kegiatan')->where('pusat_biaya_id', $pusat)->where('templat_kelompok_kode', $kode)->value('id');
            if ($g === null) {
                $data = KonteksRkap::kolom($oleh);
                // SRS-09a: pos anggaran default kelompok templat biaya umum (ENT-23).
                DB::table('kelompok_kegiatan')->insert([...$data, 'pusat_biaya_id' => $pusat, 'templat_kelompok_kode' => $kode,
                    'no' => $kelompok['kelompok_no'], 'urutan' => $kelompok['kelompok_no'], 'nama' => $kelompok['nama'],
                    'pos_anggaran_kode' => PosAnggaran::bawaan($kelompok['pusat_biaya_kode'], null, (int) $kelompok['kelompok_no'], $jenisUnit)]);
                $g = $data['id'];
            }
            $data = KonteksRkap::kolom($oleh);
            $id = $data['id'];
            DB::table('baris_rincian')->insert([...$data, 'kelompok_id' => $g,
                'jenis' => 'nominal_bulanan', 'uraian' => $item['uraian'], 'templat_item_id' => $item['templat_item_id'],
                'subkategori_ref' => $item['subkategori_ref'], 'subkategori_nama' => $item['subkategori_nama'] ?? null,
                'total' => 0, 'metode_fasing' => 'langsung']);
        }
        $total = array_sum(MesinAnggaran::fasing(0, 'langsung', $bulan));
        DB::table('baris_rincian')->where('id', $id)->update(['total' => $total, 'updated_at' => now(), 'updated_by' => $oleh]);
        $rows = [];
        foreach (array_values($bulan) as $i => $nilai) {
            $rows[] = [...KonteksRkap::kolom($oleh), 'baris_id' => $id, 'bulan' => $i + 1, 'nilai' => $nilai];
        }
        DB::table('baris_bulan')->upsert($rows, ['baris_id', 'bulan'], ['nilai', 'updated_at', 'updated_by']);
        AuditLog::append('baris_rincian', $id, 'simpan', isset($item['bulan']) ? ['bulan' => $item['bulan']] : null,
            ['bulan' => $bulan, 'total' => $total], $oleh, $request->ip());
    }

    private function grid(string $unit): array
    {
        $baris = DB::table('baris_rincian as b')
            ->join('kelompok_kegiatan as k', 'k.id', '=', 'b.kelompok_id')
            ->join('pusat_biaya as p', 'p.id', '=', 'k.pusat_biaya_id')
            ->where('p.rkap_unit_id', $unit)->where('b.jenis', 'nominal_bulanan')
            ->where('k.templat_kelompok_kode', 'like', 'BU-2027-%')
            ->get(['b.*', 'k.no'])->groupBy('no');
        $bulanDb = DB::table('baris_bulan')->whereIn('baris_id', $baris->flatten()->pluck('id'))->get()->groupBy('baris_id');
        $item = function (?object $tpl, ?object $db) use ($bulanDb): array {
            $nilai = $db ? ($bulanDb->get($db->id)?->pluck('nilai', 'bulan')->all() ?? []) : [];
            $bulan = array_map(fn (int $b) => (int) ($nilai[$b] ?? 0), range(1, 12));

            return [
                'id' => $db->id ?? $tpl->id, 'baris_id' => $db?->id, 'templat_item_id' => $tpl?->id,
                'jabatan' => $tpl?->jabatan, 'uraian' => $db->uraian ?? $tpl->item,
                'subkategori_ref' => $db->subkategori_ref ?? $tpl?->subkategori_ref_default,
                'subkategori_nama' => $db?->subkategori_nama, 'bulan' => $bulan, 'total' => $db?->total ?? 0,
            ];
        };
        $groups = DB::table('templat_biaya_umum')->where('kode_templat', 'BU-2027')->orderBy('urutan')->get()->groupBy('kelompok_no')
            ->map(function ($rows, $no) use ($baris, $item): array {
                $tersimpan = $baris->get($no, collect());
                $byTemplat = $tersimpan->keyBy('templat_item_id');
                $items = $rows->map(fn ($tpl) => $item($tpl, $byTemplat->get($tpl->id)))
                    ->concat($tersimpan->whereNull('templat_item_id')->map(fn ($row) => $item(null, $row)))->all();

                return ['kelompok_no' => $no, 'nama' => $rows->first()->kelompok_nama,
                    'pusat_biaya_kode' => $rows->first()->pusat_biaya_kode, 'item' => $items,
                    'total' => collect($items)->sum('total')];
            })->values()->all();

        $gaji = collect($groups)->where('pusat_biaya_kode', 'GSK')->sum('total');
        $umum = collect($groups)->where('pusat_biaya_kode', 'BUM')->sum('total');

        return ['kelompok' => $groups, 'gaji' => $gaji, 'umum' => $umum, 'total' => $gaji + $umum];
    }
}
