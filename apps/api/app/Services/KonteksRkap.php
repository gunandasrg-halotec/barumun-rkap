<?php

namespace App\Services;

use App\Http\ApiResponse;
use App\Otorisasi\AksesRkap;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

// SRS-07, SRS-11; gunakan transaksi bagi penulis.
final class KonteksRkap
{
    public static function versi(Request $request, string $versi, bool $ubah = false): object
    {
        $query = DB::table('rkap_versi as v')->join('tahun_anggaran as t', 't.id', '=', 'v.tahun_anggaran_id')
            ->select('v.*', 't.tahun');
        if (Str::isUuid($versi)) {
            $query->where('v.id', $versi);
        } else {
            abort_unless(preg_match('/^(v0|R\d+)$/D', $versi), 404);
            $query->where('v.kode', $versi)->orderByDesc('t.tahun');
            if ($request->has('tahun')) {
                $query->where('t.tahun', $request->validate(['tahun' => 'required|integer|between:1900,9999'])['tahun']);
            }
        }
        if ($ubah) {
            $query->lock('for update of v');
        }
        $hasil = $query->first();
        abort_unless($hasil, 404);
        self::periksaKunci($hasil->status, $ubah);

        return $hasil;
    }

    public static function unit(Request $request, string $versi, string $unit, bool $ubah = false): object
    {
        $v = self::versi($request, $versi, $ubah);
        $q = DB::table('rkap_unit')->where('rkap_versi_id', $v->id);
        if (Str::isUuid($unit)) {
            $q->where(fn ($q) => $q->where('id', $unit)
                ->orWhere(fn ($q) => $q->where('unit_ref', $unit)->where('jenis', '!=', 'proyek')));
        } else {
            $q->where('unit_kode', $unit);
        }
        $hasil = $q->first();
        abort_unless($hasil, 404);
        self::periksaUnit($request, $hasil->unit_ref, $ubah);

        return (object) [...(array) $hasil, 'tahun_anggaran_id' => $v->tahun_anggaran_id, 'tahun' => $v->tahun, 'status_versi' => $v->status];
    }

    public static function periksaUnit(Request $request, ?string $unitRef, bool $ubah = false): void
    {
        if (! AksesRkap::boleh($request->user(), 'baca', $unitRef)) {
            throw new HttpResponseException(ApiResponse::error('ERR-AUTH-03', 'Unit di luar cakupan pengguna.', 403));
        }
        abort_if($ubah && ! AksesRkap::boleh($request->user(), 'susun', $unitRef), 403);
    }

    public static function periksaKunci(string $status, bool $ubah): void
    {
        if ($ubah && ! in_array($status, ['draf', 'dikembalikan'], true)) {
            throw new HttpResponseException(ApiResponse::error('ERR-RKP-01', 'Versi anggaran terkunci.', 409));
        }
    }

    // SRS-25: perubahan unit membatalkan hasil validasi sebelumnya.
    public static function tandaiDrafUnit(string $unit): void
    {
        DB::table('rkap_unit')->where('id', $unit)->update(['status_siap' => 'draf', 'hasil_validasi' => null]);
    }

    public static function kolom(?string $oleh = null): array
    {
        return ['id' => (string) Str::orderedUuid(), 'created_at' => now(), 'updated_at' => now(), 'created_by' => $oleh, 'updated_by' => $oleh];
    }
}
