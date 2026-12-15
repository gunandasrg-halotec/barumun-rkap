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
            // Staff Agronomi (peran tambahan RKAP, keputusan pemilik produk 2026-12-14) berwenang sama
            // dengan Manajer Kebun pada unit yang ditetapkan Admin RKAP, kecuali memberi persetujuan.
            'susun', 'impor', 'usul-revisi' => $diCakupan
                && in_array($peran, ['MANAJER_KEBUN', 'STAFF_AGRONOMI', 'MANAJER_KEUANGAN'], true),
            'areal', 'rkb', 'norma' => $diCakupan && in_array($peran, ['MANAJER_KEBUN', 'STAFF_AGRONOMI'], true),
            // 'pemetaan' (K-39, FR-PDO-06): memindahkan sub-kategori PDO sebuah baris
            // anggaran pada versi Berlaku. Tidak mengubah nilai anggaran (BR-PGU-05).
            // 'pemetaan-draf' (FR-IMP-05): melengkapi sub-kategori PDO pada versi draf per kebun.
            'pemetaan-draf' => in_array($peran, ['MANAJER_KEUANGAN', 'STAFF_KEUANGAN'], true),
            'harga', 'asumsi', 'ho', 'biaya-umum', 'investasi', 'ajukan', 'revisi', 'pemetaan' => $peran === 'MANAJER_KEUANGAN',
            'setujui', 'tolak' => in_array($peran, ['DIREKTUR_OPERASIONAL', 'DIREKTUR_KEUANGAN'], true),
            'satuan', 'templat', 'pos-anggaran', 'pengguna' => $peran === 'ADMIN',
            'pengaturan', 'lihat-status-integrasi' => in_array($peran, ['ADMIN', 'MANAJER_KEUANGAN'], true),
            default => false,
        };
    }

    public static function kodeGalatPersetujuanSendiri(PenggunaSesi $pengguna, string $pengajuPdoId): ?string
    {
        return $pengguna->pdo_user_id === $pengajuPdoId ? 'ERR-APR-02' : null;
    }
}
