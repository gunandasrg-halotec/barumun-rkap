<?php

use App\Http\Controllers\PersetujuanRkapController;
use Illuminate\Support\Facades\Route;

// API-50..53.
// API-32
Route::get('/versi', [PersetujuanRkapController::class, 'daftar']);
Route::prefix('/versi/{versi}')->group(function (): void {
    Route::post('/ajukan', [PersetujuanRkapController::class, 'ajukan']);
    Route::post('/setujui', [PersetujuanRkapController::class, 'setujui']);
    Route::post('/tolak', [PersetujuanRkapController::class, 'tolak']);
    Route::get('/riwayat', [PersetujuanRkapController::class, 'riwayat']);
});
