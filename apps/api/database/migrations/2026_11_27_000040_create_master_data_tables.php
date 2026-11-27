<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

// ENT-09..14, API-12..14/16
return new class extends Migration
{
    public function up(): void
    {
        $dasar = function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->timestampsTz();
            $table->uuid('created_by');
            $table->uuid('updated_by');
        };

        Schema::create('satuan', function (Blueprint $table) use ($dasar): void {
            $dasar($table);
            $table->string('kode', 40)->unique();
            $table->string('nama', 120);
            $table->jsonb('sinonim');
        });
        Schema::create('kegiatan', function (Blueprint $table) use ($dasar): void {
            $dasar($table);
            $table->string('kode', 40)->unique();
            $table->string('nama', 120);
            $table->string('pusat_biaya_kode', 10);
            $table->string('satuan_basis', 40);
            $table->foreign('satuan_basis')->references('kode')->on('satuan')->cascadeOnUpdate()->restrictOnDelete();
            $table->uuid('subkategori_ref_default')->nullable();
            $table->string('subkategori_nama')->nullable();
            $table->boolean('ref_tidak_ditemukan')->default(false);
            $table->boolean('aktif')->default(true);
        });
        Schema::create('bahan', function (Blueprint $table) use ($dasar): void {
            $dasar($table);
            $table->string('kode', 40)->unique();
            $table->string('nama', 120);
            $table->string('jenis', 80);
            $table->string('satuan_kode', 40);
            $table->foreign('satuan_kode')->references('kode')->on('satuan')->cascadeOnUpdate()->restrictOnDelete();
            $table->decimal('isi_kemasan', 20, 6)->nullable();
            $table->uuid('subkategori_ref_default')->nullable();
            $table->string('subkategori_nama')->nullable();
            $table->boolean('ref_tidak_ditemukan')->default(false);
            $table->jsonb('sinonim');
        });

        $tahun = function (Blueprint $table) use ($dasar): void {
            $dasar($table);
            $table->foreignUuid('tahun_anggaran_id')->constrained('tahun_anggaran')->restrictOnDelete();
        };
        Schema::create('harga_satuan', function (Blueprint $table) use ($tahun): void {
            $tahun($table);
            $table->uuid('kebun_ref');
            $table->string('kebun_kode', 40);
            $table->boolean('ref_tidak_ditemukan')->default(false);
            $table->foreignUuid('bahan_id')->constrained('bahan')->restrictOnDelete();
            $table->string('satuan_kode', 40);
            $table->foreign('satuan_kode')->references('kode')->on('satuan')->cascadeOnUpdate()->restrictOnDelete();
            $table->decimal('harga', 20, 6);
            $table->string('sumber', 20);
            $table->text('catatan')->nullable();
            $table->unique(['tahun_anggaran_id', 'kebun_ref', 'bahan_id']);
        });
        Schema::create('norma_dosis', function (Blueprint $table) use ($tahun): void {
            $tahun($table);
            $table->uuid('unit_ref');
            $table->string('unit_kode', 40);
            $table->string('blok_ref')->nullable();
            $table->string('blok_kode')->nullable();
            $table->boolean('ref_tidak_ditemukan')->default(false);
            $table->foreignUuid('bahan_id')->nullable()->constrained('bahan')->restrictOnDelete();
            $table->foreignUuid('kegiatan_id')->nullable()->constrained('kegiatan')->restrictOnDelete();
            $table->unsignedSmallInteger('semester');
            $table->decimal('dosis', 20, 6);
            $table->string('satuan', 40);
            $table->string('sumber', 20);
            $table->index(['tahun_anggaran_id', 'unit_ref']);
        });
        Schema::create('asumsi_tahunan', function (Blueprint $table) use ($tahun): void {
            $tahun($table);
            $table->string('kunci', 40);
            $table->uuid('kebun_ref')->nullable();
            $table->string('kebun_kode', 40)->nullable();
            $table->boolean('ref_tidak_ditemukan')->default(false);
            $table->decimal('nilai', 20, 6);
            $table->string('satuan', 40);
        });

        DB::statement('ALTER TABLE norma_dosis ADD CONSTRAINT norma_satu_objek CHECK ((bahan_id IS NULL) <> (kegiatan_id IS NULL))');
        DB::statement('ALTER TABLE norma_dosis ADD CONSTRAINT norma_unik UNIQUE NULLS NOT DISTINCT (tahun_anggaran_id, unit_ref, blok_ref, bahan_id, kegiatan_id, semester)');
        DB::statement('ALTER TABLE asumsi_tahunan ADD CONSTRAINT asumsi_unik UNIQUE NULLS NOT DISTINCT (tahun_anggaran_id, kunci, kebun_ref)');
    }

    public function down(): void
    {
        foreach (['asumsi_tahunan', 'norma_dosis', 'harga_satuan', 'bahan', 'kegiatan', 'satuan'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
