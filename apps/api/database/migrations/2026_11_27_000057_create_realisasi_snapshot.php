<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

// ENT-30, SRS-30, JOB-06.
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('realisasi_snapshot', function (Blueprint $t): void {
            $t->uuid('id')->primary();
            $t->uuid('unit_ref');
            $t->unsignedSmallInteger('tahun');
            $t->unsignedSmallInteger('bulan');
            $t->string('jenis');
            $t->uuid('subkategori_ref')->nullable();
            $t->bigInteger('nilai');
            $t->string('sumber_tool');
            $t->timestampTz('diambil_pada');
            $t->boolean('final')->default(false);
            $t->timestampsTz();
            $t->uuid('created_by')->nullable();
            $t->uuid('updated_by')->nullable();
            $t->index(['tahun', 'bulan', 'unit_ref', 'jenis']);
        });
        DB::statement('CREATE UNIQUE INDEX realisasi_snapshot_kunci ON realisasi_snapshot (unit_ref, tahun, bulan, jenis, subkategori_ref) NULLS NOT DISTINCT');

        // Periode kosong tetap bisa ditutup; tanpa penanda ini data terlambat akan masuk setelah penutupan.
        Schema::create('realisasi_periode', function (Blueprint $t): void {
            $t->uuid('id')->primary();
            $t->unsignedSmallInteger('tahun');
            $t->unsignedSmallInteger('bulan');
            $t->timestampTz('ditutup_pada')->nullable();
            $t->timestampTz('dibuka_ulang_pada')->nullable();
            $t->timestampsTz();
            $t->uuid('created_by')->nullable();
            $t->uuid('updated_by')->nullable();
            $t->unique(['tahun', 'bulan']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('realisasi_periode');
        Schema::dropIfExists('realisasi_snapshot');
    }
};
