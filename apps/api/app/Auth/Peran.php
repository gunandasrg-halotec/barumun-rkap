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

    public function punyaAksesSemuaUnit(): bool
    {
        return match ($this) {
            self::ManajerKeuangan, self::DirekturOperasional, self::DirekturKeuangan, self::Admin, self::StaffKeuangan, self::StaffPurchasing => true,
            default => false,
        };
    }
}
