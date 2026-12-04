<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

// ENT-32 (K-36): pemetaan akun Mekari membawa pos anggaran — P1/P2/P3/B3; MCP-13, SRS-30.
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('mekari_pemetaan', function (Blueprint $table): void {
            $table->string('pos_anggaran_kode', 4)->nullable();
            $table->foreign('pos_anggaran_kode')->references('kode')->on('pos_anggaran')->cascadeOnUpdate()->restrictOnDelete();
        });
        foreach (['pendapatan_tbs' => 'P1', 'pendapatan_lain' => 'P2', 'pendapatan_ternak' => 'P3', 'beban_bunga' => 'B3'] as $jenis => $pos) {
            DB::table('mekari_pemetaan')->where('jenis', $jenis)->update(['pos_anggaran_kode' => $pos]);
        }
    }

    public function down(): void
    {
        Schema::table('mekari_pemetaan', function (Blueprint $table): void {
            $table->dropForeign(['pos_anggaran_kode']);
            $table->dropColumn('pos_anggaran_kode');
        });
    }
};
