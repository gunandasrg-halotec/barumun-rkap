<?php

namespace App\Domain\Hitung;

// ENT-35, BR-STR-01, SRS-09/09a, K-35: master pos anggaran dan pemetaan default kelompok kegiatan.
final class PosAnggaran
{
    /** @var array<string, array{nama: string, golongan: string, ukuran: string}> */
    public const DAFTAR = [
        'P1' => ['nama' => 'Penjualan TBS', 'golongan' => 'pendapatan', 'ukuran' => 'rp_kg'],
        'P2' => ['nama' => 'Pendapatan lain-lain', 'golongan' => 'pendapatan', 'ukuran' => 'rp'],
        'P3' => ['nama' => 'Pendapatan ternak', 'golongan' => 'pendapatan', 'ukuran' => 'rp'],
        'A1' => ['nama' => 'Panen & potong buah', 'golongan' => 'opex_kebun', 'ukuran' => 'rp_kg'],
        'A2' => ['nama' => 'Pengangkutan TBS', 'golongan' => 'opex_kebun', 'ukuran' => 'rp_kg'],
        'A3' => ['nama' => 'Pemupukan', 'golongan' => 'opex_kebun', 'ukuran' => 'rp_ha'],
        'A4' => ['nama' => 'Pemeliharaan tanaman & areal', 'golongan' => 'opex_kebun', 'ukuran' => 'rp_ha'],
        'A5' => ['nama' => 'Infrastruktur kebun', 'golongan' => 'opex_kebun', 'ukuran' => 'rp_ha'],
        'A6' => ['nama' => 'Biaya umum kebun', 'golongan' => 'opex_kebun', 'ukuran' => 'rp_ha'],
        'T' => ['nama' => 'Biaya ternak', 'golongan' => 'opex_ternak', 'ukuran' => 'rp_ekor'],
        'B1' => ['nama' => 'Gaji & tunjangan Head Office', 'golongan' => 'opex_ho', 'ukuran' => 'rp'],
        'B2' => ['nama' => 'Biaya umum & administrasi Head Office', 'golongan' => 'opex_ho', 'ukuran' => 'rp'],
        'B3' => ['nama' => 'Beban bunga & bank', 'golongan' => 'opex_ho', 'ukuran' => 'rp'],
        'C1' => ['nama' => 'Pemeliharaan TBM', 'golongan' => 'capex', 'ukuran' => 'rp_ha'],
        'C2' => ['nama' => 'Bibitan', 'golongan' => 'capex', 'ukuran' => 'rp_pokok'],
        'C3' => ['nama' => 'Tanam ulang', 'golongan' => 'capex', 'ukuran' => 'rp_ha'],
        'C4' => ['nama' => 'Investasi non-tanaman', 'golongan' => 'capex', 'ukuran' => 'rp'],
    ];

    /**
     * SRS-09a: pos anggaran default saat kelompok kegiatan dibuat.
     *
     * S2-24, K-41: pada unit ternak, gaji dan biaya umum adalah biaya ternak — `GSK`/`BUM` di
     * sana memakai pos `T`, bukan `A6`/`A5` seperti di kebun.
     */
    public static function bawaan(string $pusatBiaya, ?string $posKegiatan = null, ?int $kelompokTemplat = null, ?string $jenisUnit = null): ?string
    {
        if ($jenisUnit === 'ternak' && in_array($pusatBiaya, ['GSK', 'BUM'], true)) {
            return 'T';
        }

        return match ($pusatBiaya) {
            'PNN' => 'A1',
            'ANG', 'TRK' => 'A2',
            'TM' => $posKegiatan,
            'GSK' => 'A6',
            'BUM' => $kelompokTemplat === null ? null : (in_array($kelompokTemplat, [4, 5, 6], true) ? 'A5' : 'A6'),
            'TRN' => 'T',
            'HGS' => 'B1',
            'HBU' => 'B2',
            'HBB' => 'B3',
            'TBM1', 'TBM2', 'TBM3' => 'C1',
            'BIB' => 'C2',
            'INV' => 'C3',
            'INN' => 'C4',
            'PDL' => 'P2',
            'PTR' => 'P3',
            default => null,
        };
    }

    /**
     * S2-11, SRS-09a — pos anggaran default sebuah kegiatan Pemeliharaan TM, dari namanya.
     *
     * Aturan S1-01 butir 4: pemupukan dan jangkos ke A3, jalan dan parit ke A5, sisanya (gaji
     * mandor, pemeliharaan tanaman, tunas, lain-lain) ke A4. Hasilnya hanya nilai awal yang
     * dapat diubah ADMIN lewat master kegiatan; kegiatan di luar TM tidak memakainya.
     */
    public static function bawaanKegiatanTm(string $nama): string
    {
        $teks = mb_strtoupper(trim((string) preg_replace('/\s+/u', ' ', $nama)));

        return match (true) {
            // "Memupuk" dan "Pemupukan" sama-sama mengandung "MUPUK"; "Bahan : Urea" tidak,
            // tetapi baris bahan selalu ikut kelompok kegiatan pemupukannya.
            (bool) preg_match('/MUPUK|PUPUK|JANGKOS|JJK|TANDAN KOSONG/u', $teks) => 'A3',
            (bool) preg_match('/JALAN|PARIT|JEMBATAN|GORONG|TITI/u', $teks) => 'A5',
            default => 'A4',
        };
    }

    /** SRS-09/SRS-30: golongan pos anggaran dari pusat biaya, untuk memisah OPEX/CAPEX/pendapatan. */
    public const GOLONGAN_PUSAT = [
        'TM' => 'opex_kebun', 'PNN' => 'opex_kebun', 'ANG' => 'opex_kebun', 'TRK' => 'opex_kebun',
        'GSK' => 'opex_kebun', 'BUM' => 'opex_kebun', 'TRN' => 'opex_ternak',
        'HGS' => 'opex_ho', 'HBU' => 'opex_ho', 'HBB' => 'opex_ho',
        'TBM1' => 'capex', 'TBM2' => 'capex', 'TBM3' => 'capex', 'BIB' => 'capex', 'INV' => 'capex', 'INN' => 'capex',
        'PDL' => 'pendapatan', 'PTR' => 'pendapatan',
    ];

    public static function golonganPusat(string $pusatBiaya): string
    {
        return self::GOLONGAN_PUSAT[$pusatBiaya] ?? 'opex_kebun';
    }

    public static function golongan(?string $pos): ?string
    {
        return self::DAFTAR[$pos]['golongan'] ?? null;
    }

    public static function pendapatan(?string $pos): bool
    {
        return self::golongan($pos) === 'pendapatan';
    }

    /** ERR-RKP-04: pos golongan pendapatan hanya untuk pusat biaya PDL/PTR dan sebaliknya. */
    public static function sesuaiPusat(string $pusatBiaya, ?string $pos): bool
    {
        if ($pos === null) {
            return true;
        }
        if (! isset(self::DAFTAR[$pos])) {
            return false;
        }

        return match ($pusatBiaya) {
            'PDL' => $pos === 'P2',
            'PTR' => $pos === 'P3',
            default => ! self::pendapatan($pos),
        };
    }

    /** @return list<string> kode pos berurutan sesuai BR-STR-01. */
    public static function kode(): array
    {
        return array_keys(self::DAFTAR);
    }
}
