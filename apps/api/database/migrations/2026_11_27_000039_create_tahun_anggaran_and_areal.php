<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// ENT-01, ENT-15/16, FR-DAT-03
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('tahun_anggaran', function (Blueprint $table): void {
            $this->identitas($table);
            $table->unsignedSmallInteger('tahun')->unique();
            $table->string('status');
            $table->timestampTz('dibuka_pada');
        });
        Schema::create('areal_statemen', function (Blueprint $table): void {
            $this->identitas($table);
            $table->foreignUuid('tahun_anggaran_id')->constrained('tahun_anggaran');
            $table->uuid('unit_ref');
            $table->string('blok_ref');
            $table->string('blok_kode');
            $table->string('fase');
            $table->decimal('luas_ha', 20, 6);
            $table->unsignedBigInteger('pokok');
            $table->timestampTz('snapshot_pada');
            $table->unique(['tahun_anggaran_id', 'unit_ref', 'blok_ref']);
        });
        Schema::create('luas_non_tanaman', function (Blueprint $table): void {
            $this->identitas($table);
            $table->foreignUuid('tahun_anggaran_id')->constrained('tahun_anggaran');
            $table->uuid('unit_ref');
            $table->string('jenis');
            $table->decimal('luas_ha', 20, 6);
            $table->unique(['tahun_anggaran_id', 'unit_ref', 'jenis']);
        });
    }

    private function identitas(Blueprint $table): void
    {
        $table->uuid('id')->primary();
        $table->timestampsTz();
        $table->uuid('created_by')->nullable();
        $table->uuid('updated_by')->nullable();
    }

    public function down(): void
    {
        Schema::dropIfExists('luas_non_tanaman');
        Schema::dropIfExists('areal_statemen');
        Schema::dropIfExists('tahun_anggaran');
    }
};
