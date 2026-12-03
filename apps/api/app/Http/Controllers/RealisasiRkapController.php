<?php

namespace App\Http\Controllers;

use App\Http\ApiResponse;
use App\Services\RealisasiRkap;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

// SRS-30, BR-PND-02: pengecualian buka ulang hanya untuk Manajer Keuangan dan diaudit.
final class RealisasiRkapController
{
    // API-69
    public function tutup(Request $request, RealisasiRkap $realisasi): JsonResponse
    {
        abort_unless($request->user()->peran === 'MANAJER_KEUANGAN', 403);
        $data = $request->validate(['tahun' => 'required|integer|between:1900,9999', 'bulan' => 'required|integer|between:1,12']);
        $realisasi->tutup((int) $data['tahun'], (int) $data['bulan'], $request->user()->pdo_user_id, $request->ip());

        return ApiResponse::success([...$data, 'final' => true]);
    }

    public function bukaUlang(Request $request, RealisasiRkap $realisasi): JsonResponse
    {
        abort_unless($request->user()->peran === 'MANAJER_KEUANGAN', 403);
        $data = $request->validate(['tahun' => 'required|integer|between:1900,9999', 'bulan' => 'required|integer|between:1,12',
            'alasan' => 'required|string|max:1000']);

        return ApiResponse::success($realisasi->bukaUlang((int) $data['tahun'], (int) $data['bulan'],
            $data['alasan'], $request->user()->pdo_user_id, $request->ip()));
    }
}
