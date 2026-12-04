<?php

use App\Domain\Hitung\PosAnggaran;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

// ENT-35, ENT-06/09/23, BR-STR-01, SRS-09a, K-35.
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('pos_anggaran', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->timestampsTz();
            $table->uuid('created_by')->nullable();
            $table->uuid('updated_by')->nullable();
            $table->string('kode', 4)->unique();
            $table->string('nama', 120);
            $table->string('golongan', 20);
            $table->string('ukuran', 20);
            $table->unsignedSmallInteger('urutan');
        });
        $urutan = 0;
        foreach (PosAnggaran::DAFTAR as $kode => $pos) {
            DB::table('pos_anggaran')->insert([
                ...$pos, 'kode' => $kode, 'urutan' => ++$urutan, 'id' => (string) Str::orderedUuid(),
                'created_at' => now(), 'updated_at' => now(),
            ]);
        }

        foreach (['kelompok_kegiatan' => 'pos_anggaran_kode', 'kegiatan' => 'pos_anggaran_default', 'templat_biaya_umum' => 'pos_anggaran_kode'] as $tabel => $kolom) {
            Schema::table($tabel, function (Blueprint $table) use ($kolom): void {
                $table->string($kolom, 4)->nullable();
                $table->foreign($kolom)->references('kode')->on('pos_anggaran')->cascadeOnUpdate()->restrictOnDelete();
            });
        }

        // ENT-23: kelompok templat 4–6 → A5; kelompok lain → A6.
        DB::table('templat_biaya_umum')->whereBetween('kelompok_no', [4, 6])->update(['pos_anggaran_kode' => 'A5']);
        DB::table('templat_biaya_umum')->whereNull('pos_anggaran_kode')->update(['pos_anggaran_kode' => 'A6']);

        // Kelompok yang sudah ada mendapat pos default SRS-09a sejauh dapat ditentukan tanpa master kegiatan.
        foreach (['PNN' => 'A1', 'ANG' => 'A2', 'TRK' => 'A2', 'GSK' => 'A6', 'TRN' => 'T', 'HGS' => 'B1',
            'HBU' => 'B2', 'HBB' => 'B3', 'TBM1' => 'C1', 'TBM2' => 'C1', 'TBM3' => 'C1', 'BIB' => 'C2',
            'INV' => 'C3', 'INN' => 'C4', 'PDL' => 'P2', 'PTR' => 'P3'] as $pusat => $pos) {
            DB::table('kelompok_kegiatan')->whereIn('pusat_biaya_id',
                DB::table('pusat_biaya')->where('kode', $pusat)->select('id'))->update(['pos_anggaran_kode' => $pos]);
        }
        DB::table('kelompok_kegiatan')->whereNotNull('templat_kelompok_kode')->update([
            'pos_anggaran_kode' => DB::raw("CASE WHEN no BETWEEN 4 AND 6 THEN 'A5' ELSE 'A6' END"),
        ]);
    }

    public function down(): void
    {
        foreach (['kelompok_kegiatan' => 'pos_anggaran_kode', 'kegiatan' => 'pos_anggaran_default', 'templat_biaya_umum' => 'pos_anggaran_kode'] as $tabel => $kolom) {
            Schema::table($tabel, function (Blueprint $table) use ($kolom): void {
                $table->dropForeign([$kolom]);
                $table->dropColumn($kolom);
            });
        }
        Schema::dropIfExists('pos_anggaran');
    }
};
