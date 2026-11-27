<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// ENT-29, CALC-08.
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('pagu', function (Blueprint $t): void {
            $t->uuid('id')->primary();
            $t->foreignUuid('rkap_versi_id')->constrained('rkap_versi')->cascadeOnDelete();
            $t->uuid('unit_ref');
            $t->string('unit_kode');
            $t->uuid('subkategori_ref');
            $t->string('subkategori_nama')->nullable();
            $t->unsignedSmallInteger('bulan');
            $t->bigInteger('nilai');
            $t->timestampsTz();
            $t->uuid('created_by');
            $t->uuid('updated_by');
            $t->unique(['rkap_versi_id', 'unit_ref', 'subkategori_ref', 'bulan'], 'pagu_per_bulan');
            $t->index(['rkap_versi_id', 'unit_kode']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('pagu');
    }
};
