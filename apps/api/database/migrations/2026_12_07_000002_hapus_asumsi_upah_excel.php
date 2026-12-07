<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * S2-18, ENT-14, K-43 — UMK, faktor upah mandor, dan kenaikan upah tidak lagi diisi di RKAP:
 * ketiganya dihitung di kertas kerja Excel dan masuk RKAP sebagai tarif baris rincian.
 *
 * Nilai yang telanjur tersimpan dipindahkan ke `asumsi_tahunan_arsip`, bukan dibuang, supaya
 * migrasi ini dapat di-rollback utuh (`migrate:rollback` mengembalikan barisnya).
 */
return new class extends Migration
{
    private const KUNCI = ['umk', 'faktor_upah_mandor', 'kenaikan_upah'];

    public function up(): void
    {
        Schema::create('asumsi_tahunan_arsip', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->jsonb('baris');
            $table->string('alasan', 40);
            $table->timestampTz('diarsipkan_pada');
        });

        DB::table('asumsi_tahunan')->whereIn('kunci', self::KUNCI)->orderBy('id')
            ->each(function (object $baris): void {
                DB::table('asumsi_tahunan_arsip')->insert([
                    'id' => $baris->id, 'baris' => json_encode((array) $baris, JSON_THROW_ON_ERROR),
                    'alasan' => 'S2-18 K-43', 'diarsipkan_pada' => now(),
                ]);
            });
        DB::table('asumsi_tahunan')->whereIn('kunci', self::KUNCI)->delete();
    }

    public function down(): void
    {
        if (Schema::hasTable('asumsi_tahunan_arsip')) {
            DB::table('asumsi_tahunan_arsip')->where('alasan', 'S2-18 K-43')->orderBy('id')
                ->each(fn (object $arsip) => DB::table('asumsi_tahunan')
                    ->insertOrIgnore((array) json_decode($arsip->baris, true, 512, JSON_THROW_ON_ERROR)));
            Schema::drop('asumsi_tahunan_arsip');
        }
    }
};
