<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

// SRS-22: akun layanan MCP, bukan token sesi pengguna.
final class TokenLayananRkap
{
    public function handle(Request $request, Closure $next): Response
    {
        abort_if($request->headers->has('Origin'), 403);
        $token = config('layanan_rkap.token');
        abort_unless(is_string($token) && trim($token) !== '' && hash_equals($token, $request->bearerToken() ?? ''), 401);

        return $next($request);
    }
}
