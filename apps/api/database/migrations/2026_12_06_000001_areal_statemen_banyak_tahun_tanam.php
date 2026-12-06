<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * ENT-15, FR-DAT-03 — satu blok boleh memuat beberapa tahun tanam.
 *
 * Umumnya satu blok satu tahun tanam, tetapi ada blok yang berisi beberapa generasi tanaman
 * sekaligus (Binanga I A: 1998, 2009, 2023, dan sisipan 2025). Sebelumnya `areal_statemen`
 * menyimpan satu baris per blok sehingga komposisi itu harus diratakan menjadi satu fase, dan
 * luas TBM di dalam blok TM ikut terhitung sebagai TM.
 *
 * Kuncinya kini (tahun anggaran, unit, blok, tahun tanam). Baris lama diberi tahun tanam dari
 * cuplikan Panen bila ada; bila tidak, 0 sebagai penanda "belum dirinci" supaya tidak ada baris
 * yang hilang dan penyusun dapat melengkapinya di layar Areal.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('areal_statemen', function (Blueprint $table): void {
            $table->unsignedSmallInteger('tahun_tanam')->default(0);
            $table->dropUnique(['tahun_anggaran_id', 'unit_ref', 'blok_ref']);
        });
        Schema::table('areal_statemen', function (Blueprint $table): void {
            $table->unique(['tahun_anggaran_id', 'unit_ref', 'blok_ref', 'tahun_tanam']);
        });
        DB::table('areal_statemen')->whereNull('tahun_tanam')->update(['tahun_tanam' => 0]);
    }

    public function down(): void
    {
        Schema::table('areal_statemen', function (Blueprint $table): void {
            $table->dropUnique(['tahun_anggaran_id', 'unit_ref', 'blok_ref', 'tahun_tanam']);
            $table->dropColumn('tahun_tanam');
        });
        Schema::table('areal_statemen', function (Blueprint $table): void {
            $table->unique(['tahun_anggaran_id', 'unit_ref', 'blok_ref']);
        });
    }
};
