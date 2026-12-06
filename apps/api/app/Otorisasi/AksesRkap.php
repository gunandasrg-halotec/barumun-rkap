<?php

namespace App\Otorisasi;

use App\Models\PenggunaSesi;

// SRS-06, SRS-07, SRS-08, BR-APR-04
final class AksesRkap
{
    public static function boleh(PenggunaSesi $pengguna, string $aksi, ?string $unit = null): bool
    {
        $peran = $pengguna->getRawOriginal('peran') ?? $pengguna->getAttributes()['peran'] ?? null;
        $diCakupan = $pengguna->punyaAksesSemuaUnit()
            || ($unit !== null && in_array($unit, $pengguna->unit_refs ?? [], true));

        return match ($aksi) {
            'baca' => $diCakupan,
            'susun', 'impor', 'usul-revisi' => $diCakupan
                && in_array($peran, ['MANAJER_KEBUN', 'MANAJER_KEUANGAN'], true),
            'areal', 'rkb', 'norma' => $diCakupan && $peran === 'MANAJER_KEBUN',
            // 'pemetaan' (K-39, FR-PDO-06): memindahkan sub-kategori PDO sebuah baris
            // anggaran pada versi Berlaku. Tidak mengubah nilai anggaran (BR-PGU-05).
            'harga', 'asumsi', 'ho', 'biaya-umum', 'investasi', 'ajukan', 'revisi', 'pemetaan' => $peran === 'MANAJER_KEUANGAN',
            'setujui', 'tolak' => in_array($peran, ['DIREKTUR_OPERASIONAL', 'DIREKTUR_KEUANGAN'], true),
            'satuan', 'templat', 'pos-anggaran' => $peran === 'ADMIN',
            'pengaturan', 'lihat-status-integrasi' => in_array($peran, ['ADMIN', 'MANAJER_KEUANGAN'], true),
            default => false,
        };
    }

    public static function kodeGalatPersetujuanSendiri(PenggunaSesi $pengguna, string $pengajuPdoId): ?string
    {
        return $pengguna->pdo_user_id === $pengajuPdoId ? 'ERR-APR-02' : null;
    }
}
