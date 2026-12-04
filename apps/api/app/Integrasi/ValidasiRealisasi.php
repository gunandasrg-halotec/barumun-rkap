<?php

namespace App\Integrasi;

use Illuminate\Support\Str;

// MCP-04 / PDO-API-04: jangan terima unit, periode, atau subtotal ganda di luar kontrak.
final class ValidasiRealisasi
{
    public static function pdo(array $rows, array $argumen): array
    {
        $ada = [];
        $hasil = [];
        foreach ($rows as $r) {
            $unit = $r['unit_id'] ?? null;
            $sub = $r['subcategory_id'] ?? null;
            $bulan = $r['month'] ?? null;
            if (! is_array($r) || ! in_array($unit, $argumen['units'], true) || ! is_string($sub) || ! Str::isUuid($sub)
                || ! is_int($bulan) || $bulan < $argumen['month_from'] || $bulan > $argumen['month_to']
                || ! is_string($r['unit_code'] ?? null) || trim($r['unit_code']) === '' || isset($ada[$unit][$sub][$bulan])) {
                throw new GalatMcp(502);
            }
            $ada[$unit][$sub][$bulan] = true;
            $nilai = [];
            foreach (['diajukan', 'final', 'realisasi'] as $field) {
                if (! array_key_exists($field, $r) || (! is_int($r[$field]) && $r[$field] !== null)) {
                    throw new GalatMcp(502);
                }
                $nilai[$field] = $r[$field];
            }
            // PDO-MCP-03 / MCP-04: `ditransfer` adalah field tambahan. Toleran sebelum X-01 rilis —
            // bila tidak ada di respons PDO, nilainya `null` dan layar menulis "—" (SRS-31).
            if (array_key_exists('ditransfer', $r) && ! is_int($r['ditransfer']) && $r['ditransfer'] !== null) {
                throw new GalatMcp(502);
            }
            $nilai['ditransfer'] = $r['ditransfer'] ?? null;
            // `ditransfer` tidak boleh melebihi pengajuan final (PDO-MCP-03).
            if (is_int($nilai['ditransfer']) && is_int($nilai['final']) && $nilai['ditransfer'] > $nilai['final']) {
                throw new GalatMcp(502);
            }
            $hasil[] = ['unit_id' => $unit, 'unit_code' => $r['unit_code'], 'subcategory_id' => $sub,
                'month' => $bulan, ...$nilai];
        }

        return $hasil;
    }
}
