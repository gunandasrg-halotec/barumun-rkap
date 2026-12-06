<?php

namespace App\Services;

use App\Domain\Hitung\MesinAnggaran;
use App\Integrasi\McpClient;
use Brick\Math\BigDecimal;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

// ENT-29, CALC-08, SRS-23, RKT-01.
final class PaguRkap
{
    public function __construct(private McpClient $mcp) {}

    // Dipanggil dalam transaksi pengesahan setelah versi dikunci.
    public function materialisasi(object $versi, string $oleh): void
    {
        foreach (array_chunk($this->kumpulkan($versi, $oleh), 500) as $batch) {
            DB::table('pagu')->insert($batch);
        }
    }

    /**
     * SRS-38/CALC-11 — hitung ulang pagu satu `unit_ref` pada versi Berlaku setelah
     * pemetaan ulang sub-kategori (FR-PDO-06). Dihitung dari baris anggaran, bukan
     * ditambal, supaya hasilnya identik dengan materialisasi saat pengesahan.
     *
     * @return array<int,int> total pagu unit itu per bulan (1..12) sesudah hitung ulang
     */
    public function hitungUlang(object $versi, string $unitRef, string $oleh): array
    {
        $baru = array_values(array_filter(
            $this->kumpulkan($versi, $oleh),
            fn (array $row): bool => $row['unit_ref'] === $unitRef,
        ));

        DB::table('pagu')->where('rkap_versi_id', $versi->id)->where('unit_ref', $unitRef)->delete();
        foreach (array_chunk($baru, 500) as $batch) {
            DB::table('pagu')->insert($batch);
        }
        Cache::forget("pagu:v1:{$versi->id}:$unitRef");

        $perBulan = array_fill(1, 12, 0);
        foreach ($baru as $row) {
            $perBulan[$row['bulan']] += (int) $row['nilai'];
        }

        return $perBulan;
    }

    /** @return array<int,array<string,mixed>> */
    private function kumpulkan(object $versi, string $oleh): array
    {
        $proyek = DB::table('proyek_tanam_ulang')->where('rkap_versi_id', $versi->id)->get()->keyBy('rkap_unit_id');
        $unit = DB::table('rkap_unit')->where('rkap_versi_id', $versi->id)->get();
        $kode = $unit->where('jenis', '!=', 'proyek')->pluck('unit_kode', 'unit_ref')->all();
        $nama = [];
        if ($proyek->isNotEmpty()) {
            $kode += array_column($this->mcp->panggil('list_units')['data'], 'code', 'id');
            $nama = array_column($this->mcp->panggil('list_subcategories', ['include_inactive' => false])['data'], 'name', 'id');
        }
        $pagu = [];
        $tambah = function (string $ref, string $sub, ?string $namaSub, int $bulan, string|int $nilai) use (&$pagu, $kode, $versi, $oleh): void {
            $id = "$ref:$sub:$bulan";
            $pagu[$id] ??= [...KonteksRkap::kolom($oleh), 'rkap_versi_id' => $versi->id, 'unit_ref' => $ref,
                'unit_kode' => $kode[$ref] ?? $ref, 'subkategori_ref' => $sub, 'subkategori_nama' => $namaSub,
                'bulan' => $bulan, 'nilai' => '0'];
            $pagu[$id]['subkategori_nama'] ??= $namaSub;
            $pagu[$id]['nilai'] = (string) BigDecimal::of($pagu[$id]['nilai'])->plus($nilai);
        };
        $ringkas = DB::table('baris_bulan as m')->join('baris_rincian as b', 'b.id', '=', 'm.baris_id')
            ->join('kelompok_kegiatan as g', 'g.id', '=', 'b.kelompok_id')->join('pusat_biaya as p', 'p.id', '=', 'g.pusat_biaya_id')
            ->whereIn('p.rkap_unit_id', $unit->pluck('id'))->whereNotNull('b.subkategori_ref')
            ->selectRaw('p.rkap_unit_id, b.subkategori_ref, m.bulan, MAX(b.subkategori_nama) as nama, SUM(m.nilai) as nilai')
            ->groupBy('p.rkap_unit_id', 'b.subkategori_ref', 'm.bulan')->get()->groupBy('rkap_unit_id');
        foreach ($unit as $u) {
            $ref = $u->jenis === 'proyek' ? $proyek[$u->id]->unit_pdo_pengendali_ref : $u->unit_ref;
            foreach ($ringkas[$u->id] ?? [] as $b) {
                $tambah($ref, $b->subkategori_ref, $b->nama, $b->bulan, $b->nilai);
            }
        }
        $items = PenyusunanRkap::itemWbd()->where('p.rkap_versi_id', $versi->id)->get();
        foreach ($items as $item) {
            $fasing = MesinAnggaran::fasingWbd($item->biaya, $item->rencana_mulai, $item->rencana_selesai, $item->tahun, $item->awal_proyek);
            foreach ($fasing as $i => $nilai) {
                $tambah($item->unit_pdo_pengendali_ref, $item->subkategori_ref, $nama[$item->subkategori_ref] ?? null, $i + 1, $nilai);
            }
        }

        return array_values($pagu);
    }

    public function baca(string $unit, int $tahun, int $bulan, ?array $subkategori): array
    {
        $versi = PublikasiRkap::berlaku($tahun);
        if (! $versi) {
            return ['versi' => null];
        }
        $unit = Str::isUuid($unit) ? strtolower($unit) : strtoupper($unit);
        $kolom = Str::isUuid($unit) ? 'unit_ref' : 'unit_kode';
        $query = fn () => DB::table('pagu')->where('rkap_versi_id', $versi->id)->where($kolom, $unit);
        $ref = DB::table('rkap_unit')->where('rkap_versi_id', $versi->id)->where('jenis', '!=', 'proyek')
            ->where($kolom, $unit)->value('unit_ref') ?? $query()->value('unit_ref');
        // Tidak menyimpan pointer tahun -> versi di cache. Pengesahan langsung mengganti namespace cache.
        $baris = $ref === null ? [] : Cache::remember("pagu:v1:{$versi->id}:$ref", 3600, function () use ($versi, $ref): array {
            return DB::table('pagu')->where('rkap_versi_id', $versi->id)->where('unit_ref', $ref)
                ->orderBy('subkategori_ref')->orderBy('bulan')->get()->groupBy('subkategori_ref')->map(function ($rows, $id): array {
                    $nilai = $rows->pluck('nilai', 'bulan');
                    $fasing = array_map(fn ($b) => (int) ($nilai[$b] ?? 0), range(1, 12));

                    return ['subcategory_id' => $id, 'subcategory_name' => $rows->first()->subkategori_nama,
                        'bulan' => $fasing, 'pagu_setahun' => BigDecimal::sum(...$fasing)->toInt()];
                })->values()->all();
        });
        if ($subkategori !== null) {
            $baris = array_values(array_filter($baris, fn ($row) => in_array($row['subcategory_id'], $subkategori, true)));
        }
        foreach ($baris as &$row) {
            $row['pagu_sd_bulan'] = BigDecimal::sum(...array_slice($row['bulan'], 0, $bulan))->toInt();
        }
        unset($row);

        return ['versi' => (array) $versi, 'unit' => $unit, 'tahun' => $tahun, 'baris' => $baris];
    }
}
