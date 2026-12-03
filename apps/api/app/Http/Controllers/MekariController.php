<?php

namespace App\Http\Controllers;

use App\Http\ApiResponse;
use App\Integrasi\McpClient;
use App\Services\AuditLog;
use App\Services\KonteksRkap;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

final class MekariController
{
    private function akses(Request $r): void
    {
        abort_unless(in_array($r->user()->peran, ['ADMIN', 'MANAJER_KEUANGAN'], true), 403);
    }

    private function unit(McpClient $mcp): array
    {
        $unit = $mcp->panggil('list_units');
        abort_if($unit['sumber_basi'] !== null, 503);

        return collect($unit['data'])->where('is_active', true)->whereIn('code', ['KP', 'BN', 'JM', 'SS'])->values()->all();
    }

    public function baca(Request $r, McpClient $mcp): JsonResponse
    {
        $this->akses($r);

        return ApiResponse::success(['pemetaan' => DB::table('mekari_pemetaan')->orderBy('akun_kode')->get(),
            'unit' => $this->unit($mcp), 'akun' => $mcp->akunMekari()['data']]);
    }

    public function simpan(Request $r, McpClient $mcp): JsonResponse
    {
        $this->akses($r);
        $in = $r->validate(['unit_ref' => 'required|uuid', 'akun_id' => ['required', 'string', 'regex:/^[1-9][0-9]{0,18}$/D'],
            'jenis' => 'required|in:pendapatan_tbs,biaya', 'aktif' => 'required|boolean']);
        abort_unless(collect($this->unit($mcp))->contains('id', $in['unit_ref']), 422);
        $accounts = $mcp->akunMekari();
        abort_if($accounts['sumber_basi'] !== null, 503);
        $account = collect($accounts['data'])->firstWhere('id', $in['akun_id']);
        abort_unless($account, 422);
        $oleh = $r->user()->pdo_user_id;

        return DB::transaction(function () use ($r, $in, $account, $oleh) {
            $q = DB::table('mekari_pemetaan')->where('akun_id', $in['akun_id']);
            $old = $q->lockForUpdate()->first();
            $data = [...$in, 'akun_kode' => $account['kode'], 'akun_nama' => $account['nama']];
            if ($old) {
                $q->update([...$data, 'updated_by' => $oleh, 'updated_at' => now()]);
                $id = $old->id;
            } else {
                $record = [...KonteksRkap::kolom($oleh), ...$data];
                abort_if(DB::table('mekari_pemetaan')->insertOrIgnore($record) !== 1, 409);
                $id = $record['id'];
            }
            AuditLog::append('mekari_pemetaan', $id, $old ? 'ubah' : 'tambah', $old ? (array) $old : null, $data, $oleh, $r->ip());

            return ApiResponse::success($data);
        });
    }
}
