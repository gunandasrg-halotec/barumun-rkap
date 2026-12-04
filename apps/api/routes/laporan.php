<?php

use App\Http\Controllers\LaporanRkapController;
use Illuminate\Support\Facades\Route;

Route::prefix('laporan')->controller(LaporanRkapController::class)->group(function (): void {
    Route::get('/dasbor', 'dasbor');
    Route::get('/serapan', 'serapan');
    Route::get('/produksi', 'produksi');
    Route::get('/arus-kas', 'arusKas');
    Route::get('/konsolidasi', 'konsolidasi');
    // API-70, FR-LAP-08
    Route::get('/anggaran-tahunan', 'anggaranTahunan');
});
