<?php

namespace App\Services;

use Brick\Math\BigDecimal;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

// RKT-02..04, SRS-24: versi yang belum pernah berlaku tidak dipublikasikan.
final class PublikasiRkap
{
    private const VERSI = ['v.id', 'v.kode', 'v.disahkan_pada'];

    private static function versi()
    {
        return DB::table('rkap_versi as v')->join('tahun_anggaran as t', 't.id', '=', 'v.tahun_anggaran_id');
    }

    public static function berlaku(int $tahun): ?object
    {
        return self::versi()->where('t.tahun', $tahun)->where('v.status', 'disahkan')->first(self::VERSI);
    }

    public function daftar(int $tahun): array
    {
        return self::versi()->where('t.tahun', $tahun)->whereIn('v.status', ['disahkan', 'diarsipkan'])
            ->orderByDesc('v.disahkan_pada')->get([...self::VERSI, 'v.status'])->all();
    }

    public function produksi(string $unit, int $tahun): array
    {
        $versi = self::berlaku($tahun);
        if (! $versi) {
            return ['versi' => null];
        }
        $kode = Str::isUuid($unit) ? 'unit_ref' : 'unit_kode';
        $ref = DB::table('rkap_unit')->where('rkap_versi_id', $versi->id)->where('jenis', 'kebun')
            ->where($kode, $kode === 'unit_ref' ? strtolower($unit) : strtoupper($unit))->first();
        abort_unless($ref, 404);
        $rows = DB::table('produksi_rencana')->where('rkap_unit_id', $ref->id)->orderBy('bulan')->get();
        $bulan = $rows->map(fn ($b) => ['bulan' => $b->bulan, 'kg' => $b->kg, 'tandan' => $b->tandan, 'hari_panen' => $b->hari_panen])->all();

        return ['versi' => $versi, 'unit' => $ref->unit_kode, 'tahun' => $tahun, 'bulan' => $bulan,
            'kg_setahun' => $rows->isEmpty() ? 0 : BigDecimal::sum(...$rows->pluck('kg'))->toInt(),
            'target_kg_ha' => $rows->first()?->target_kg_ha, 'bjr' => $rows->first()?->bjr];
    }

    public function wbd(string $proyek, ?string $versi): array
    {
        $q = self::versi()->join('proyek_tanam_ulang as p', 'p.rkap_versi_id', '=', 'v.id')
            ->join('rkap_unit as u', 'u.id', '=', 'p.rkap_unit_id');
        if (Str::isUuid($proyek)) {
            // ID proyek lama tetap menunjuk proyek logis yang sama setelah revisi disahkan.
            $asal = DB::table('proyek_tanam_ulang as p')->join('rkap_unit as u', 'u.id', '=', 'p.rkap_unit_id')
                ->join('rkap_versi as v', 'v.id', '=', 'p.rkap_versi_id')->where('p.id', $proyek)
                ->whereIn('v.status', ['disahkan', 'diarsipkan'])->first(['u.unit_kode', 'v.tahun_anggaran_id']);
            abort_unless($asal, 404);
            $q->where('u.unit_kode', $asal->unit_kode)->where('v.tahun_anggaran_id', $asal->tahun_anggaran_id);
        } else {
            $q->where('p.nama', $proyek);
        }
        if ($versi === null) {
            $q->where('v.status', 'disahkan');
        } else {
            $q->whereIn('v.status', ['disahkan', 'diarsipkan'])->where(Str::isUuid($versi) ? 'v.id' : 'v.kode', $versi);
        }
        $rows = $q->limit(2)->get([...self::VERSI, 't.tahun', 'p.id as proyek_id', 'p.nama', 'u.unit_kode']);
        abort_if($rows->count() > 1, 422, 'Nama proyek tidak unik. Gunakan ID proyek atau ID versi.');
        $row = $rows->first();
        if (! $row) {
            return ['versi' => null];
        }
        $grup = DB::table('wbd_kelompok')->where('proyek_id', $row->proyek_id)->where('dihapus', false)->orderBy('urutan')->orderBy('id')->get();
        $items = DB::table('wbd_item')->whereIn('wbd_kelompok_id', $grup->pluck('id'))->where('dihapus', false)
            ->orderBy('created_at')->orderBy('id')->get(['wbd_kelompok_id', 'kode', 'uraian', 'satuan', 'volume', 'tarif',
                'biaya', 'rencana_mulai', 'rencana_selesai', 'pmo_item_ref']);
        $peta = $items->groupBy('wbd_kelompok_id');

        return ['proyek' => ['id' => $row->proyek_id, 'nama' => $row->nama, 'unit' => $row->unit_kode, 'tahun' => $row->tahun],
            'versi' => ['id' => $row->id, 'kode' => $row->kode, 'disahkan_pada' => $row->disahkan_pada],
            'kelompok' => $grup->map(fn ($g) => ['kode' => $g->kode, 'nama' => $g->nama,
                'item' => ($peta[$g->id] ?? collect())->map(fn ($i) => array_diff_key((array) $i, ['wbd_kelompok_id' => true]))->all()])->all(),
            'total' => $items->isEmpty() ? '0.00' : (string) BigDecimal::sum(...$items->pluck('biaya'))];
    }
}
