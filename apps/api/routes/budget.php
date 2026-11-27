<?php

use App\Http\Controllers\PenyusunanRkapController;
use Illuminate\Support\Facades\Route;

// API-20..24, API-30/31
Route::post('/tahun', [PenyusunanRkapController::class, 'buka']);
Route::get('/versi/{versi}/unit', [PenyusunanRkapController::class, 'daftar']);
Route::get('/versi/{versi}/unit/{unit}/pohon', [PenyusunanRkapController::class, 'pohon']);
Route::get('/baris/{id}', [PenyusunanRkapController::class, 'baris'])->whereUuid('id');
Route::post('/kelompok/{id}/baris', [PenyusunanRkapController::class, 'buatBaris'])->whereUuid('id');
Route::put('/baris/{id}', [PenyusunanRkapController::class, 'ubahBaris'])->whereUuid('id');
Route::delete('/baris/{id}', [PenyusunanRkapController::class, 'hapusBaris'])->whereUuid('id');
Route::get('/versi/{versi}/unit/{unit}/validasi', [PenyusunanRkapController::class, 'validasi']);
Route::get('/komentar', [PenyusunanRkapController::class, 'komentar']);
Route::post('/komentar', [PenyusunanRkapController::class, 'komentar']);
