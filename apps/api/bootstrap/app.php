<?php

use App\Domain\Hitung\GalatHitung;
use App\Http\ApiResponse;
use App\Http\Middleware\KeamananTransport;
use App\Integrasi\GalatMcp;
use App\Jobs\KirimNotifikasiPersetujuan;
use App\Services\RealisasiRkap;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Middleware\TrustProxies;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        api: __DIR__.'/../routes/api.php',
        apiPrefix: 'api/v1',
        health: '/up',
    )
    ->withSchedule(function (Schedule $schedule): void {
        // JOB-02/03
        $schedule->command('rkap:sinkron-referensi')->hourly();
        $schedule->command('rkap:segarkan-sesi')->hourly();
        // JOB-05
        $schedule->call(KirimNotifikasiPersetujuan::ulangi(...))->name('rkap:ulang-notifikasi')->everyFiveMinutes()->withoutOverlapping();
        // JOB-06
        $schedule->call(fn () => app(RealisasiRkap::class)->segarkan())->name('rkap:tarik-realisasi')->hourly()->withoutOverlapping();
    })
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->replace(TrustProxies::class, KeamananTransport::class);

        // Aplikasi ini hanya API; tidak ada halaman login untuk dituju. Bawaan
        // Laravel mengarahkan tamu ke `route('login')`, dan karena rute itu tidak
        // ada, lemparan 401-nya sendiri meledak jadi RouteNotFoundException → 500.
        //
        // Selama ini tidak terlihat karena peramban mengirim
        // `Accept: application/json`, dan Authenticate melewati pengalihan untuk
        // permintaan JSON. Yang kena adalah permintaan tanpa Accept — pemantau,
        // curl, integrasi: 500 palsu, plus jejak galat penuh di log tiap kali.
        //
        // Dengan null, Authenticate melempar AuthenticationException apa pun
        // Accept-nya, lalu diterjemahkan jadi ERR-HTTP-401 oleh withExceptions.
        $middleware->redirectGuestsTo(null);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        // SRS-02: hanya API memakai amplop galat RKAP, tanpa detail internal.
        $exceptions->render(function (Throwable $exception, Request $request) {
            if (! $request->is('api', 'api/*')) {
                return null;
            }

            if ($exception instanceof ValidationException) {
                return ApiResponse::error('ERR-HTTP-422', 'Data tidak valid.', 422, $exception->errors());
            }

            if ($exception instanceof GalatMcp) {
                return ApiResponse::error($exception->http === 502 ? 'ERR-MCP-02' : 'ERR-MCP-01', $exception->getMessage(), $exception->http);
            }
            if ($exception instanceof GalatHitung) {
                return ApiResponse::error($exception->kode, $exception->getMessage(), 422);
            }

            $status = match (true) {
                $exception instanceof HttpExceptionInterface => $exception->getStatusCode(),
                $exception instanceof AuthenticationException => 401,
                default => 500,
            };
            $headers = $exception instanceof HttpExceptionInterface ? $exception->getHeaders() : [];
            $message = match ($status) {
                400 => 'Permintaan tidak valid.',
                401 => 'Autentikasi diperlukan.',
                403 => 'Akses ditolak.',
                404 => 'Halaman API tidak ditemukan.',
                405 => 'Metode permintaan tidak diizinkan.',
                429 => 'Terlalu banyak permintaan.',
                default => $status >= 500 ? 'Terjadi galat pada server.' : 'Permintaan tidak dapat diproses.',
            };

            // SRS §12: ERR-HTTP-<status> untuk galat tanpa kode domain.
            return ApiResponse::error('ERR-HTTP-'.$status, $message, $status, headers: $headers);
        });
    })->create();
