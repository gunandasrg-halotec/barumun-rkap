<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// SRS-26, JOB-05: outbox persetujuan; satu pengiriman per penerima.
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('notifikasi_persetujuan', function (Blueprint $t): void {
            $t->uuid('id')->primary();
            $t->foreignUuid('rkap_versi_id')->constrained('rkap_versi')->cascadeOnDelete();
            $t->string('status_versi');
            $t->string('penerima');
            $t->unsignedSmallInteger('percobaan')->default(0);
            $t->timestampTz('coba_lagi_pada');
            $t->timestampTz('terkirim_pada')->nullable();
            $t->string('galat')->nullable();
            $t->timestampsTz();
            $t->uuid('created_by')->nullable();
            $t->uuid('updated_by')->nullable();
            $t->index(['terkirim_pada', 'coba_lagi_pada']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('notifikasi_persetujuan');
    }
};
