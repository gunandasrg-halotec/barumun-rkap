<?php

namespace App\Integrasi;

// MCP-13: jangan menyimpan rekening koran/transaksi mentah di cache atau snapshot.
final class Mekari
{
    public const AKUN = 'accounts_list';

    public const MUTASI = 'general_ledger_get_api_v1_general_ledger';

    public static function hasil(string $tool, mixed $data, array $args): array
    {
        if ($tool === self::AKUN) {
            $rows = $data['accounts'] ?? null;
            if (! is_array($rows) || ! array_is_list($rows)) {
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
                || ! is_numeric($r['ending_balance']['credit_raw'] ?? null) || ! is_numeric($r['ending_balance']['debit_raw'] ?? null)) {
                throw new GalatMcp(502);
            }
            $hasil[$m[1]] = (int) round($r['ending_balance']['credit_raw'] * 100) - (int) round($r['ending_balance']['debit_raw'] * 100);
        }

        return $hasil;
    }
}
