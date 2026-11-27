<?php

use App\Http\Controllers\EksporLaporanController;
use Illuminate\Support\Facades\Route;

// API-65, JOB-04.
Route::post('/ekspor', [EksporLaporanController::class, 'buat'])->middleware('throttle:12,1');
Route::get('/ekspor/{id}', [EksporLaporanController::class, 'status'])->whereUuid('id');
Route::get('/ekspor/{id}/unduh', [EksporLaporanController::class, 'unduh'])->whereUuid('id')->name('rk.ekspor.unduh')
    ->middleware('signed:relative');
