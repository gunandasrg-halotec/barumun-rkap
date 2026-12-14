<?php

use App\Http\Controllers\PemetaanController;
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

// API-33..35, SRS-38 — Pemetaan Sub-kategori PDO pada versi Berlaku (FR-PDO-06, K-39).
Route::get('/pemetaan/draf', [PemetaanController::class, 'draf']);
Route::put('/pemetaan/draf', [PemetaanController::class, 'simpanDraf']);
Route::get('/pemetaan', [PemetaanController::class, 'index']);
Route::get('/pemetaan/baris/{id}/dampak', [PemetaanController::class, 'dampak'])->whereUuid('id');
Route::put('/pemetaan/baris/{id}', [PemetaanController::class, 'pindahkan'])->whereUuid('id');
