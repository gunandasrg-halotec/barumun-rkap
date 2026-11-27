<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// SRS-05: sumber autentikasi lokal/CI, bukan cermin data PDO.
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('pengguna_fake', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->string('email')->unique();
            $table->string('kata_sandi');
            $table->string('nama');
            $table->string('peran');
            $table->jsonb('unit_refs');
            $table->boolean('aktif');
            $table->timestampsTz();
            $table->uuid('created_by')->nullable();
            $table->uuid('updated_by')->nullable();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('pengguna_fake');
    }
};
