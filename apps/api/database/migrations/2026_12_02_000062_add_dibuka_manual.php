<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

// API-69, SRS-30
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('realisasi_periode', fn (Blueprint $t) => $t->boolean('dibuka_manual')->default(false));
        DB::table('realisasi_periode')->whereNull('ditutup_pada')->whereNotNull('dibuka_ulang_pada')->update(['dibuka_manual' => true]);
    }

    public function down(): void
    {
        Schema::table('realisasi_periode', fn (Blueprint $t) => $t->dropColumn('dibuka_manual'));
    }
};
