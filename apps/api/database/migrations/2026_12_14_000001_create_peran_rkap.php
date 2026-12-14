<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Peran tambahan RKAP (Staff Agronomi): peran yang tidak ada di PDO, ditetapkan Admin RKAP per email
// akun PDO. Login tetap lewat PDO.
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('peran_rkap', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->string('email')->unique();
            $table->string('nama')->nullable();
            $table->string('peran');
            $table->json('unit_refs');
            $table->timestampsTz();
            $table->uuid('created_by')->nullable();
            $table->uuid('updated_by')->nullable();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('peran_rkap');
    }
};
