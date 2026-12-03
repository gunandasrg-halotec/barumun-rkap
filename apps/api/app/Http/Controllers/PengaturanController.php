<?php

namespace App\Http\Controllers;

use App\Http\ApiResponse;
use App\Otorisasi\AksesRkap;
use App\Services\PenyimpananDataDasar;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

// ENT-33, SRS-34.
final class PengaturanController
{
    public function index(Request $request): JsonResponse
    {
        abort_unless(AksesRkap::boleh($request->user(), 'pengaturan'), 403);

        return ApiResponse::success(DB::table('pengaturan')->pluck('nilai', 'kunci'));
    }

    public function simpan(Request $request, string $kunci, PenyimpananDataDasar $storage): JsonResponse
    {
        abort_unless(AksesRkap::boleh($request->user(), 'pengaturan'), 403);
        $aturan = match ($kunci) {
            'kewajaran_ambang_persen' => 'required|numeric|decimal:0,6|min:0|max:999999999',
            'rpl_sumber_realisasi' => 'required|string|in:pmo,pdo',
            default => abort(404),
        };
        $input = $request->validate(['nilai' => $aturan]);

        return ApiResponse::success($storage->simpan('pengaturan', DB::table('pengaturan')->where('kunci', $kunci),
            ['nilai' => (string) $input['nilai']], $request, true));
    }
}
