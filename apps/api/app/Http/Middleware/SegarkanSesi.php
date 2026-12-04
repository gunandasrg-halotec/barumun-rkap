<?php

namespace App\Http\Middleware;

use App\Auth\Otentikasi;
use App\Auth\Peran;
use App\Http\ApiResponse;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\PersonalAccessToken;
use Symfony\Component\HttpFoundation\Response;

// SRS-05/06, JOB-03
final class SegarkanSesi
{
    public function __construct(private readonly Otentikasi $auth) {}

    public function handle(Request $request, Closure $next): Response
    {
        $sesi = $request->user();
        $token = $sesi->currentAccessToken();
        $lokal = $token instanceof PersonalAccessToken && $token->name === 'RKAP lokal'
            && $sesi->peran === 'ADMIN' && DB::table('admin_lokal')->where('id', $sesi->pdo_user_id)->exists();
        if (! $token instanceof PersonalAccessToken || (! $lokal && $token->name !== Otentikasi::namaToken())
            || (! Otentikasi::fakeAktif() && config('rkap_auth.driver') !== 'pdo')) {
            return ApiResponse::error('ERR-HTTP-401', 'Token RKAP diperlukan.', 401);
        }

        if ($sesi->cakupanBasi() && ! $this->auth->segarkan($sesi)) {
            $token->delete();

            return ApiResponse::error('ERR-HTTP-401', 'Peran dan cakupan unit perlu diperbarui. Silakan masuk kembali.', 401);
        }

        if (Peran::tryFrom($sesi->peran) === null) {
            $token->delete();

            return ApiResponse::error('ERR-AUTH-02', 'Peran PDO tidak memiliki akses RKAP.', 403);
        }

        // Jangan perbarui tanda kedaluwarsa jika token telah dicabut oleh proses lain.
        if ($sesi->tokens()->whereKey($token->getKey())->update(['expires_at' => now()->addHours(8)]) !== 1) {
            return ApiResponse::error('ERR-HTTP-401', 'Token RKAP tidak berlaku.', 401);
        }

        return $next($request);
    }
}
