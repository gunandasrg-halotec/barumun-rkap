<?php

namespace App\Http\Controllers;

use App\Auth\Peran;
use App\Domain\UnitRkap;
use App\Http\ApiResponse;
use App\Integrasi\GalatMcp;
use App\Integrasi\McpClient;
use App\Models\AuditLog;
use App\Models\PenggunaSesi;
use App\Otorisasi\AksesRkap;
use App\Services\KonteksRkap;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Peran tambahan RKAP (keputusan pemilik produk 2026-12-14): peran yang tidak ada di PDO, misalnya
 * Staff Agronomi, ditetapkan Admin RKAP untuk sebuah akun PDO (berdasarkan email). Login tetap lewat
 * PDO; RKAP memakai peran dan unit dari sini. Akun dan kata sandi tetap dikelola di PDO.
 */
final class PenggunaRkapController
{
    public function index(Request $request): JsonResponse
    {
        abort_unless(AksesRkap::boleh($request->user(), 'pengguna'), 403);

        return ApiResponse::success(DB::table('peran_rkap')->orderBy('email')->get()->map(fn (object $row): array => [
            'id' => $row->id, 'email' => $row->email, 'nama' => $row->nama, 'peran' => $row->peran,
            'unit_refs' => json_decode($row->unit_refs, true) ?: [], 'diperbarui_pada' => $row->updated_at,
        ]));
    }

    public function simpan(Request $request, McpClient $mcp): JsonResponse
    {
        abort_unless(AksesRkap::boleh($request->user(), 'pengguna'), 403);
        $input = $request->validate([
            'email' => 'required|email|max:255',
            'nama' => 'nullable|string|max:255',
            'peran' => ['required', 'string', Rule::in(Peran::PERAN_TAMBAHAN_RKAP)],
            'unit_refs' => 'required|array|list|min:1|max:20',
            'unit_refs.*' => 'required|uuid|distinct',
        ]);
        $email = strtolower($input['email']);
        abort_if(DB::table('admin_lokal')->where('email', $email)->exists(), 422, 'Admin lokal tidak dapat diberi peran tambahan.');

        try {
            $unit = $mcp->panggil('list_units')['data'];
        } catch (GalatMcp $e) {
            return ApiResponse::error($e->http === 502 ? 'ERR-MCP-02' : 'ERR-MCP-01', $e->getMessage(), $e->http);
        }
        $sah = collect($unit)->filter(fn (array $u): bool => ($u['is_active'] ?? true) && UnitRkap::dipakaiRkap($u['code']))
            ->map(fn (array $u): string => strtolower($u['id']))->all();
        $refs = array_values(array_unique(array_map('strtolower', $input['unit_refs'])));
        if (array_diff($refs, $sah) !== []) {
            throw ValidationException::withMessages(['unit_refs' => 'Unit tidak dikenal atau bukan unit RKAP.']);
        }

        return DB::transaction(function () use ($request, $input, $email, $refs): JsonResponse {
            $oleh = $request->user()->pdo_user_id;
            $lama = DB::table('peran_rkap')->where('email', $email)->lockForUpdate()->first();
            $nilai = ['nama' => $input['nama'] ?? null, 'peran' => $input['peran'], 'unit_refs' => json_encode($refs)];
            if ($lama) {
                DB::table('peran_rkap')->where('id', $lama->id)->update([...$nilai, 'updated_at' => now(), 'updated_by' => $oleh]);
                $id = $lama->id;
            } else {
                $baris = [...KonteksRkap::kolom($oleh), 'email' => $email, ...$nilai];
                DB::table('peran_rkap')->insert($baris);
                $id = $baris['id'];
            }
            AuditLog::append('peran_rkap', $id, $lama ? 'ubah' : 'buat',
                $lama ? ['peran' => $lama->peran, 'unit_refs' => json_decode($lama->unit_refs, true)] : null,
                ['email' => $email, 'peran' => $input['peran'], 'unit_refs' => $refs], $oleh, $request->ip());
            $this->cabutSesi($email);

            return ApiResponse::success(['id' => $id, 'email' => $email, ...$nilai, 'unit_refs' => $refs]);
        });
    }

    public function hapus(Request $request, string $id): JsonResponse
    {
        abort_unless(AksesRkap::boleh($request->user(), 'pengguna'), 403);

        return DB::transaction(function () use ($request, $id): JsonResponse {
            $lama = DB::table('peran_rkap')->where('id', $id)->lockForUpdate()->first();
            abort_unless($lama, 404);
            DB::table('peran_rkap')->where('id', $id)->delete();
            AuditLog::append('peran_rkap', $id, 'hapus', ['email' => $lama->email, 'peran' => $lama->peran,
                'unit_refs' => json_decode($lama->unit_refs, true)], null, $request->user()->pdo_user_id, $request->ip());
            $this->cabutSesi($lama->email);

            return ApiResponse::success(null, 'Peran tambahan dicabut.');
        });
    }

    /** Peran berubah: sesi lama pengguna itu dicabut agar login berikutnya memakai peran baru. */
    private function cabutSesi(string $email): void
    {
        PenggunaSesi::query()->where('email', $email)->get()->each(fn (PenggunaSesi $s) => $s->tokens()->delete());
    }
}
