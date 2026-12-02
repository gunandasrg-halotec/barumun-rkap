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
                    $baru[] = [
                        'blok_ref' => (string) $id, 'fase' => $item['fase'],
                        'blok_kode' => $asal['kode_blok'], 'luas_ha' => $asal['luas_ha'], 'pokok' => $asal['pokok'],
                        'snapshot_pada' => now(),
                    ];
                }
                $this->ganti('areal_statemen', 'blok_ref', $tahunId, $unit, $lama, $baru, $oleh, $ip);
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

    private function ganti(string $tabel, string $kunci, string $tahunId, string $unit, array $sebelum, array $sesudah, string $oleh, ?string $ip): void
    {
        $lama = array_column($sebelum, null, $kunci);
        foreach ($sesudah as $row) {
            $asal = $lama[$row[$kunci]] ?? null;
            $id = $asal['id'] ?? Str::orderedUuid()->toString();
            $nilai = [...$row, 'updated_at' => now(), 'updated_by' => $oleh];
            if ($asal) {
                DB::table($tabel)->where('id', $id)->update($nilai);
            } else {
                DB::table($tabel)->insert([...$nilai, 'id' => $id, 'tahun_anggaran_id' => $tahunId,
                    'unit_ref' => $unit, 'created_at' => now(), 'created_by' => $oleh]);
            }
            AuditLog::append($tabel, $id, $asal ? 'ubah' : 'tambah', $asal, $nilai, $oleh, $ip);
            unset($lama[$row[$kunci]]);
        }
        foreach ($lama as $row) {
            DB::table($tabel)->where('id', $row['id'])->delete();
            AuditLog::append($tabel, $row['id'], 'hapus', $row, null, $oleh, $ip);
        }
    }
}
