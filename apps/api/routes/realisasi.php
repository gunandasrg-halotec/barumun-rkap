<?php

use App\Http\Controllers\RealisasiRkapController;
use Illuminate\Support\Facades\Route;

// SRS-30.
Route::post('/laporan/realisasi/buka-ulang', [RealisasiRkapController::class, 'bukaUlang']);
Route::post('/laporan/realisasi/tutup', [RealisasiRkapController::class, 'tutup']);
