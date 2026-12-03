<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

// ENT-33, SRS-29a/30/34.
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('pengaturan', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->string('kunci')->unique();
            $table->string('nilai');
            $table->timestampsTz();
            $table->uuid('created_by')->nullable();
            $table->uuid('updated_by')->nullable();
        });

        foreach (['kewajaran_ambang_persen' => '20', 'rpl_sumber_realisasi' => 'pmo'] as $kunci => $nilai) {
            DB::table('pengaturan')->insert(['id' => (string) Str::orderedUuid(), 'kunci' => $kunci, 'nilai' => $nilai,
                'created_at' => now(), 'updated_at' => now()]);
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('pengaturan');
    }
};
