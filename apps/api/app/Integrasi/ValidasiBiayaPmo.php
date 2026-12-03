<?php

namespace App\Integrasi;

// PMO-T-02 / PMO-K-02. Bandingkan hanya biaya dari tahun dan proyek yang sama.
final class ValidasiBiayaPmo
{
    public static function hasil(string $tool, mixed $data, array $args): array
    {
        if (! is_array($data) || ! is_string($data['proyek'] ?? null) || trim($data['proyek']) === ''
            || ($data['tahun'] ?? null) !== $args['tahun']) {
            throw new GalatMcp(502);
        }
        $uang = static fn ($v) => (is_int($v) || is_float($v)) && is_finite($v) && $v >= 0
            && $v <= 99999999999999 && round($v, 2) == $v;
        if ($tool === 'budget_vs_realization') {
            if (! $uang($data['total_biaya_realisasi'] ?? null)) {
                throw new GalatMcp(502);
            }

            return $data;
        }
        if (! $uang($data['total'] ?? null) || ! is_array($data['bulan'] ?? null) || ! array_is_list($data['bulan'])) {
            throw new GalatMcp(502);
        }
        $nilai = [];
        foreach ($data['bulan'] as $r) {
            $m = $r['bulan'] ?? null;
            if (! is_int($m) || $m < 1 || $m > 12 || isset($nilai[$m]) || ! $uang($r['realisasi'] ?? null)) {
                throw new GalatMcp(502);
            }
            $nilai[$m] = (int) round($r['realisasi'] * 100);
        }
        if (array_sum($nilai) !== (int) round($data['total'] * 100)) {
            throw new GalatMcp(502);
        }

        return $data;
    }
}
