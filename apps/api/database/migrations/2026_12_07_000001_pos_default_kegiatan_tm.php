<?php

use App\Domain\Hitung\PosAnggaran;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * S2-11, SRS-09a, SRS-33 — isi `pos_anggaran_default` kegiatan Pemeliharaan TM yang masih kosong.
 *
 * Tanpa isian ini kelompok Pemeliharaan TM masuk `belum_terpetakan` dan unit tidak pernah *siap*
 * (SRS-33 syarat 7). Aturan S1-01 butir 4: pemupukan dan jangkos ke A3, jalan dan parit ke A5,
 * sisanya ke A4. Nilainya hanya titik awal — ADMIN dapat mengubahnya lewat master kegiatan.
 *
 * Kelompok kegiatan TM yang sudah terlanjur dibuat tanpa pos ikut diisi dari kegiatan baris
 * pertamanya, jalur yang sama dengan `PengolahanImpor`.
 */
return new class extends Migration
{
    public function up(): void
    {
        foreach (DB::table('kegiatan')->where('pusat_biaya_kode', 'TM')->whereNull('pos_anggaran_default')->get() as $kegiatan) {
            DB::table('kegiatan')->where('id', $kegiatan->id)
                ->update(['pos_anggaran_default' => PosAnggaran::bawaanKegiatanTm($kegiatan->nama), 'updated_at' => now()]);
        }

        $pertama = DB::table('baris_rincian')->whereNotNull('kegiatan_id')
            ->orderBy('kelompok_id')->orderBy('id')->get(['kelompok_id', 'kegiatan_id'])
            ->keyBy('kelompok_id');
        $pos = DB::table('kegiatan')->pluck('pos_anggaran_default', 'id');
        $kelompok = DB::table('kelompok_kegiatan as g')->join('pusat_biaya as p', 'p.id', '=', 'g.pusat_biaya_id')
            ->where('p.kode', 'TM')->whereNull('g.pos_anggaran_kode')->pluck('g.id');
        foreach ($kelompok as $id) {
            $kegiatan = $pertama[$id]->kegiatan_id ?? null;
            if ($kegiatan !== null && ($pos[$kegiatan] ?? null) !== null) {
                DB::table('kelompok_kegiatan')->where('id', $id)
                    ->update(['pos_anggaran_kode' => $pos[$kegiatan], 'updated_at' => now()]);
            }
        }
    }

    public function down(): void
    {
        // Sengaja tidak mengosongkan apa pun. Migrasi ini hanya mengisi nilai yang kosong, dan
        // sesudahnya ADMIN dapat mengubah pos lewat master kegiatan (SRS-09a). Pos pilihan orang
        // tidak dapat dibedakan dari pos isian migrasi ini, jadi mengosongkannya akan membuang
        // keputusan orang. Rollback karena itu tidak mengubah data; strukturnya pun tidak berubah.
    }
};
