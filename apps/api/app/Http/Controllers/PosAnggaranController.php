<?php

namespace App\Http\Controllers;

use App\Domain\Hitung\PosAnggaran;
use App\Http\ApiResponse;
use App\Otorisasi\AksesRkap;
use App\Services\AuditLog;
use App\Services\KonteksRkap;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

// API-71, FR-RKP-16, ENT-35, SRS-09a, ERR-RKP-04.
final class PosAnggaranController
{
    public function baca(Request $request, string $id): JsonResponse
    {
        abort_unless(AksesRkap::boleh($request->user(), 'pos-anggaran'), 403);

        return ApiResponse::success($this->tampil($this->kelompok($id)));
    }

    public function simpan(Request $request, string $id): JsonResponse
    {
        abort_unless(AksesRkap::boleh($request->user(), 'pos-anggaran'), 403);
        $data = $request->validate([
            'pos_anggaran_kode' => ['present', 'nullable', Rule::in(PosAnggaran::kode())],
        ]);

        return DB::transaction(function () use ($request, $id, $data): JsonResponse {
            $g = $this->kelompok($id, true);
            // SRS-11: pos hanya dapat diubah selama versi belum terkunci.
            KonteksRkap::periksaKunci(DB::table('rkap_versi')->where('id', $g->rkap_versi_id)->value('status'), true);
            $pos = $data['pos_anggaran_kode'];
            if (! PosAnggaran::sesuaiPusat($g->pusat_biaya_kode, $pos)) {
                return ApiResponse::error('ERR-RKP-04',
                    'Pos anggaran tidak sesuai pusat biaya: pos pendapatan hanya untuk PDL/PTR.', 422);
            }
            DB::table('kelompok_kegiatan')->where('id', $g->id)
                ->update(['pos_anggaran_kode' => $pos, 'updated_at' => now(), 'updated_by' => $request->user()->pdo_user_id]);
            KonteksRkap::tandaiDrafUnit($g->rkap_unit_id);
            AuditLog::append('kelompok_kegiatan', $g->id, 'ubah-pos-anggaran',
                ['pos_anggaran_kode' => $g->pos_anggaran_kode], ['pos_anggaran_kode' => $pos],
                $request->user()->pdo_user_id, $request->ip());

            return ApiResponse::success($this->tampil($this->kelompok($id)));
        });
    }

    private function kelompok(string $id, bool $kunci = false): object
    {
        abort_unless(Str::isUuid($id), 404);
        $query = DB::table('kelompok_kegiatan as g')
            ->join('pusat_biaya as p', 'p.id', '=', 'g.pusat_biaya_id')
            ->join('rkap_unit as u', 'u.id', '=', 'p.rkap_unit_id')
            ->where('g.id', $id)
            ->select('g.id', 'g.nama', 'g.pos_anggaran_kode', 'p.kode as pusat_biaya_kode',
                'p.rkap_unit_id', 'u.unit_kode', 'u.rkap_versi_id');
        if ($kunci) {
            $query->lock('for update of g');
        }
        $hasil = $query->first();
        abort_unless($hasil, 404);

        return $hasil;
    }

    private function tampil(object $g): array
    {
        return [
            'kelompok' => ['id' => $g->id, 'nama' => $g->nama, 'pusat_biaya_kode' => $g->pusat_biaya_kode, 'unit_kode' => $g->unit_kode],
            'pos_anggaran_kode' => $g->pos_anggaran_kode,
            'pilihan' => array_values(array_filter(array_map(
                fn (string $kode): array => ['kode' => $kode, ...PosAnggaran::DAFTAR[$kode]],
                PosAnggaran::kode(),
            ), fn (array $pos): bool => PosAnggaran::sesuaiPusat($g->pusat_biaya_kode, $pos['kode']))),
        ];
    }
}
