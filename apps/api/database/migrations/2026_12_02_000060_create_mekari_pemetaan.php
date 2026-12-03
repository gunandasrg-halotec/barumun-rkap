<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('mekari_pemetaan', function (Blueprint $t): void {
            $t->uuid('id')->primary();
            $t->uuid('unit_ref')->index();
            $t->string('jenis');
            $t->string('akun_id')->unique(); // K-33: akun tidak boleh terhitung di dua unit.
            $t->string('akun_kode');
            $t->string('akun_nama');
            $t->boolean('aktif')->default(true);
            $t->timestampsTz();
            $t->uuid('created_by')->nullable();
            $t->uuid('updated_by')->nullable();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('mekari_pemetaan');
    }
};
