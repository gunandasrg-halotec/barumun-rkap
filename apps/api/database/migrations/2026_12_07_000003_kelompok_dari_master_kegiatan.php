<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * S2-06, K-42, ENT-06 — kelompok kegiatan yang dibuat di layar menunjuk master kegiatan.
 *
 * `kegiatan_id` null untuk kelompok yang tidak berasal dari layar: kelompok bawaan pembukaan
 * tahun, kelompok templat biaya umum, dan kelompok hasil impor Excel. Unik per pusat biaya
 * bila terisi — Postgres mengizinkan banyak NULL pada indeks unik — sehingga satu kegiatan
 * master tidak dapat dipakai dua kali di pusat biaya yang sama (API-72).
 *
 * Kelompok lama tidak ditautkan ke master di sini; API-72 menyaring pilihannya juga menurut
 * nama kelompok yang sudah ada, supaya kegiatan hasil impor tidak ditawarkan dua kali.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('kelompok_kegiatan', function (Blueprint $t): void {
            $t->foreignUuid('kegiatan_id')->nullable()->constrained('kegiatan')->nullOnDelete();
            $t->unique(['pusat_biaya_id', 'kegiatan_id']);
        });
    }

    public function down(): void
    {
        Schema::table('kelompok_kegiatan', function (Blueprint $t): void {
            $t->dropUnique(['pusat_biaya_id', 'kegiatan_id']);
            $t->dropConstrainedForeignId('kegiatan_id');
        });
    }
};
