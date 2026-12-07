<?php

namespace App\Http\Controllers;

use App\Domain\Hitung\MesinAnggaran;
use App\Domain\Hitung\PosAnggaran;
use App\Http\ApiResponse;
use App\Integrasi\McpClient;
use App\Otorisasi\AksesRkap;
use App\Services\AuditLog;
use App\Services\KonteksRkap;
use App\Services\PenyusunanRkap;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

// FR-RKP-15 (a)/(c), BR-HIT-08, CALC-02, BR-TRK-01: pendapatan lain-lain, pendapatan ternak,
// dan beban bunga & bank — nominal per bulan di luar templat biaya umum (API-25).
final class NominalBulananController
{
    /** CALC-02: pusat biaya yang menerima baris `nominal_bulanan` di luar templat biaya umum. */
    public const PUSAT = ['PDL', 'PTR', 'HBB'];

    public function baca(Request $request, string $versi, string $unit, string $pusat): JsonResponse
    {
        $u = KonteksRkap::unit($request, $versi, $unit);

        return ApiResponse::success($this->grid($u, $this->pusat($u, $pusat)));
    }

    public function simpan(Request $request, string $versi, string $unit, string $pusat, McpClient $mcp): JsonResponse
    {
        abort_unless(in_array($pusat, self::PUSAT, true), 404);
        // BR-HO-01/BR-TRK-01: pendapatan lain-lain & ternak serta beban bunga disusun MANAJER_KEUANGAN.
        abort_unless(AksesRkap::boleh($request->user(), $pusat === 'HBB' ? 'ho' : 'biaya-umum'), 403);
        $input = $request->validate([
            'sel' => 'sometimes|list|max:600',
            'sel.*' => 'required|array:baris_id,bulan,nilai',
            'sel.*.baris_id' => 'required|uuid',
            'sel.*.bulan' => 'required|integer|between:1,12',
            'sel.*.nilai' => 'required|integer|min:0|max:99999999999999',
            'item_baru' => 'sometimes|array:uraian,subkategori_ref',
            'item_baru.uraian' => ['required_with:item_baru', 'string', 'max:255'],
            'item_baru.subkategori_ref' => ['nullable', 'uuid', Rule::requiredIf($pusat === 'HBB' && $request->has('item_baru'))],
            'hapus' => 'sometimes|list|max:200',
            'hapus.*' => 'required|uuid',
        ]);
        $ref = $input['item_baru']['subkategori_ref'] ?? null;
        $namaRef = null;
        if ($ref !== null) {
            // FR-RKP-15 (a): baris pendapatan tidak dipetakan ke sub-kategori PDO (CALC-08).
            if (PosAnggaran::pendapatan(PosAnggaran::bawaan($pusat))) {
                throw ValidationException::withMessages(['item_baru.subkategori_ref' => 'Baris pendapatan tidak memakai sub-kategori PDO.']);
            }
            $hasil = $mcp->panggil('list_subcategories', ['include_inactive' => false]);
            $namaRef = collect($hasil['data'])->firstWhere('id', $ref)['name'] ?? null;
            if ($namaRef === null || $hasil['sumber_basi']) {
                throw ValidationException::withMessages(['item_baru.subkategori_ref' => 'Pilih sub-kategori PDO aktif.']);
            }
        }

        return DB::transaction(function () use ($request, $versi, $unit, $pusat, $input, $ref, $namaRef): JsonResponse {
            $u = KonteksRkap::unit($request, $versi, $unit, true);
            $p = $this->pusat($u, $pusat);
            $oleh = $request->user()->pdo_user_id;
            $kelompok = $this->kelompok($p, $pusat, $oleh, $u->jenis);
            $milik = DB::table('baris_rincian')->where('kelompok_id', $kelompok)->pluck('id')->flip();

            foreach ($input['hapus'] ?? [] as $id) {
                abort_unless($milik->has($id), 404);
                DB::table('baris_rincian')->where('id', $id)->delete();
                AuditLog::append('baris_rincian', $id, 'hapus', null, null, $oleh, $request->ip());
            }
            if (isset($input['item_baru'])) {
                $baru = KonteksRkap::kolom($oleh);
                DB::table('baris_rincian')->insert([...$baru, 'kelompok_id' => $kelompok, 'jenis' => 'nominal_bulanan',
                    'uraian' => $input['item_baru']['uraian'], 'subkategori_ref' => $ref, 'subkategori_nama' => $namaRef,
                    'total' => 0, 'metode_fasing' => 'langsung']);
                foreach (range(1, 12) as $m) {
                    DB::table('baris_bulan')->insert([...KonteksRkap::kolom($oleh), 'baris_id' => $baru['id'], 'bulan' => $m, 'nilai' => 0]);
                }
                $milik[$baru['id']] = true;
                AuditLog::append('baris_rincian', $baru['id'], 'buat', null, ['uraian' => $input['item_baru']['uraian']], $oleh, $request->ip());
            }

            $perBaris = [];
            foreach ($input['sel'] ?? [] as $sel) {
                if (! $milik->has($sel['baris_id']) || isset($perBaris[$sel['baris_id']][$sel['bulan']])) {
                    throw ValidationException::withMessages(['sel' => 'Baris di luar pusat biaya unit atau sel ganda.']);
                }
                $perBaris[$sel['baris_id']][$sel['bulan']] = (int) $sel['nilai'];
            }
            foreach ($perBaris as $id => $sel) {
                $bulan = PenyusunanRkap::bulan($id);
                foreach ($sel as $b => $nilai) {
                    $bulan[$b - 1] = $nilai;
                }
                // CALC-02: total = Σ 12 bulan; nilai bulan ≥ 0 (ERR-HIT-04).
                $nilaiBulan = MesinAnggaran::fasing(0, 'langsung', $bulan);
                DB::table('baris_rincian')->where('id', $id)->update([
                    'total' => array_sum($nilaiBulan), 'updated_at' => now(), 'updated_by' => $oleh]);
                foreach ($nilaiBulan as $i => $nilai) {
                    DB::table('baris_bulan')->updateOrInsert(['baris_id' => $id, 'bulan' => $i + 1],
                        ['nilai' => $nilai, 'updated_at' => now(), 'updated_by' => $oleh]);
                }
                AuditLog::append('baris_rincian', $id, 'simpan', null, ['bulan' => $nilaiBulan], $oleh, $request->ip());
            }
            if ($perBaris !== [] || isset($input['item_baru']) || ($input['hapus'] ?? []) !== []) {
                KonteksRkap::tandaiDrafUnit($u->id);
            }

            return ApiResponse::success($this->grid($u, $p));
        });
    }

    private function pusat(object $u, string $kode): object
    {
        abort_unless(in_array($kode, self::PUSAT, true), 404);
        abort_unless(in_array($kode, PenyusunanRkap::PUSAT_JENIS[$u->jenis] ?? [], true), 404);
        $p = DB::table('pusat_biaya')->where('rkap_unit_id', $u->id)->where('kode', $kode)->first();
        abort_unless($p, 404);

        return $p;
    }

    private function kelompok(object $p, string $kode, ?string $oleh, ?string $jenisUnit = null): string
    {
        $id = DB::table('kelompok_kegiatan')->where('pusat_biaya_id', $p->id)->orderBy('urutan')->orderBy('id')->value('id');
        if ($id === null) {
            $data = KonteksRkap::kolom($oleh);
            DB::table('kelompok_kegiatan')->insert([...$data, 'pusat_biaya_id' => $p->id,
                'nama' => PenyusunanRkap::PUSAT[$kode], 'pos_anggaran_kode' => PosAnggaran::bawaan($kode, null, null, $jenisUnit)]);
            $id = $data['id'];
        }

        return $id;
    }

    private function grid(object $u, object $p): array
    {
        $kelompok = DB::table('kelompok_kegiatan')->where('pusat_biaya_id', $p->id)->orderBy('urutan')->orderBy('id')->first();
        $baris = $kelompok === null ? collect() : DB::table('baris_rincian')->where('kelompok_id', $kelompok->id)
            ->where('jenis', 'nominal_bulanan')->orderBy('created_at')->orderBy('id')->get();
        $item = $baris->map(fn ($b): array => ['id' => $b->id, 'uraian' => $b->uraian,
            'subkategori_ref' => $b->subkategori_ref, 'subkategori_nama' => $b->subkategori_nama,
            'bulan' => PenyusunanRkap::bulan($b->id), 'total' => (string) $b->total])->values()->all();

        return ['unit_kode' => $u->unit_kode, 'pusat_biaya' => ['kode' => $p->kode, 'nama' => $p->nama],
            'pos_anggaran_kode' => $kelompok->pos_anggaran_kode ?? PosAnggaran::bawaan($p->kode, null, null, $u->jenis),
            'item' => $item,
            'total' => (string) array_sum(array_map(fn (array $i): int => (int) $i['total'], $item))];
    }
}
