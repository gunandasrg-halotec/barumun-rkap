<?php

namespace App\Http\Controllers;

use App\Http\ApiResponse;
use App\Services\PaguRkap;
use App\Services\PublikasiRkap;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

// RKT-01..04.
final class PublikasiRkapController
{
    public function pagu(Request $request, PaguRkap $pagu): JsonResponse
    {
        $d = $request->validate([
            'unit' => 'required|string|max:64',
            'year' => 'required|integer|between:1900,9999',
            'month' => 'sometimes|integer|between:1,12',
            'subcategories' => 'sometimes|list|max:300',
            'subcategories.*' => 'uuid|distinct',
        ]);

        return ApiResponse::success($pagu->baca($d['unit'], $d['year'], $d['month'] ?? 12,
            isset($d['subcategories']) ? array_map('strtolower', $d['subcategories']) : null));
    }

    public function produksi(Request $request, PublikasiRkap $publikasi): JsonResponse
    {
        $d = $request->validate(['unit' => 'required|string|max:64', 'year' => 'required|integer|between:1900,9999']);

        return ApiResponse::success($publikasi->produksi($d['unit'], $d['year']));
    }

    public function wbd(Request $request, PublikasiRkap $publikasi): JsonResponse
    {
        $d = $request->validate(['project' => 'required|string|max:255', 'version' => 'sometimes|required|string|max:64']);

        return ApiResponse::success($publikasi->wbd($d['project'], $d['version'] ?? null));
    }

    public function versi(Request $request, PublikasiRkap $publikasi): JsonResponse
    {
        $d = $request->validate(['year' => 'required|integer|between:1900,9999']);

        return ApiResponse::success($publikasi->daftar($d['year']));
    }
}
