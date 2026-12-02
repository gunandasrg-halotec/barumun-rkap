<?php

use App\Http\Controllers\BiayaUmumController;
use App\Http\Controllers\ProduksiRkbController;
use App\Http\Controllers\ProyekWbdController;
use Illuminate\Support\Facades\Route;

// API-25..29
Route::prefix('versi/{versi}/unit/{unit}')->group(function (): void {
    Route::get('biaya-umum', [BiayaUmumController::class, 'baca']);
    Route::put('biaya-umum', [BiayaUmumController::class, 'simpan']);
    Route::get('produksi', [ProduksiRkbController::class, 'produksi']);
    Route::put('produksi', [ProduksiRkbController::class, 'simpanProduksi']);
    Route::get('rkb', [ProduksiRkbController::class, 'rkb']);
    Route::put('rkb', [ProduksiRkbController::class, 'simpanRkb']);
});
Route::post('versi/{versi}/proyek', [ProyekWbdController::class, 'buat'])->whereUuid('versi');
Route::get('proyek/{id}/wbd', [ProyekWbdController::class, 'baca'])->whereUuid('id');
Route::put('proyek/{id}/wbd', [ProyekWbdController::class, 'simpan'])->whereUuid('id');
