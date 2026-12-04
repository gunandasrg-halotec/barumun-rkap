<?php

namespace App\Integrasi;

// SRS-21, PNN-T-04, PNN-K-01/04/05: tolak data lintas unit, periode, dan angka palsu.
final class KontrakPanen
{
    public const UNIT = ['KP' => 'Kota Pinang', 'BN' => 'Binanga', 'JM' => 'Janji Matogu', 'SS' => 'Sosa'];

    public const TOOLS = ['get_realisasi_bulanan', 'get_production_summary', 'get_harga_tbs_trend', 'get_pemeliharaan_vs_rencana'];

    public static function argumen(string $tool, array $a): bool
    {
        if ($tool === 'get_realisasi_bulanan') {
            return count($a) === 2 && is_string($a['unit'] ?? null) && isset(self::UNIT[$a['unit']]) && is_int($a['tahun'] ?? null)
                && $a['tahun'] >= 2020 && $a['tahun'] <= 2100;
        }
        $harga = $tool === 'get_harga_tbs_trend';

        return count($a) === ($harga ? 4 : 3) && is_string($a['kebun'] ?? null) && isset(self::UNIT[$a['kebun']])
            && self::tanggal($a['start_date'] ?? null) && self::tanggal($a['end_date'] ?? null)
            && $a['start_date'] <= $a['end_date'] && (! $harga || ($a['granularity'] ?? '') === 'month');
    }

    private static function tanggal(mixed $s): bool
    {
        return is_string($s) && preg_match('/\A(20\d\d|2100)-(\d\d)-(\d\d)\z/', $s, $m)
            && (int) $m[1] >= 2020 && checkdate((int) $m[2], (int) $m[3], (int) $m[1]);
    }

    private static function cek(bool $ok): void
    {
        if (! $ok) {
            throw new GalatMcp(502);
        }
    }

    /** PNN-T-04 (K-37): kg_kirim, potongan_kg, potongan_persen — opsional dan saling konsisten. */
    private static function sortasi(array $r): bool
    {
        foreach (['kg_kirim', 'potongan_kg'] as $field) {
            $v = $r[$field] ?? null;
            if ($v !== null && (! is_int($v) || $v < 0)) {
                return false;
            }
        }
        $persen = $r['potongan_persen'] ?? null;
        if ($persen !== null && (! is_int($persen) && ! is_float($persen) || ! is_finite((float) $persen) || $persen < 0 || $persen > 100)) {
            return false;
        }
        $kirim = $r['kg_kirim'] ?? null;
        $potongan = $r['potongan_kg'] ?? null;
        if ($kirim === null || $potongan === null) {
            return true;
        }
        if ($potongan > $kirim) {
            return false;
        }
        $netto = $r['kg_netto'] ?? null;

        return $netto === null || $kirim - $potongan === $netto;
    }

    public static function hasil(string $tool, mixed $d, array $a): array
    {
        $bulanan = $tool === 'get_realisasi_bulanan';
        [$kunci, $angka] = match ($tool) {
            'get_realisasi_bulanan' => ['bulan', ['kg_netto', 'janjang', 'hari_panen', 'bjr', 'pendapatan_sp', 'harga_rata_kg', 'trip_pks']],
            'get_production_summary' => ['per_kebun', ['total_ton', 'total_janjang', 'hari_panen', 'avg_kg_per_tandan', 'pendapatan_tbs_rp']],
            'get_harga_tbs_trend' => ['harga_realisasi', ['harga_rata2_kg']],
            'get_pemeliharaan_vs_rencana' => ['rencana', ['target', 'realisasi', 'pct_tercapai', 'hk_realisasi']],
        };
        self::cek(is_array($d[$kunci] ?? null) && array_is_list($d[$kunci]));
        if ($bulanan) {
            self::cek(($d['unit_kode'] ?? null) === $a['unit'] && ($d['tahun'] ?? null) === $a['tahun']
                && is_string($d['unit_id'] ?? null) && $d['unit_id'] !== '' && is_string($d['dihitung_pada'] ?? null)
                && strtotime($d['dihitung_pada']) !== false);
        } else {
            self::cek(($d['periode']['start_date'] ?? null) === $a['start_date'] && ($d['periode']['end_date'] ?? null) === $a['end_date']);
        }
        $seen = [];
        foreach ($d[$kunci] as $r) {
            self::cek(is_array($r));
            if ($bulanan) {
                $m = $r['bulan'] ?? null;
                self::cek(is_int($m) && $m >= 1 && $m <= 12 && ! isset($seen[$m]));
                $seen[$m] = true;
            } else {
                self::cek(is_string($r['kebun'] ?? null) && strcasecmp($r['kebun'], self::UNIT[$a['kebun']]) === 0);
            }
            if ($tool === 'get_harga_tbs_trend') {
                $t = $r['periode'] ?? null;
                self::cek(self::tanggal($t) && $t >= $a['start_date'] && $t <= $a['end_date'] && ! isset($seen[$t]));
                $seen[$t] = true;
            }
            if ($tool === 'get_pemeliharaan_vs_rencana') {
                foreach (['rkp_id', 'pekerjaan', 'periode'] as $field) {
                    self::cek(is_string($r[$field] ?? null));
                }
                self::cek(array_key_exists('blok', $r) && ($r['blok'] === null || is_string($r['blok'])));
            }
            foreach ($angka as $field) {
                self::cek(array_key_exists($field, $r));
                $v = $r[$field];
                self::cek($v === null || ((is_int($v) || is_float($v)) && is_finite($v) && $v >= 0));
                if ($bulanan && $field !== 'bjr') {
                    self::cek($v === null || is_int($v));
                }
            }
            // K-37 / PNN-T-04: berat kirim dan potongan sortasi dari SP PKS — field tambahan,
            // opsional sampai X-02 rilis. `kg_netto = kg_kirim − potongan_kg`.
            if ($bulanan) {
                self::cek(self::sortasi($r));
            }
        }
        self::cek($tool !== 'get_production_summary' || count($d[$kunci]) <= 1);

        return $d[$kunci];
    }
}
