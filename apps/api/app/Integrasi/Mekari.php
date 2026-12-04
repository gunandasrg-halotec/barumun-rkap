<?php

namespace App\Integrasi;

// MCP-13: jangan menyimpan rekening koran/transaksi mentah di cache atau snapshot.
final class Mekari
{
    public const AKUN = 'accounts_list';

    public const MUTASI = 'general_ledger_get_api_v1_general_ledger';

    /** ENT-32, K-36: jenis pemetaan ↔ pos anggaran (BR-STR-01). */
    public const POS = [
        'pendapatan_tbs' => 'P1',
        'pendapatan_lain' => 'P2',
        'pendapatan_ternak' => 'P3',
        'beban_bunga' => 'B3',
    ];

    /** ENT-30: jenis pemetaan ↔ jenis snapshot realisasi. */
    public const SNAPSHOT = [
        'pendapatan_tbs' => 'pendapatan_transfer',
        'pendapatan_lain' => 'pendapatan_lain',
        'pendapatan_ternak' => 'pendapatan_ternak',
        'beban_bunga' => 'beban_bunga',
    ];

    public static function hasil(string $tool, mixed $data, array $args): array
    {
        if ($tool === self::AKUN) {
            $rows = $data['accounts'] ?? null;
            if (! is_array($rows) || ! array_is_list($rows) || ($data['total_count'] ?? null) !== count($rows)) {
                throw new GalatMcp(502);
            }
            $hasil = [];
            foreach ($rows as $r) {
                if (! is_int($r['id'] ?? null) || ! is_string($r['name'] ?? null) || ! is_string($r['number'] ?? null)) {
                    throw new GalatMcp(502);
                }
                if (! ($r['is_parent'] ?? false) && $r['number'] !== '' && ($r['currency_code'] ?? null) === 'IDR') {
                    $hasil[] = ['id' => (string) $r['id'], 'kode' => $r['number'], 'nama' => $r['name']];
                }
            }

            return $hasil;
        }
        $ledger = $data['general_ledger'] ?? [];
        $rows = $ledger['report']['accounts'] ?? null;
        if (($ledger['header']['period'] ?? null) !== $args['start_date'].' - '.$args['end_date']
            || ($ledger['header']['currency'] ?? null) !== '(in IDR)' || ! is_array($rows) || ! array_is_list($rows)) {
            throw new GalatMcp(502);
        }
        $hasil = [];
        foreach ($rows as $r) {
            if (! preg_match('/^\(([^)]+)\)/', $r['subheader'] ?? '', $m) || isset($hasil[$m[1]])
                || ! is_array($r['content'] ?? null) || ! array_is_list($r['content'])) {
                throw new GalatMcp(502);
            }
            $hasil[$m[1]] = 0;
            foreach ($r['content'] as $row) {
                $tx = $row['transaction'] ?? [];
                if (! is_numeric($tx['credit_raw'] ?? null) || ! is_numeric($tx['debit_raw'] ?? null)) {
                    throw new GalatMcp(502);
                }
                $hasil[$m[1]] += (int) round($tx['credit_raw'] * 100) - (int) round($tx['debit_raw'] * 100);
            }
        }

        return $hasil;
    }
}
