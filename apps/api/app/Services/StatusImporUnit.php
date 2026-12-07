<?php

namespace App\Services;

use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * S2-21, FR-IMP-01..03, FR-RKP-01, SRS-09 — status pengisian tiap pusat biaya sebuah unit.
 *
 * Menjawab pertanyaan "bagian mana yang belum diimpor": untuk tiap pusat biaya yang diharapkan
 * ada pada unit itu (SRS-09), status salah satu dari
 *
 * | status | artinya |
 * | :--- | :--- |
 * | `batch_tertunda` | ada berkas impor yang berhenti di pratinjau/konfirmasi untuk bagian ini |
 * | `diimpor` | barisnya berasal dari impor Excel; berkas dan tanggalnya disebut |
 * | `form` | barisnya diisi lewat form, bukan impor |
 * | `kosong` | belum ada baris sama sekali |
 *
 * Status `batch_tertunda` memakai syarat yang sama dengan `KelengkapanUnit` syarat (5): selama
 * ada batch `diunggah`/`divalidasi`, unit itu tidak pernah lengkap.
 */
final class StatusImporUnit
{
    /** @return array<string, mixed> */
    public function untukUnit(object $u): array
    {
        // Urutannya sama dengan pohon anggaran (PenyusunanRkap::PUSAT), bukan abjad.
        $urutan = array_flip(array_keys(PenyusunanRkap::PUSAT));
        $pusat = DB::table('pusat_biaya')->where('rkap_unit_id', $u->id)->get()
            ->sortBy(fn (object $p): int => $urutan[$p->kode] ?? 99)->values();
        $baris = DB::table('baris_rincian as b')
            ->join('kelompok_kegiatan as g', 'g.id', '=', 'b.kelompok_id')
            ->join('pusat_biaya as p', 'p.id', '=', 'g.pusat_biaya_id')
            ->where('p.rkap_unit_id', $u->id)
            ->select('p.kode', 'b.sumber', 'b.total', 'b.impor_baris_id')->get()->groupBy('kode');

        $tertunda = DB::table('impor_batch')->where('rkap_unit_id', $u->id)
            ->whereIn('status', ['diunggah', 'divalidasi'])->orderByDesc('pada')
            ->get(['id', 'nama_berkas', 'jenis_templat', 'status', 'pada', 'oleh_nama']);
        $pusatTertunda = $this->pusatBatch($tertunda->pluck('id')->all());
        $terakhir = $this->batchTerakhir($baris);

        $daftar = [];
        foreach ($pusat as $p) {
            $isi = $baris[$p->kode] ?? collect();
            $dariImpor = $isi->where('sumber', 'impor');
            $daftar[] = [
                'kode' => $p->kode,
                'nama' => $p->nama,
                'status' => match (true) {
                    in_array($p->kode, $pusatTertunda, true) => 'batch_tertunda',
                    $dariImpor->isNotEmpty() => 'diimpor',
                    $isi->isNotEmpty() => 'form',
                    default => 'kosong',
                },
                'baris' => $isi->count(),
                'baris_impor' => $dariImpor->count(),
                'total' => (string) $isi->sum(fn (object $b): float => (float) $b->total),
                'impor' => $terakhir[$p->kode] ?? null,
            ];
        }

        return [
            'unit_kode' => $u->unit_kode,
            'jenis' => $u->jenis,
            'pusat_biaya' => $daftar,
            'batch_tertunda' => $tertunda->map(fn (object $b): array => (array) $b)->all(),
        ];
    }

    /**
     * Pusat biaya yang disentuh batch tertunda, dari pemetaan barisnya. Batch yang masih
     * `diunggah` belum punya hasil pemetaan, sehingga tidak menandai pusat biaya mana pun —
     * batch-nya tetap tampil di daftar `batch_tertunda`.
     *
     * @param  list<string>  $batch
     * @return list<string>
     */
    private function pusatBatch(array $batch): array
    {
        if ($batch === []) {
            return [];
        }

        return DB::table('impor_baris')->whereIn('batch_id', $batch)
            ->whereNotNull('hasil_pemetaan')
            ->pluck('hasil_pemetaan')
            ->map(fn (string $json): ?string => json_decode($json, true)['pusat_biaya_kode'] ?? null)
            ->filter()->unique()->values()->all();
    }

    /**
     * Berkas impor terakhir yang menurunkan baris tiap pusat biaya, berikut tanggal dan
     * totalnya — "diimpor (tanggal, berkas, total)".
     *
     * @param  Collection<string, Collection<int, object>>  $baris
     * @return array<string, array<string, mixed>>
     */
    private function batchTerakhir($baris): array
    {
        $idBaris = $baris->flatten(1)->pluck('impor_baris_id')->filter()->unique()->values()->all();
        if ($idBaris === []) {
            return [];
        }
        $batch = DB::table('impor_baris as i')->join('impor_batch as t', 't.id', '=', 'i.batch_id')
            ->whereIn('i.id', $idBaris)->pluck('t.nama_berkas', 'i.id');
        $pada = DB::table('impor_baris as i')->join('impor_batch as t', 't.id', '=', 'i.batch_id')
            ->whereIn('i.id', $idBaris)->pluck('t.pada', 'i.id');

        $hasil = [];
        foreach ($baris as $kode => $isi) {
            $dariImpor = $isi->whereNotNull('impor_baris_id');
            if ($dariImpor->isEmpty()) {
                continue;
            }
            $terbaru = $dariImpor->sortByDesc(fn (object $b): string => (string) ($pada[$b->impor_baris_id] ?? ''))->first();
            $hasil[$kode] = [
                'nama_berkas' => $batch[$terbaru->impor_baris_id] ?? null,
                'pada' => $pada[$terbaru->impor_baris_id] ?? null,
                'total' => (string) $dariImpor->sum(fn (object $b): float => (float) $b->total),
            ];
        }

        return $hasil;
    }
}
