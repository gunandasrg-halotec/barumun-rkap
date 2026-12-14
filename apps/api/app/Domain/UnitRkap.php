<?php

namespace App\Domain;

/**
 * S2-15, BR-TRK-01, K-36 — satu tempat untuk menentukan jenis unit dari kode PDO.
 *
 * Kode unit PDO dicocokkan tanpa memandang huruf besar/kecil: PDO menulis `KP-TERNAK` dan
 * `SS-RPL`, sedangkan dokumen menulis `KP-Ternak`. Aturan yang sama ditulis ulang di web pada
 * `apps/web/src/unit.ts`; keduanya harus berubah bersama.
 */
final class UnitRkap
{
    /**
     * K-44: unit PDO yang bukan unit RKAP. SS-RPL adalah proyek tanam ulang Sosa yang berakhir
     * 31 Des 2026; TBM I Sosa dianggarkan di unit SS. Unit ini tetap ada di PDO, tetapi tidak
     * ditawarkan di daftar unit, profil, atau pembuatan versi RKAP.
     */
    public const BUKAN_UNIT_RKAP = ['SS-RPL'];

    /** K-44: apakah unit PDO ini dipakai di RKAP. */
    public static function dipakaiRkap(string $kode): bool
    {
        return ! in_array(strtoupper(trim($kode)), self::BUKAN_UNIT_RKAP, true);
    }

    /** @return 'ho'|'ternak'|'proyek'|'kebun' */
    public static function jenis(string $kode): string
    {
        $kode = strtoupper(trim($kode));

        return match (true) {
            $kode === 'HO' => 'ho',
            str_ends_with($kode, '-TERNAK') => 'ternak',
            str_ends_with($kode, '-RPL'), str_starts_with($kode, 'RPL-') => 'proyek',
            default => 'kebun',
        };
    }

    /**
     * Unit penghasil TBS: bukan HO, bukan unit ternak, bukan proyek tanam ulang.
     * Hanya unit seperti ini yang memakai harga TBS dan target potongan sortasi (ENT-14, K-37).
     *
     * @param  string|null  $jenis  jenis yang sudah tersimpan di `rkap_unit`, bila ada
     */
    public static function penghasilTbs(string $kode, ?string $jenis = null): bool
    {
        return ($jenis ?? self::jenis($kode)) === 'kebun';
    }

    /**
     * Apakah satu kebun punya unit penghasil TBS yang aktif — dasar tampil/tidaknya harga TBS.
     *
     * @param  list<array{code: string, is_active?: bool}>  $units  daftar unit kebun dari PDO
     */
    public static function kebunPenghasilTbs(array $units): bool
    {
        foreach ($units as $unit) {
            if (($unit['is_active'] ?? true) && self::penghasilTbs($unit['code'])) {
                return true;
            }
        }

        return false;
    }
}
