<?php

use App\Http\Controllers\ImporExcelController;
use Illuminate\Support\Facades\Route;

// API-40..47 (45: riwayat, 46: unduh, 47: batal), FR-IMP-06/07
Route::get('/templat/{jenis}', [ImporExcelController::class, 'templat']);
Route::post('/versi/{versi}/unit/{unit}/impor', [ImporExcelController::class, 'unggah']);
Route::get('/versi/{versi}/unit/{unit}/impor', [ImporExcelController::class, 'riwayat']);
Route::whereUuid('batch')->prefix('/impor/{batch}')->group(function (): void {
    Route::get('/', [ImporExcelController::class, 'pratinjau']);
    Route::get('/unduh', [ImporExcelController::class, 'unduh'])->name('rk.impor.unduh')->middleware('signed:relative');
    Route::post('/konfirmasi', [ImporExcelController::class, 'konfirmasi']);
    Route::post('/simpan', [ImporExcelController::class, 'simpan']);
    Route::delete('/', [ImporExcelController::class, 'batalkan']);
});
