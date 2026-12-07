<?php

namespace App\Http\Controllers;

use App\Http\ApiResponse;
use App\Services\AuditLog;
use App\Services\KonteksRkap;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * API-72, FR-RKP-04, FR-RKP-16, ENT-06, K-42 — kelompok kegiatan lewat layar.
 *
 * Kelompok hanya dipilih dari master kegiatan pusat biaya itu; tidak ada nama bebas. Nama
 * kelompok = nama kegiatan dan pos anggarannya = `kegiatan.pos_anggaran_default` (SRS-09a),
 * yang selanjutnya hanya dapat diubah ADMIN lewat API-71.
 */
final class KelompokKegiatanController
{
    /**
     * Pusat biaya yang kelompoknya tidak dibuat di layar ini (ERR-RKP-02): `GSK`/`BUM` memakai
     * templat Gaji & Biaya Umum (API-25), `INV` memakai WBD proyek, dan `PDL`/`PTR`/`HBB`
     * diisi sebagai nominal bulanan.
     */
    public const PUSAT_TANPA_KELOMPOK = ['GSK', 'BUM', 'INV', ...NominalBulananController::PUSAT];

    public function tersedia(Request $request, string $pusat): JsonResponse
    {
        $p = $this->pusat($request, $pusat);

        return ApiResponse::success([
            'pusat_biaya' => ['id' => $p->id, 'kode' => $p->kode, 'nama' => $p->nama, 'unit_kode' => $p->unit_kode],
            'kegiatan' => $this->pilihan($p),
        ]);
    }

    public function buat(Request $request, string $pusat): JsonResponse
    {
        $data = $request->validate(['kegiatan_id' => 'required|uuid|exists:kegiatan,id']);

        return DB::transaction(function () use ($request, $pusat, $data): JsonResponse {
            $p = $this->pusat($request, $pusat, true);
            $pilihan = collect($this->pilihan($p))->firstWhere('id', $data['kegiatan_id']);
            if ($pilihan === null) {
                return ApiResponse::error('ERR-HTTP-422', 'Kegiatan tidak tersedia untuk pusat biaya ini.', 422, [
                    'kegiatan_id' => ['Pilih kegiatan master pusat biaya ini yang belum dipakai.'],
                ]);
            }
            $oleh = $request->user()->pdo_user_id;
            $urutan = (int) DB::table('kelompok_kegiatan')->where('pusat_biaya_id', $p->id)->max('urutan');
            $kelompok = [
                ...KonteksRkap::kolom($oleh), 'pusat_biaya_id' => $p->id, 'kegiatan_id' => $pilihan['id'],
                'nama' => $pilihan['nama'], 'no' => $urutan + 1, 'urutan' => $urutan + 1,
                'pos_anggaran_kode' => $pilihan['pos_anggaran_default'],
            ];
            DB::table('kelompok_kegiatan')->insert($kelompok);
            KonteksRkap::tandaiDrafUnit($p->rkap_unit_id);
            AuditLog::append('kelompok_kegiatan', $kelompok['id'], 'buat', null,
                ['nama' => $kelompok['nama'], 'kegiatan_id' => $kelompok['kegiatan_id'],
                    'pos_anggaran_kode' => $kelompok['pos_anggaran_kode']], $oleh, $request->ip());

            return ApiResponse::success($this->tampil($kelompok['id']), status: 201);
        });
    }

    public function hapus(Request $request, string $id): JsonResponse
    {
        return DB::transaction(function () use ($request, $id): JsonResponse {
            abort_unless(Str::isUuid($id), 404);
            $g = DB::table('kelompok_kegiatan as g')->join('pusat_biaya as p', 'p.id', '=', 'g.pusat_biaya_id')
                ->join('rkap_unit as u', 'u.id', '=', 'p.rkap_unit_id')->where('g.id', $id)
                ->select('g.id', 'g.nama', 'g.kegiatan_id', 'g.pos_anggaran_kode', 'p.kode as pusat_biaya_kode',
                    'p.rkap_unit_id', 'u.rkap_versi_id', 'u.id as unit_id')->lock('for update of g')->first();
            abort_unless($g, 404);
            KonteksRkap::unit($request, $g->rkap_versi_id, $g->unit_id, true);
            if (in_array($g->pusat_biaya_kode, self::PUSAT_TANPA_KELOMPOK, true)) {
                return ApiResponse::error('ERR-RKP-02',
                    "Kelompok pusat biaya {$g->pusat_biaya_kode} tidak dikelola lewat layar ini.", 422);
            }
            if (DB::table('baris_rincian')->where('kelompok_id', $g->id)->exists()) {
                return ApiResponse::error('ERR-RKP-05',
                    'Kelompok kegiatan masih berisi baris rincian; hapus barisnya lebih dulu.', 409);
            }
            DB::table('kelompok_kegiatan')->where('id', $g->id)->delete();
            KonteksRkap::tandaiDrafUnit($g->rkap_unit_id);
            AuditLog::append('kelompok_kegiatan', $g->id, 'hapus',
                ['nama' => $g->nama, 'kegiatan_id' => $g->kegiatan_id, 'pos_anggaran_kode' => $g->pos_anggaran_kode],
                null, $request->user()->pdo_user_id, $request->ip());

            return ApiResponse::success(null);
        });
    }

    /** Pusat biaya beserta unitnya, sesudah hak akses dan kunci versi diperiksa (ERR-RKP-01/02). */
    private function pusat(Request $request, string $id, bool $ubah = false): object
    {
        abort_unless(Str::isUuid($id), 404);
        $p = DB::table('pusat_biaya as p')->join('rkap_unit as u', 'u.id', '=', 'p.rkap_unit_id')
            ->where('p.id', $id)->select('p.id', 'p.kode', 'p.nama', 'p.rkap_unit_id',
                'u.rkap_versi_id', 'u.id as unit_id', 'u.unit_kode')->first();
        abort_unless($p, 404);
        KonteksRkap::unit($request, $p->rkap_versi_id, $p->unit_id, $ubah);
        if (in_array($p->kode, self::PUSAT_TANPA_KELOMPOK, true)) {
            throw new HttpResponseException(ApiResponse::error('ERR-RKP-02',
                "Kelompok pusat biaya {$p->kode} tidak dikelola lewat layar ini.", 422));
        }

        return $p;
    }

    /**
     * Master kegiatan aktif pusat biaya ini yang belum dipakai — baik lewat `kegiatan_id`
     * maupun lewat nama kelompok yang sudah ada, supaya kelompok hasil impor tidak
     * ditawarkan ulang dengan nama yang sama.
     *
     * @return list<array{id: string, kode: string, nama: string, pos_anggaran_default: ?string}>
     */
    private function pilihan(object $p): array
    {
        $terpakai = DB::table('kelompok_kegiatan')->where('pusat_biaya_id', $p->id)
            ->select('kegiatan_id', 'nama')->get();

        return DB::table('kegiatan')->where('pusat_biaya_kode', $p->kode)->where('aktif', true)
            ->whereNotIn('id', $terpakai->pluck('kegiatan_id')->filter()->values()->all())
            ->whereNotIn(DB::raw('lower(nama)'), $terpakai->pluck('nama')->map(fn (string $n): string => mb_strtolower($n))->values()->all())
            ->orderBy('kode')->get(['id', 'kode', 'nama', 'pos_anggaran_default'])
            ->map(fn (object $k): array => (array) $k)->all();
    }

    /** @return array<string, mixed> */
    private function tampil(string $id): array
    {
        $g = DB::table('kelompok_kegiatan as g')->join('kegiatan as k', 'k.id', '=', 'g.kegiatan_id')
            ->where('g.id', $id)->select('g.id', 'g.nama', 'g.pos_anggaran_kode', 'g.urutan',
                'k.kode as kegiatan_kode', 'g.kegiatan_id')->first();

        return ['kelompok' => (array) $g, 'baris' => []];
    }
}
