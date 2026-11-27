<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// API-65, JOB-04: status unduh dan pemilik artefak privat.
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ekspor_laporan', function (Blueprint $t): void {
            $t->uuid('id')->primary();
            $t->uuid('created_by')->index();
            $t->uuid('updated_by')->nullable();
            $t->string('cakupan');
            $t->string('laporan');
            $t->jsonb('parameter');
            $t->string('format');
            $t->string('status');
            $t->timestampTz('kedaluwarsa_pada')->nullable();
            $t->timestampsTz();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ekspor_laporan');
    }
};
