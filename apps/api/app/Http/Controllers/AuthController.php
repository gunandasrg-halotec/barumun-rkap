<?php

namespace App\Http\Controllers;

use App\Auth\Otentikasi;
use App\Http\ApiResponse;
use App\Http\Requests\LoginRequest;
use App\Models\PenggunaSesi;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

// API-01..03
final class AuthController
{
    public function login(LoginRequest $request, Otentikasi $auth): JsonResponse
    {
        [$sesi, $token] = $auth->login($request->validated('email'), $request->validated('password'));

        return ApiResponse::success(['token' => $token, ...$this->profil($sesi)])->header('Cache-Control', 'no-store');
    }

    public function logout(Request $request): JsonResponse
    {
        $request->user()->currentAccessToken()->delete();

        return ApiResponse::success(null, 'Sesi diakhiri.');
    }

    public function me(Request $request): JsonResponse
    {
        return ApiResponse::success($this->profil($request->user()));
    }

    private function profil(PenggunaSesi $sesi): array
    {
        return [
            'pengguna' => ['id' => $sesi->pdo_user_id, 'nama' => $sesi->nama, 'email' => $sesi->email],
            'peran' => $sesi->peran,
            'unit' => $sesi->unit_refs,
        ];
    }
}
