<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

// ENT-15/16, FR-DAT-03, NFR-04
final class ArealStatemen
{
    public function baris(string $tabel, string $tahunId, string $unit): array
    {
        return DB::table($tabel)->where('tahun_anggaran_id', $tahunId)->where('unit_ref', $unit)->get()
            ->map(fn (object $baris): array => (array) $baris)->all();
    }

    public function simpan(string $tahunId, string $unit, ?array $fase, ?array $nonTanaman, array $blok, string $oleh, ?string $ip): void
    {
        DB::transaction(function () use ($tahunId, $unit, $fase, $nonTanaman, $blok, $oleh, $ip): void {
            DB::table('tahun_anggaran')->where('id', $tahunId)->lockForUpdate()->first();
            $sumber = array_column(array_filter($blok, fn (array $row): bool => $row['aktif']), null, 'id');
            $lama = $this->baris('areal_statemen', $tahunId, $unit);
            if ($fase !== null) {
                $baru = [];
                foreach ($fase as $item) {
                    $id = $item['blok_ref'];
                    $asal = (is_string($id) || is_int($id)) ? ($sumber[$id] ?? null) : null;
                    if ($asal === null) {
                        throw ValidationException::withMessages(['blok' => 'Blok harus aktif dan berasal dari unit ini.']);
                    }
                    // ENT-15: komposisi tahun tanam di dalam satu blok. Luas dan pokoknya per
                    // generasi tanaman, jadi datang dari penyusun — Panen hanya memberi totalnya.
                    foreach ($item['komposisi'] as $bagian) {
                        $baru[] = [
                            'blok_ref' => (string) $id, 'blok_kode' => $asal['kode_blok'],
                            'tahun_tanam' => (int) $bagian['tahun_tanam'], 'fase' => $bagian['fase'],
                            'luas_ha' => $bagian['luas_ha'], 'pokok' => (int) $bagian['pokok'],
                            'snapshot_pada' => now(),
                        ];
                    }
                }
                $this->ganti('areal_statemen', ['blok_ref', 'tahun_tanam'], $tahunId, $unit, $lama, $baru, $oleh, $ip);
            }
            if ($nonTanaman !== null) {
                $this->ganti('luas_non_tanaman', 'jenis', $tahunId, $unit, $this->baris('luas_non_tanaman', $tahunId, $unit), $nonTanaman, $oleh, $ip);
            }
            if ($fase !== null || $nonTanaman !== null) {
                // SRS-25: pembaruan data bersama hanya membatalkan validasi draf tahun/unit yang terdampak.
                DB::table('rkap_unit')->where('unit_ref', $unit)->whereIn('rkap_versi_id', DB::table('rkap_versi')
                    ->where('tahun_anggaran_id', $tahunId)->whereIn('status', ['draf', 'dikembalikan'])->select('id'))
                    ->where('status_siap', 'siap')->update(['status_siap' => 'draf', 'hasil_validasi' => null]);
            }
        });
    }

    /** @param string|list<string> $kunci kolom pembeda baris; beberapa kolom digabung jadi satu kunci. */
    private function ganti(string $tabel, string|array $kunci, string $tahunId, string $unit, array $sebelum, array $sesudah, string $oleh, ?string $ip): void
    {
        $kolom = (array) $kunci;
        $ambil = static fn (array $row): string => implode('|', array_map(
            static fn (string $k): string => (string) $row[$k], $kolom));
        $lama = [];
        foreach ($sebelum as $row) {
            $lama[$ambil($row)] = $row;
        }
        foreach ($sesudah as $row) {
            $kunciBaris = $ambil($row);
            $asal = $lama[$kunciBaris] ?? null;
            $id = $asal['id'] ?? Str::orderedUuid()->toString();
            $nilai = [...$row, 'updated_at' => now(), 'updated_by' => $oleh];
            if ($asal) {
                DB::table($tabel)->where('id', $id)->update($nilai);
            } else {
                DB::table($tabel)->insert([...$nilai, 'id' => $id, 'tahun_anggaran_id' => $tahunId,
                    'unit_ref' => $unit, 'created_at' => now(), 'created_by' => $oleh]);
            }
            AuditLog::append($tabel, $id, $asal ? 'ubah' : 'tambah', $asal, $nilai, $oleh, $ip);
            unset($lama[$kunciBaris]);
        }
        foreach ($lama as $row) {
            DB::table($tabel)->where('id', $row['id'])->delete();
            AuditLog::append($tabel, $row['id'], 'hapus', $row, null, $oleh, $ip);
        }
    }
}
