<?php

namespace App\Services;

use App\Http\ApiResponse;
use App\Integrasi\McpClient;
use App\Otorisasi\AksesRkap;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * FR-PDO-06, BR-PGU-05, SRS-38, CALC-11, K-39 — menyambungkan sub-kategori PDO ke
 * anggaran pada versi **Berlaku**.
 *
 * Ini satu-satunya perubahan yang boleh menyentuh versi yang sudah disahkan selain
 * pengesahan itu sendiri, dan hanya untuk kolom `subkategori_ref`/`subkategori_nama`
 * pada ENT-07. Kolom lain tetap melewati KonteksRkap::periksaKunci() dan menghasilkan
 * `ERR-RKP-01`.
 *
 * Batasnya ada di BR-PGU-05: pemetaan **memindahkan** pagu, tidak pernah menciptakannya.
 * Total anggaran unit per bulan sebelum dan sesudah wajib sama persis; bila berbeda,
 * transaksi dibatalkan. Biaya yang memang tidak dianggarkan tetap menuntut revisi RKAP.
 */
final class PemetaanSubkategori
{
    private const MIN_ALASAN = 10;

    public function __construct(private McpClient $mcp, private PaguRkap $pagu) {}

    /** API-33 — isi layar: sub-kategori yang belum punya pagu + baris anggaran unit. */
    public function layar(Request $request, int $tahun, string $unit): array
    {
        $this->periksaPeran($request);
        $versi = $this->versiBerlaku($tahun);
        $rkapUnit = $this->unit($request, $versi, $unit);

        $subkategori = $this->mcp->panggil('list_subcategories', ['include_inactive' => false])['data'];
        $ref = $this->refEfektif($rkapUnit);
        $berpagu = DB::table('pagu')->where('rkap_versi_id', $versi->id)
            ->where('unit_ref', $ref)->distinct()->pluck('subkategori_ref')->all();

        return [
            'versi' => (array) $versi,
            'unit' => ['id' => $rkapUnit->id, 'unit_ref' => $ref, 'unit_kode' => $rkapUnit->unit_kode],
            'belum_dianggarkan' => array_values(array_filter(
                $subkategori,
                fn (array $sub): bool => ! in_array($sub['id'], $berpagu, true),
            )),
            'baris' => $this->baris($rkapUnit->id, collect($subkategori)->pluck('category.name', 'id')),
        ];
    }

    /** API-35 — pratinjau dampak tanpa menyimpan. */
    public function dampak(Request $request, string $barisId, string $tujuan): array
    {
        $this->periksaPeran($request);
        [$versi, $rkapUnit, $baris] = $this->konteks($request, $barisId);

        return $this->ringkasDampak($versi, $rkapUnit, $baris, $this->namaSubkategori($tujuan), $tujuan);
    }

    /** API-34 — pindahkan sub-kategori satu baris anggaran; pagu dihitung ulang. */
    public function pindahkan(Request $request, string $barisId, string $tujuan, string $alasan): array
    {
        $this->periksaPeran($request);

        if (mb_strlen(trim($alasan)) < self::MIN_ALASAN) {
            $this->galat('ERR-PMT-03', 'Alasan pemetaan ulang wajib diisi, minimal '.self::MIN_ALASAN.' karakter.', 422);
        }

        $nama = $this->namaSubkategori($tujuan);
        $oleh = $request->user()->pdo_user_id;

        return DB::transaction(function () use ($request, $barisId, $tujuan, $nama, $alasan, $oleh): array {
            [$versi, $rkapUnit, $baris] = $this->konteks($request, $barisId, kunci: true);

            if ($baris->subkategori_ref === $tujuan) {
                $this->galat('ERR-PMT-03', 'Baris ini sudah memakai sub-kategori tersebut.', 422);
            }

            $sebelum = $this->totalPerBulan($versi->id, $rkapUnit->unit_ref);
            $dampak = $this->ringkasDampak($versi, $rkapUnit, $baris, $nama, $tujuan);

            DB::table('baris_rincian')->where('id', $baris->id)->update([
                'subkategori_ref' => $tujuan,
                'subkategori_nama' => $nama,
                'updated_at' => now(),
                'updated_by' => $oleh,
            ]);

            $sesudah = $this->pagu->hitungUlang($versi, $rkapUnit->unit_ref, $oleh);

            // BR-PGU-05: memindahkan pagu, bukan menciptakannya.
            if ($sebelum !== $sesudah) {
                $this->galat(
                    'ERR-PMT-02',
                    'Pemetaan ulang mengubah total anggaran unit, sehingga dibatalkan.',
                    409,
                    ['sebelum' => $sebelum, 'sesudah' => $sesudah],
                );
            }

            AuditLog::append(
                objekJenis: 'baris_rincian',
                objekId: $baris->id,
                aksi: 'pemetaan_subkategori',
                sebelum: ['subkategori_ref' => $baris->subkategori_ref, 'subkategori_nama' => $baris->subkategori_nama],
                sesudah: ['subkategori_ref' => $tujuan, 'subkategori_nama' => $nama, 'alasan' => trim($alasan)],
                oleh: $oleh,
                ip: $request->ip(),
            );

            return [...$dampak, 'total_unit_per_bulan' => $sesudah];
        });
    }

    /** @return array<int,array<string,mixed>> */
    private function baris(string $rkapUnitId, Collection $kategoriDari): array
    {
        return DB::table('baris_rincian as b')
            ->join('kelompok_kegiatan as g', 'g.id', '=', 'b.kelompok_id')
            ->join('pusat_biaya as p', 'p.id', '=', 'g.pusat_biaya_id')
            ->where('p.rkap_unit_id', $rkapUnitId)
            ->leftJoin('baris_bulan as m', 'm.baris_id', '=', 'b.id')
            ->groupBy('b.id', 'p.nama', 'p.kode', 'g.nama', 'b.uraian', 'b.subkategori_ref', 'b.subkategori_nama')
            ->orderBy('p.kode')->orderBy('g.nama')->orderBy('b.uraian')
            ->selectRaw('b.id, p.kode as pusat_biaya_kode, p.nama as pusat_biaya, g.nama as kelompok, b.uraian,'
                .' b.subkategori_ref, b.subkategori_nama, COALESCE(SUM(m.nilai), 0) as setahun')
            ->get()->map(fn (object $r): array => [...(array) $r, 'setahun' => (int) $r->setahun,
                'kategori_nama' => $r->subkategori_ref ? ($kategoriDari[$r->subkategori_ref] ?? null) : null])->all();
    }

    /** @return array{0:object,1:object,2:object} */
    private function konteks(Request $request, string $barisId, bool $kunci = false): array
    {
        abort_unless(Str::isUuid($barisId), 404);

        $baris = DB::table('baris_rincian as b')
            ->join('kelompok_kegiatan as g', 'g.id', '=', 'b.kelompok_id')
            ->join('pusat_biaya as p', 'p.id', '=', 'g.pusat_biaya_id')
            ->join('rkap_unit as u', 'u.id', '=', 'p.rkap_unit_id')
            ->join('rkap_versi as v', 'v.id', '=', 'u.rkap_versi_id')
            ->join('tahun_anggaran as t', 't.id', '=', 'v.tahun_anggaran_id')
            ->where('b.id', $barisId)
            ->select('b.id', 'b.uraian', 'b.subkategori_ref', 'b.subkategori_nama',
                'u.id as rkap_unit_id', 'u.unit_ref', 'u.unit_kode', 'u.jenis',
                'v.id as versi_id', 'v.kode as versi_kode', 'v.status', 'v.disahkan_pada', 't.tahun')
            ->first();
        abort_unless($baris, 404);

        if ($baris->status !== 'disahkan') {
            $this->galat('ERR-PMT-01', 'Layar ini hanya untuk versi RKAP yang sedang Berlaku; versi draf diubah lewat layar Rincian.', 409);
        }

        KonteksRkap::periksaUnit($request, $baris->unit_ref);

        $versi = (object) ['id' => $baris->versi_id, 'kode' => $baris->versi_kode,
            'disahkan_pada' => $baris->disahkan_pada, 'tahun' => $baris->tahun];

        if ($kunci) {
            DB::table('rkap_versi')->where('id', $versi->id)->lockForUpdate()->first();
        }

        $unit = (object) ['id' => $baris->rkap_unit_id, 'unit_ref' => $baris->unit_ref,
            'unit_kode' => $baris->unit_kode, 'jenis' => $baris->jenis];
        // Pagu unit proyek tanam ulang tercatat atas unit PDO pengendalinya (CALC-08),
        // jadi hitung ulang dan invarian harus memakai ref itu, bukan unit_ref proyek.
        $unit->unit_ref = $this->refEfektif($unit);

        return [$versi, $unit, $baris];
    }

    /** @return array<string,mixed> */
    private function ringkasDampak(object $versi, object $unit, object $baris, string $nama, string $tujuan): array
    {
        $nilai = $this->nilaiBaris($baris->id);

        return [
            'baris' => ['id' => $baris->id, 'uraian' => $baris->uraian, 'setahun' => array_sum($nilai), 'bulan' => $nilai],
            'asal' => $this->paguSub($versi->id, $unit->unit_ref, $baris->subkategori_ref, $baris->subkategori_nama, -1, $nilai),
            'tujuan' => $this->paguSub($versi->id, $unit->unit_ref, $tujuan, $nama, 1, $nilai),
        ];
    }

    /**
     * @param  array<int,int>  $nilai
     * @return array<string,mixed>
     */
    private function paguSub(string $versiId, string $unitRef, ?string $sub, ?string $nama, int $arah, array $nilai): array
    {
        $sekarang = $sub === null ? 0 : (int) DB::table('pagu')->where('rkap_versi_id', $versiId)
            ->where('unit_ref', $unitRef)->where('subkategori_ref', $sub)->sum('nilai');

        return [
            'subkategori_ref' => $sub,
            'subkategori_nama' => $nama,
            'setahun_sebelum' => $sekarang,
            'setahun_sesudah' => $sekarang + $arah * array_sum($nilai),
        ];
    }

    /** @return array<int,int> */
    private function nilaiBaris(string $barisId): array
    {
        $nilai = DB::table('baris_bulan')->where('baris_id', $barisId)->pluck('nilai', 'bulan');

        return array_combine(range(1, 12), array_map(fn (int $b): int => (int) ($nilai[$b] ?? 0), range(1, 12)));
    }

    /** @return array<int,int> */
    private function totalPerBulan(string $versiId, string $unitRef): array
    {
        $nilai = DB::table('pagu')->where('rkap_versi_id', $versiId)->where('unit_ref', $unitRef)
            ->groupBy('bulan')->selectRaw('bulan, SUM(nilai) as total')->get()->pluck('total', 'bulan');

        return array_combine(range(1, 12), array_map(fn (int $b): int => (int) ($nilai[$b] ?? 0), range(1, 12)));
    }

    private function namaSubkategori(string $tujuan): string
    {
        abort_unless(Str::isUuid($tujuan), 422);

        $sub = collect($this->mcp->panggil('list_subcategories', ['include_inactive' => false])['data'])
            ->firstWhere('id', $tujuan);

        if (! $sub) {
            $this->galat('ERR-PMT-03', 'Sub-kategori PDO tidak aktif atau tidak ditemukan.', 422);
        }

        return $sub['name'];
    }

    private function versiBerlaku(int $tahun): object
    {
        $versi = PublikasiRkap::berlaku($tahun);

        if (! $versi) {
            $this->galat('ERR-PMT-01', "Belum ada RKAP $tahun versi Berlaku, sehingga belum ada pagu untuk dipetakan.", 409);
        }

        return $versi;
    }

    private function unit(Request $request, object $versi, string $unit): object
    {
        $query = DB::table('rkap_unit')->where('rkap_versi_id', $versi->id);
        Str::isUuid($unit)
            ? $query->where(fn ($q) => $q->where('id', $unit)->orWhere('unit_ref', $unit))
            : $query->where('unit_kode', strtoupper($unit));
        $hasil = $query->first();
        abort_unless($hasil, 404);
        KonteksRkap::periksaUnit($request, $hasil->unit_ref);

        return $hasil;
    }

    /** CALC-08: unit proyek memakai `unit_pdo_pengendali_ref` sebagai pemilik pagu. */
    private function refEfektif(object $rkapUnit): string
    {
        if (($rkapUnit->jenis ?? null) !== 'proyek') {
            return $rkapUnit->unit_ref;
        }

        return DB::table('proyek_tanam_ulang')->where('rkap_unit_id', $rkapUnit->id)
            ->value('unit_pdo_pengendali_ref') ?? $rkapUnit->unit_ref;
    }

    private function periksaPeran(Request $request): void
    {
        if (! AksesRkap::boleh($request->user(), 'pemetaan')) {
            $this->galat('ERR-AUTH-02', 'Hanya Manajer Keuangan yang dapat memetakan ulang sub-kategori PDO.', 403);
        }
    }

    /** @param array<string,mixed> $detail */
    private function galat(string $kode, string $pesan, int $status, array $detail = []): never
    {
        throw new HttpResponseException(ApiResponse::error($kode, $pesan, $status, $detail));
    }
}
