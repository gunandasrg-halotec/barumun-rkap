<?php

namespace App\Integrasi;

use Brick\Math\BigDecimal;
use Brick\Math\Exception\MathException;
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
                if (! array_key_exists($field, $r) || (! is_numeric($r[$field]) && $r[$field] !== null)) {
                    throw new GalatMcp(502);
                }
                try {
                    $nilai[$field] = $r[$field] === null ? null : BigDecimal::of($r[$field])->toInt();
                } catch (MathException) {
                    throw new GalatMcp(502);
                }
            }
            $hasil[] = ['unit_id' => $unit, 'unit_code' => $r['unit_code'], 'subcategory_id' => $sub,
                'month' => $bulan, ...$nilai];
        }

        return $hasil;
    }
}
