<?php

use App\Http\Controllers\AuthController;
use App\Http\Controllers\IntegrasiController;
use App\Http\Controllers\ReferensiController;
use App\Http\Middleware\SegarkanSesi;
use Illuminate\Support\Facades\Route;

// API-01, SRS-05, SRS-35
Route::post('/auth/login', [AuthController::class, 'login'])->middleware('throttle:5,1');

// API-02..06, SRS-06/07
Route::middleware(['auth:sanctum', SegarkanSesi::class])->group(function (): void {
    Route::post('/auth/logout', [AuthController::class, 'logout']);
    Route::get('/me', [AuthController::class, 'me']);
    Route::get('/referensi/unit', [ReferensiController::class, 'unit']);
    Route::get('/referensi/subkategori', [ReferensiController::class, 'subkategori']);
    Route::get('/integrasi/status', [IntegrasiController::class, 'status'])->can('lihat-status-integrasi');
});
