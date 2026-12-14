<?php

use App\Http\Controllers\ArealKalenderController;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\DataTahunanController;
use App\Http\Controllers\IntegrasiController;
use App\Http\Controllers\MasterDasarController;
use App\Http\Controllers\MekariController;
use App\Http\Controllers\PengaturanController;
use App\Http\Controllers\PenggunaRkapController;
use App\Http\Controllers\ReferensiController;
use App\Http\Controllers\RevisiRkapController;
use App\Http\Middleware\SegarkanSesi;
use Illuminate\Support\Facades\Route;

// API-01, SRS-05, SRS-35
Route::post('/auth/login', [AuthController::class, 'login'])->middleware('throttle:5,1');

// API-02..06, SRS-06/07
Route::middleware(['auth:sanctum', SegarkanSesi::class])->group(function (): void {
    Route::post('/auth/logout', [AuthController::class, 'logout']);
    Route::get('/me', [AuthController::class, 'me']);
    Route::get('/tahun', [ReferensiController::class, 'tahun']);
    Route::get('/referensi/unit', [ReferensiController::class, 'unit']);
    Route::get('/referensi/subkategori', [ReferensiController::class, 'subkategori']);
    Route::get('/integrasi/status', [IntegrasiController::class, 'status'])->can('lihat-status-integrasi');

    // API-10..16
    Route::prefix('/tahun/{tahun}')->whereNumber('tahun')->group(function (): void {
        Route::get('/areal', [ArealKalenderController::class, 'areal']);
        Route::put('/areal/{unit}', [ArealKalenderController::class, 'simpan'])->whereUuid('unit');
        Route::post('/areal/{unit}/salin-dari/{tahunLalu}', [ArealKalenderController::class, 'salin'])
            ->whereUuid('unit')->whereNumber('tahunLalu');
        Route::get('/kalender', [ArealKalenderController::class, 'kalender']);
        Route::get('/harga', [DataTahunanController::class, 'harga']);
        Route::put('/harga', [DataTahunanController::class, 'simpanHarga']);
        Route::get('/norma', [DataTahunanController::class, 'norma']);
        Route::put('/norma', [DataTahunanController::class, 'simpanNorma']);
        Route::get('/asumsi', [DataTahunanController::class, 'asumsi']);
        Route::put('/asumsi', [DataTahunanController::class, 'simpanAsumsi']);
    });
    foreach (['kegiatan', 'bahan', 'satuan'] as $master) {
        Route::get('/'.$master, [MasterDasarController::class, 'index'])->defaults('master', $master);
        Route::post('/'.$master, [MasterDasarController::class, 'store'])->defaults('master', $master);
        Route::put('/'.$master.'/{id}', [MasterDasarController::class, 'update'])->whereUuid('id')->defaults('master', $master);
        Route::delete('/'.$master.'/{id}', [MasterDasarController::class, 'destroy'])->whereUuid('id')->defaults('master', $master);
    }
    Route::get('/pengaturan', [PengaturanController::class, 'index']);
    Route::put('/pengaturan/{kunci}', [PengaturanController::class, 'simpan']);
    // Peran tambahan RKAP (Staff Agronomi), dikelola Admin RKAP.
    Route::get('/pengguna-rkap', [PenggunaRkapController::class, 'index']);
    Route::put('/pengguna-rkap', [PenggunaRkapController::class, 'simpan']);
    Route::delete('/pengguna-rkap/{id}', [PenggunaRkapController::class, 'hapus'])->whereUuid('id');
    Route::get('/mekari/pemetaan', [MekariController::class, 'baca']);
    Route::put('/mekari/pemetaan', [MekariController::class, 'simpan']);
    require __DIR__.'/budget.php';
    require __DIR__.'/modul_anggaran.php';
    require __DIR__.'/impor.php';
    require __DIR__.'/persetujuan.php';
    require __DIR__.'/laporan.php';
    require __DIR__.'/ekspor.php';
    require __DIR__.'/realisasi.php';
    Route::post('/versi/{versi}/revisi', [RevisiRkapController::class, 'buat']);
    Route::get('/versi/{a}/banding/{b}', [RevisiRkapController::class, 'banding']);
});

require __DIR__.'/publikasi_rkap.php';
