<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// ENT-03..08, ENT-28, SRS-09..11.
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('rkap_versi', function (Blueprint $t): void {
            $this->identitas($t);
            $t->foreignUuid('tahun_anggaran_id')->constrained('tahun_anggaran');
            $t->string('kode');
            $t->string('status');
            $t->text('alasan_revisi')->nullable();
            $t->uuid('diajukan_oleh')->nullable();
            $t->timestampTz('diajukan_pada')->nullable();
            $t->timestampTz('disahkan_pada')->nullable();
            $t->uuid('induk_versi_id')->nullable();
            $t->unique(['tahun_anggaran_id', 'kode']);
        });
        Schema::create('rkap_unit', function (Blueprint $t): void {
            $this->identitas($t);
            $t->foreignUuid('rkap_versi_id')->constrained('rkap_versi')->cascadeOnDelete();
            $t->uuid('unit_ref')->nullable();
            $t->string('unit_kode');
            $t->string('kebun_kode');
            $t->string('jenis');
            $t->string('status_siap')->default('belum');
            $t->jsonb('hasil_validasi')->nullable();
            $t->unique(['rkap_versi_id', 'unit_kode']);
        });
        Schema::create('pusat_biaya', function (Blueprint $t): void {
            $this->identitas($t);
            $t->foreignUuid('rkap_unit_id')->constrained('rkap_unit')->cascadeOnDelete();
            $t->string('kode');
            $t->string('nama');
            $t->string('fase')->nullable();
            $t->string('basis')->nullable();
            $t->decimal('nilai_basis', 20, 6)->nullable();
            $t->unique(['rkap_unit_id', 'kode']);
        });
        Schema::create('kelompok_kegiatan', function (Blueprint $t): void {
            $this->identitas($t);
            $t->foreignUuid('pusat_biaya_id')->constrained('pusat_biaya')->cascadeOnDelete();
            $t->integer('no')->default(1);
            $t->string('nama');
            $t->integer('urutan')->default(1);
            $t->string('templat_kelompok_kode')->nullable();
        });
        Schema::create('baris_rincian', function (Blueprint $t): void {
            $this->identitas($t);
            $t->foreignUuid('kelompok_id')->constrained('kelompok_kegiatan')->cascadeOnDelete();
            $t->string('jenis')->default('hitung');
            $t->string('uraian');
            $t->foreignUuid('kegiatan_id')->nullable()->constrained('kegiatan');
            $t->foreignUuid('bahan_id')->nullable()->constrained('bahan');
            $t->string('satuan_kode')->nullable();
            foreach (['volume', 'dosis', 'konversi', 'rotasi', 'tarif', 'faktor_alokasi'] as $col) {
                $t->decimal($col, 20, 6)->nullable();
            }
            $t->string('sumber_volume')->default('manual');
            $t->boolean('tarif_ditimpa')->default(false);
            $t->text('alasan_tarif')->nullable();
            $t->decimal('total', 20, 2);
            $t->string('metode_fasing');
            $t->jsonb('bulan_tertentu')->nullable();
            $t->uuid('subkategori_ref')->nullable();
            $t->string('subkategori_nama')->nullable();
            $t->uuid('induk_upah_id')->nullable();
            $t->uuid('impor_baris_id')->nullable();
            $t->string('sumber')->default('layar');
        });
        Schema::create('baris_bulan', function (Blueprint $t): void {
            $this->identitas($t);
            $t->foreignUuid('baris_id')->constrained('baris_rincian')->cascadeOnDelete();
            $t->unsignedSmallInteger('bulan');
            $t->bigInteger('nilai');
            $t->unique(['baris_id', 'bulan']);
        });
        Schema::create('komentar', function (Blueprint $t): void {
            $this->identitas($t);
            $t->string('objek_jenis');
            $t->uuid('objek_id');
            $t->text('isi');
            $t->uuid('oleh');
            $t->timestampTz('pada');
            $t->boolean('selesai')->default(false);
            $t->index(['objek_jenis', 'objek_id']);
        });
        Schema::table('rkap_versi', function (Blueprint $t): void {
            $t->foreign('induk_versi_id')->references('id')->on('rkap_versi');
        });
        Schema::table('baris_rincian', function (Blueprint $t): void {
            $t->foreign('induk_upah_id')->references('id')->on('baris_rincian');
        });
    }

    private function identitas(Blueprint $t): void
    {
        $t->uuid('id')->primary();
        $t->timestampsTz();
        $t->uuid('created_by')->nullable();
        $t->uuid('updated_by')->nullable();
    }

    public function down(): void
    {
        foreach (['komentar', 'baris_bulan', 'baris_rincian', 'kelompok_kegiatan', 'pusat_biaya', 'rkap_unit', 'rkap_versi'] as $tabel) {
            Schema::dropIfExists($tabel);
        }
    }
};
