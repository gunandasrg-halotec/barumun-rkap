<?php

namespace App\Http\Middleware;

use App\Http\ApiResponse;
use Closure;
use Illuminate\Http\Middleware\TrustProxies;
use Illuminate\Http\Request;

// SRS-35: hanya proxy yang ditetapkan boleh meneruskan IP dan skema.
final class KeamananTransport extends TrustProxies
{
    protected $headers = Request::HEADER_X_FORWARDED_FOR | Request::HEADER_X_FORWARDED_PROTO;

    protected function proxies(): array
    {
        return config('keamanan.proxy', []);
    }

    public function handle(Request $request, Closure $next)
    {
        return parent::handle($request, function (Request $request) use ($next) {
            if (! app()->environment('local', 'testing') && ! $request->isSecure()) {
                return ApiResponse::error('ERR-HTTP-403', 'Akses wajib melalui HTTPS.', 403);
            }

            return $next($request);
        });
    }
}
