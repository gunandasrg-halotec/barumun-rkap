<?php

namespace App\Auth;

// SRS-06, PRD §4
enum Peran: string
{
    case ManajerKebun = 'MANAJER_KEBUN';
    case ManajerKeuangan = 'MANAJER_KEUANGAN';
    case DirekturOperasional = 'DIREKTUR_OPERASIONAL';
    case DirekturKeuangan = 'DIREKTUR_KEUANGAN';
    case Admin = 'ADMIN';
    case AsistenKebun = 'ASISTEN_KEBUN';
    case Kerani = 'KERANI';
    case StaffKeuangan = 'STAFF_KEUANGAN';
    case StaffPurchasing = 'STAFF_PURCHASING';
    /** Peran khusus RKAP, tidak ada di PDO. Diberikan Admin RKAP lewat tabel `peran_rkap`. */
    case StaffAgronomi = 'STAFF_AGRONOMI';

    /** Peran yang boleh diberikan Admin RKAP sebagai peran tambahan (tidak berasal dari PDO). */
    public const PERAN_TAMBAHAN_RKAP = ['STAFF_AGRONOMI'];

    /**
     * Peran yang di PDO berkedudukan di HO tidak terikat satu kebun, jadi PDO tidak mengirim
     * `unit_ids` untuk mereka. Manajer Kebun termasuk di dalamnya — katalog peran PDO menulis
     * "Berkedudukan di HO, akses semua unit" — dan tanpa ini cakupannya kosong sehingga penyusun
     * utama RKAP tidak dapat membuka unit mana pun. Lihat X-07.
     */
    public function punyaAksesSemuaUnit(): bool
    {
        return match ($this) {
            self::ManajerKebun, self::ManajerKeuangan, self::DirekturOperasional, self::DirekturKeuangan,
            self::Admin, self::StaffKeuangan, self::StaffPurchasing,
            // Staff Agronomi berakses semua unit seperti Manajer Kebun (keputusan pemilik produk 2026-12-14).
            self::StaffAgronomi => true,
            default => false,
        };
    }
}
