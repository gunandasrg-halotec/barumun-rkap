<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// ENT-24..26, FR-IMP-03..07.
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('impor_batch', function (Blueprint $t): void {
            $this->identitas($t);
            $t->foreignUuid('rkap_unit_id')->constrained('rkap_unit')->cascadeOnDelete();
            $t->string('jenis_templat');
            $t->string('nama_berkas');
            $t->string('berkas_s3_key');
            $t->string('berkas_hash', 64);
            $t->string('status');
            $t->jsonb('ringkasan')->nullable();
            $t->jsonb('temuan_parser')->nullable();
            $t->uuid('oleh');
            $t->string('oleh_nama');
            $t->timestampTz('pada');
            $t->index(['rkap_unit_id', 'status', 'pada']);
        });
        Schema::create('impor_baris', function (Blueprint $t): void {
            $this->identitas($t);
            $t->foreignUuid('batch_id')->constrained('impor_batch')->cascadeOnDelete();
            $t->string('lembar');
            $t->unsignedInteger('baris_excel');
            $t->unsignedInteger('urutan');
            $t->jsonb('data_mentah');
            $t->jsonb('temuan_parser');
            $t->jsonb('pemetaan_manual');
            $t->jsonb('hasil_pemetaan');
            foreach (['total_excel', 'total_hitung', 'selisih'] as $kolom) {
                $t->decimal($kolom, 20, 2)->nullable();
            }
            $t->unique(['batch_id', 'urutan']);
        });
        Schema::create('impor_temuan', function (Blueprint $t): void {
            $this->identitas($t);
            $t->foreignUuid('batch_id')->constrained('impor_batch')->cascadeOnDelete();
            $t->foreignUuid('impor_baris_id')->nullable()->constrained('impor_baris')->cascadeOnDelete();
            $t->string('tingkat');
            $t->string('kode');
            $t->text('pesan');
            $t->uuid('dikonfirmasi_oleh')->nullable();
            $t->timestampTz('dikonfirmasi_pada')->nullable();
            $t->index(['batch_id', 'tingkat']);
        });
        Schema::table('baris_rincian', function (Blueprint $t): void {
            $t->foreign('impor_baris_id')->references('id')->on('impor_baris')->nullOnDelete();
        });
        Schema::create('failed_jobs', function (Blueprint $t): void {
            $t->id();
            $t->string('uuid')->unique();
            $t->text('connection');
            $t->text('queue');
            $t->longText('payload');
            $t->longText('exception');
            $t->timestamp('failed_at')->useCurrent();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('failed_jobs');
        Schema::table('baris_rincian', function (Blueprint $t): void {
            $t->dropForeign(['impor_baris_id']);
        });
        Schema::dropIfExists('impor_temuan');
        Schema::dropIfExists('impor_baris');
        Schema::dropIfExists('impor_batch');
    }

    private function identitas(Blueprint $t): void
    {
        $t->uuid('id')->primary();
        $t->timestampsTz();
        $t->uuid('created_by')->nullable();
        $t->uuid('updated_by')->nullable();
    }
};
