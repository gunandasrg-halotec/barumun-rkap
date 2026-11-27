<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;

// JOB-02, SRS §3.1: panggil hanya dengan referensi sumber yang segar.
final class SinkronMasterDasar
{
    public function jalankan(array $unit, array $kebun, array $subkategori): void
    {
        $unit = $this->indeksAktif($unit);
        $kebun = $this->indeksAktif($kebun);
        $subkategori = $this->indeksAktif($subkategori);

        DB::transaction(function () use ($unit, $kebun, $subkategori): void {
            foreach (['kegiatan', 'bahan'] as $tabel) {
                $this->sinkron($tabel, 'subkategori_ref_default', 'subkategori_nama', $subkategori, 'name');
            }
            foreach (['harga_satuan', 'asumsi_tahunan'] as $tabel) {
                $this->sinkron($tabel, 'kebun_ref', 'kebun_kode', $kebun, 'code');
            }

            $this->sinkron('norma_dosis', 'unit_ref', 'unit_kode', $unit, 'code');
        });
    }

    private function indeksAktif(array $referensi): array
    {
        $hasil = [];
        foreach ($referensi as $row) {
            if ($row['is_active'] ?? true) {
                $hasil[strtolower($row['id'])] = $row;
            }
        }

        return $hasil;
    }

    private function sinkron(string $tabel, string $ref, string $snapshot, array $referensi, string $field): void
    {
        DB::table($tabel)->whereNotNull($ref)->lockForUpdate()->chunkById(200, function ($rows) use ($tabel, $ref, $snapshot, $referensi, $field): void {
            foreach ($rows as $row) {
                $sumber = $referensi[$row->{$ref}] ?? null;
                $baru = [$snapshot => $sumber[$field] ?? $row->{$snapshot}, 'ref_tidak_ditemukan' => $sumber === null];
                $lama = [$snapshot => $row->{$snapshot}, 'ref_tidak_ditemukan' => $row->ref_tidak_ditemukan];
                if ($baru === $lama) {
                    continue;
                }
                DB::table($tabel)->where('id', $row->id)->update([...$baru, 'updated_at' => now()]);
                AuditLog::append($tabel, $row->id, 'sinkron_referensi', $lama, $baru);
            }
        });
    }
}
