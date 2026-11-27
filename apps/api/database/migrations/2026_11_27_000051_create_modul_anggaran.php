<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

// ENT-17..23, SRS-28
return new class extends Migration
{
    private function identitas(Blueprint $table): void
    {
        $table->uuid('id')->primary();
        $table->timestampsTz();
        $table->uuid('created_by')->nullable();
        $table->uuid('updated_by')->nullable();
    }

    public function up(): void
    {
        Schema::create('rkb', function (Blueprint $table): void {
            $this->identitas($table);
            $table->foreignUuid('rkap_unit_id')->constrained('rkap_unit')->cascadeOnDelete();
            $table->foreignUuid('kegiatan_id')->constrained('kegiatan');
            $table->string('blok_ref');
            $table->unsignedSmallInteger('bulan');
            $table->decimal('volume', 20, 6);
            $table->unique(['rkap_unit_id', 'kegiatan_id', 'blok_ref', 'bulan']);
        });
        Schema::create('produksi_rencana', function (Blueprint $table): void {
            $this->identitas($table);
            $table->foreignUuid('rkap_unit_id')->constrained('rkap_unit')->cascadeOnDelete();
            $table->unsignedSmallInteger('bulan');
            $table->decimal('sebaran_persen', 8, 2);
            foreach (['target_kg_ha', 'bjr', 'luas_tm', 'tandan'] as $kolom) {
                $table->decimal($kolom, 20, 6);
            }
            $table->unsignedBigInteger('kg');
            $table->unsignedSmallInteger('hari_panen');
            $table->unique(['rkap_unit_id', 'bulan']);
        });
        Schema::create('produksi_histori', function (Blueprint $table): void {
            $this->identitas($table);
            $table->uuid('unit_ref');
            $table->unsignedSmallInteger('tahun');
            $table->unsignedSmallInteger('bulan');
            $table->unsignedBigInteger('kg');
            $table->string('sumber');
            $table->unique(['unit_ref', 'tahun', 'bulan']);
        });
        Schema::create('proyek_tanam_ulang', function (Blueprint $table): void {
            $this->identitas($table);
            $table->foreignUuid('rkap_versi_id')->constrained('rkap_versi')->cascadeOnDelete();
            $table->foreignUuid('rkap_unit_id')->unique()->constrained('rkap_unit')->cascadeOnDelete();
            $table->string('nama');
            $table->uuid('unit_induk_ref');
            $table->uuid('unit_pdo_pengendali_ref')->nullable();
            $table->jsonb('blok_refs');
            $table->decimal('luas_ha', 20, 6);
            $table->string('pmo_proyek_sumber_ref')->nullable();
            $table->boolean('belanja_modal')->default(true);
        });
        Schema::create('wbd_kelompok', function (Blueprint $table): void {
            $this->identitas($table);
            $table->foreignUuid('proyek_id')->constrained('proyek_tanam_ulang')->cascadeOnDelete();
            $table->string('kode', 64);
            $table->string('nama');
            $table->unsignedSmallInteger('urutan');
            $table->string('sumber');
            $table->boolean('dihapus')->default(false);
            $table->unique(['proyek_id', 'kode']);
        });
        Schema::create('wbd_item', function (Blueprint $table): void {
            $this->identitas($table);
            $table->foreignUuid('wbd_kelompok_id')->constrained('wbd_kelompok')->cascadeOnDelete();
            $table->string('kode', 64);
            $table->string('uraian');
            $table->string('satuan', 64);
            $table->decimal('volume', 20, 6);
            $table->decimal('tarif', 20, 6);
            $table->decimal('biaya', 20, 2);
            $table->date('rencana_mulai')->nullable();
            $table->date('rencana_selesai')->nullable();
            $table->string('pmo_item_ref')->nullable();
            $table->uuid('subkategori_ref')->nullable();
            $table->boolean('dihapus')->default(false);
            $table->unique(['wbd_kelompok_id', 'kode']);
        });
        Schema::create('templat_biaya_umum', function (Blueprint $table): void {
            $this->identitas($table);
            $table->string('kode_templat');
            $table->unsignedSmallInteger('kelompok_no');
            $table->string('kelompok_nama');
            $table->string('pusat_biaya_kode');
            $table->string('jabatan')->nullable();
            $table->string('item');
            $table->unsignedSmallInteger('urutan');
            $table->uuid('subkategori_ref_default')->nullable();
            $table->unique(['kode_templat', 'urutan']);
        });
        foreach (json_decode(file_get_contents(database_path('data/bu-2027.json')), true, flags: JSON_THROW_ON_ERROR) as $item) {
            DB::table('templat_biaya_umum')->insert([
                ...$item, 'kode_templat' => 'BU-2027', 'id' => (string) Str::orderedUuid(),
                'created_at' => now(), 'updated_at' => now(),
            ]);
        }
        Schema::table('baris_rincian', function (Blueprint $table): void {
            $table->foreignUuid('templat_item_id')->nullable()->constrained('templat_biaya_umum');
        });
    }

    public function down(): void
    {
        Schema::table('baris_rincian', fn (Blueprint $table) => $table->dropConstrainedForeignId('templat_item_id'));
        foreach (['templat_biaya_umum', 'wbd_item', 'wbd_kelompok', 'proyek_tanam_ulang', 'produksi_histori', 'produksi_rencana', 'rkb'] as $tabel) {
            Schema::dropIfExists($tabel);
        }
    }
};
