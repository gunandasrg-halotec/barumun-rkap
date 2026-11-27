<?php

namespace App\Http\Controllers;

use App\Http\ApiResponse;
use App\Integrasi\McpClient;
use App\Services\KonteksRkap;
use App\Services\PenyusunanRkap;
use App\Services\RincianRkap;
use App\Services\ValidasiRkap;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

// API-20..24, API-30/31
final class PenyusunanRkapController
{
    public function buka(Request $request, PenyusunanRkap $rkap, McpClient $mcp): JsonResponse
    {
        return ApiResponse::success($rkap->buka($request, $mcp), status: 201);
    }

    public function daftar(Request $request, string $versi, PenyusunanRkap $rkap): JsonResponse
    {
        return ApiResponse::success($rkap->daftar($request, $versi));
    }

    public function pohon(Request $request, string $versi, string $unit, PenyusunanRkap $rkap): JsonResponse
    {
        $request->validate(['bulan' => 'sometimes|integer|min:1|max:12']);

        return ApiResponse::success($rkap->pohon(KonteksRkap::unit($request, $versi, $unit)));
    }

    public function baris(Request $request, string $id, RincianRkap $rincian): JsonResponse
    {
        RincianRkap::konteks($request, $id, 'baris');

        return ApiResponse::success($rincian->detail($id));
    }

    public function buatBaris(Request $request, string $id, RincianRkap $rincian, McpClient $mcp): JsonResponse
    {
        return ApiResponse::success($rincian->simpan($request, $mcp, $id, true), status: 201);
    }

    public function ubahBaris(Request $request, string $id, RincianRkap $rincian, McpClient $mcp): JsonResponse
    {
        return ApiResponse::success($rincian->simpan($request, $mcp, $id, false));
    }

    public function hapusBaris(Request $request, string $id, RincianRkap $rincian): JsonResponse
    {
        $rincian->hapus($request, $id);

        return ApiResponse::success(null);
    }

    public function validasi(Request $request, string $versi, string $unit, ValidasiRkap $validasi): JsonResponse
    {
        return ApiResponse::success($validasi->periksa($request, $versi, $unit));
    }

    public function komentar(Request $request): JsonResponse
    {
        $tulis = $request->isMethod('POST');
        $data = $request->validate(['objek_jenis' => 'required|in:baris,kelompok,unit', 'objek_id' => 'required|uuid',
            'isi' => $tulis ? 'required|string|max:4000' : 'prohibited']);
        $jenis = $data['objek_jenis'];
        $id = $data['objek_id'];
        if ($jenis === 'unit') {
            $versi = DB::table('rkap_unit')->where('id', $id)->value('rkap_versi_id');
            abort_unless($versi, 404);
            $u = KonteksRkap::unit($request, $versi, $id);
        } else {
            $u = RincianRkap::konteks($request, $id, $jenis);
        }
        if ($tulis) {
            return DB::transaction(function () use ($request, $u, $data): JsonResponse {
                KonteksRkap::versi($request, $u->rkap_versi_id, true);
                $oleh = $request->user()->pdo_user_id;
                $row = [...KonteksRkap::kolom($oleh), ...$data, 'oleh' => $oleh, 'pada' => now(), 'selesai' => false];
                DB::table('komentar')->insert($row);

                return ApiResponse::success($row, status: 201);
            });
        }

        return ApiResponse::success(DB::table('komentar')->where('objek_jenis', $jenis)->where('objek_id', $id)->orderBy('pada')->get());
    }
}
