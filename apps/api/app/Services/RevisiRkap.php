<?php

namespace App\Services;

use App\Domain\Hitung\BandingAnggaran;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

// API-54/55, BR-REV-01/02, CALC-09.
final class RevisiRkap
{
    public function buat(Request $request, string $versi, string $alasan): array
    {
        return DB::transaction(function () use ($request, $versi, $alasan): array {
            $asal = KonteksRkap::versi($request, $versi);
            $tahun = DB::table('tahun_anggaran')->where('id', $asal->tahun_anggaran_id)->lockForUpdate()->first();
            $asal = DB::table('rkap_versi')->where('id', $asal->id)->lockForUpdate()->first();
            abort_unless($tahun->status === 'dibuka' && $asal?->status === 'disahkan', 409, 'Revisi harus berasal dari versi berlaku pada tahun anggaran terbuka.');
            $terakhir = DB::table('rkap_versi')->where('tahun_anggaran_id', $tahun->id)->where('kode', 'like', 'R%')->pluck('kode')
                ->max(fn (string $kode) => (int) substr($kode, 1)) ?? 0;
            $oleh = $request->user()->pdo_user_id;
            $baru = [...KonteksRkap::kolom($oleh), 'tahun_anggaran_id' => $tahun->id, 'kode' => 'R'.($terakhir + 1),
                'status' => 'draf', 'alasan_revisi' => $alasan, 'induk_versi_id' => $asal->id];
            DB::table('rkap_versi')->insert($baru);
            $this->salinAnggaran($asal->id, $baru['id'], $oleh);
            AuditLog::append('rkap_versi', $baru['id'], 'revisi', null, $baru, $oleh, $request->ip());

            return ['versi' => self::metadata((object) [...$baru, 'tahun' => $tahun->tahun])];
        });
    }

    private function salinAnggaran(string $asal, string $baru, string $oleh): void
    {
        $unit = $this->salin('rkap_unit', 'rkap_versi_id', [$asal => $baru], $oleh,
            fn () => ['status_siap' => 'draf', 'hasil_validasi' => null]);
        $pusat = $this->salin('pusat_biaya', 'rkap_unit_id', $unit, $oleh);
        $kelompok = $this->salin('kelompok_kegiatan', 'pusat_biaya_id', $pusat, $oleh);
        $induk = [];
        $baris = $this->salin('baris_rincian', 'kelompok_id', $kelompok, $oleh, function ($r) use (&$induk): array {
            if ($r->induk_upah_id !== null) {
                $induk[$r->id] = $r->induk_upah_id;
            }

            return ['asal_baris_id' => $r->asal_baris_id ?? $r->id, 'induk_upah_id' => null];
        });
        foreach ($induk as $id => $upah) {
            DB::table('baris_rincian')->where('id', $baris[$id])->update(['induk_upah_id' => $baris[$upah]]);
        }
        $this->salin('baris_bulan', 'baris_id', $baris, $oleh);
        $this->salin('rkb', 'rkap_unit_id', $unit, $oleh);
        $this->salin('produksi_rencana', 'rkap_unit_id', $unit, $oleh);
        $proyek = $this->salin('proyek_tanam_ulang', 'rkap_versi_id', [$asal => $baru], $oleh,
            fn ($r) => ['rkap_unit_id' => $unit[$r->rkap_unit_id]]);
        $wbd = $this->salin('wbd_kelompok', 'proyek_id', $proyek, $oleh);
        $this->salin('wbd_item', 'wbd_kelompok_id', $wbd, $oleh);
    }

    private function salin(string $tabel, string $kunci, array $induk, string $oleh, ?callable $ubah = null): array
    {
        $peta = [];
        foreach (array_chunk(array_keys($induk), 1000) as $id) {
            DB::table($tabel)->whereIn($kunci, $id)->orderBy('id')->chunk(500, function ($lama) use ($tabel, $kunci, $induk, $oleh, $ubah, &$peta): void {
                $baru = $lama->map(function ($r) use ($kunci, $induk, $oleh, $ubah, &$peta): array {
                    $identitas = KonteksRkap::kolom($oleh);
                    $peta[$r->id] = $identitas['id'];

                    return [...(array) $r, ...$identitas, $kunci => $induk[$r->$kunci], ...($ubah ? $ubah($r) : [])];
                });
                DB::table($tabel)->insert($baru->all());
            });
        }

        return $peta;
    }

    public function banding(Request $request, string $a, string $b, string $tingkat): array
    {
        $lama = KonteksRkap::versi($request, $a);
        $baru = KonteksRkap::versi($request, $b);
        $data = $this->baris($request, array_unique([$lama->id, $baru->id]));

        $awal = $data->get($lama->id, collect());
        $akhir = $data->get($baru->id, collect());
        $lintas = $tingkat === 'baris' && $lama->tahun !== $baru->tahun;
        $bersama = $lintas ? array_flip(array_intersect($awal->pluck('baris')->all(), $akhir->pluck('baris')->all())) : null;

        return ['lama' => self::metadata($lama), 'baru' => self::metadata($baru), 'tingkat' => $tingkat,
            'baris' => BandingAnggaran::banding(BandingAnggaran::agregat($awal, $tingkat, $bersama),
                BandingAnggaran::agregat($akhir, $tingkat, $bersama))];
    }

    private function baris(Request $request, array $versi): Collection
    {
        $unit = function () use ($request, $versi): Builder {
            $query = DB::table('rkap_unit as u')->whereIn('u.rkap_versi_id', $versi);
            if (! $request->user()->punyaAksesSemuaUnit()) {
                $query->whereIn('u.unit_ref', $request->user()->unit_refs ?? []);
            }

            return $query;
        };
        $rincian = $unit()->join('pusat_biaya as p', 'p.rkap_unit_id', '=', 'u.id')
            ->join('kelompok_kegiatan as g', 'g.pusat_biaya_id', '=', 'p.id')
            ->join('baris_rincian as b', 'b.kelompok_id', '=', 'g.id')
            ->selectRaw("u.rkap_versi_id, u.unit_kode, p.kode as pusat, p.nama as pusat_nama,
                COALESCE(g.templat_kelompok_kode, g.no::text || ':' || g.nama) as kelompok, g.nama as kelompok_nama,
                COALESCE(b.asal_baris_id, b.id)::text as baris, b.kegiatan_id, b.bahan_id, b.uraian, b.subkategori_ref, b.subkategori_nama, b.total");
        $wbd = $unit()->join('proyek_tanam_ulang as p', 'p.rkap_unit_id', '=', 'u.id')
            ->join('wbd_kelompok as g', 'g.proyek_id', '=', 'p.id')
            ->join('wbd_item as i', 'i.wbd_kelompok_id', '=', 'g.id')
            ->where('g.dihapus', false)->where('i.dihapus', false)
            ->selectRaw("u.rkap_versi_id, u.unit_kode, 'INV' as pusat, 'Investasi/Tanam Ulang' as pusat_nama,
                g.kode as kelompok, g.nama as kelompok_nama, g.kode || ':' || i.kode as baris, null as kegiatan_id, null as bahan_id, i.uraian, i.subkategori_ref,
                null as subkategori_nama, i.biaya as total");

        return $rincian->unionAll($wbd)->get()->groupBy('rkap_versi_id');
    }

    public static function metadata(object $versi): array
    {
        return array_intersect_key((array) $versi, array_flip([
            'id', 'kode', 'status', 'tahun', 'alasan_revisi', 'induk_versi_id', 'disahkan_pada',
        ]));
    }
}
