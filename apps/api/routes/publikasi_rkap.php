<?php

use App\Http\Controllers\PublikasiRkapController;
use App\Http\Middleware\TokenLayananRkap;
use Illuminate\Support\Facades\Route;

// SRS-22, RKT-01..04.
Route::prefix('internal')->middleware(TokenLayananRkap::class)->group(function (): void {
    Route::get('/pagu', [PublikasiRkapController::class, 'pagu']);
    Route::get('/target-produksi', [PublikasiRkapController::class, 'produksi']);
    Route::get('/wbd', [PublikasiRkapController::class, 'wbd']);
    Route::get('/versi', [PublikasiRkapController::class, 'versi']);
});
