<?php

namespace App\Integrasi;

// SRS-20, MCP-01..03, MCP-05..07: gunakan hanya fixture sintetis.
final class FakeMcp implements TransportMcp
{
    public function panggil(string $server, string $tool, array $argumen, float $timeout): mixed
    {
        $diizinkan = match ($server) {
            McpClient::SERVER => ['list_units', 'list_estates', 'list_subcategories', 'budget_usage'],
            McpClient::SERVER_PANEN => [...KontrakPanen::TOOLS, 'list_blok', 'list_hari_libur', 'list_tarif_pekerjaan'],
            McpClient::SERVER_PMO => ['get_wbd', 'get_realisasi_biaya_bulanan', 'budget_vs_realization'],
            'mekari-jurnal' => [Mekari::AKUN, Mekari::MUTASI],
            default => [],
        };
        if (! in_array($tool, $diizinkan, true)) {
            throw new GalatMcp(502);
        }

        $path = base_path("tests/Fixtures/mcp/{$server}/{$tool}.json");

        if ($tool === 'budget_usage' && $argumen['year'] !== 2027) {
            $path = base_path("tests/Fixtures/mcp/{$server}/{$argumen['year']}/budget_usage.json");
            if (! is_file($path)) {
                return ['year' => $argumen['year'], 'rows' => []];
            }
        }
        if (in_array($tool, ['list_blok', 'list_tarif_pekerjaan', 'list_hari_libur'], true)) {
            $id = $argumen['unit'] ?? $argumen['tahun'];
            if (! in_array($id, ['KP', 2027], true)) {
                $path = base_path("tests/Fixtures/mcp/{$server}/{$id}/{$tool}.json");
            }
            if (! is_file($path)) {
                return match ($tool) {
                    'list_hari_libur' => ['tahun' => $id, 'hari_libur' => []],
                    'list_blok' => ['unit_kode' => $id, 'unit_id' => 'DEMO-'.$id, 'blok' => [], 'total_luas_ha' => null, 'total_pokok' => null],
                    default => ['unit_kode' => $id, 'unit_id' => 'DEMO-'.$id, 'tarif' => []],
                };
            }
        }
        if (! is_file($path)) {
            throw new GalatMcp(503);
        }

        $data = json_decode(file_get_contents($path), true);
        if ($tool === 'get_wbd' && ! in_array($argumen['project'], [$data['proyek']['id'], $data['proyek']['nama']], true)) {
            throw new GalatMcp(503);
        }

        if (in_array($tool, ['get_realisasi_biaya_bulanan', 'budget_vs_realization'], true)
            && ($data['proyek'] !== $argumen['project'] || $data['tahun'] !== $argumen['tahun'])) {
            throw new GalatMcp(503);
        }

        if ($tool === 'get_realisasi_bulanan') {
            if ($data['tahun'] !== $argumen['tahun'] || $data['unit_kode'] !== $argumen['unit']) {
                return ['unit_id' => 'DEMO-'.$argumen['unit'], 'unit_kode' => $argumen['unit'], 'tahun' => $argumen['tahun'],
                    'bulan' => [], 'dihitung_pada' => $data['dihitung_pada']];
            }
        } elseif (in_array($tool, KontrakPanen::TOOLS, true)) {
            $key = match ($tool) {
                'get_production_summary' => 'per_kebun', 'get_harga_tbs_trend' => 'harga_realisasi', default => 'rencana',
            };
            if ($data['periode']['start_date'] !== $argumen['start_date'] || $data['periode']['end_date'] !== $argumen['end_date']
                || $argumen['kebun'] !== 'KP') {
                $data[$key] = [];
            }
            $data['periode'] = array_intersect_key($argumen, array_flip(['start_date', 'end_date', 'granularity']));
        }
        if ($tool === Mekari::MUTASI) {
            $gl = &$data['general_ledger'];
            if ($gl['header']['period'] !== $argumen['start_date'].' - '.$argumen['end_date']) {
                throw new GalatMcp(503);
            }
            $ids = explode(',', $argumen['account_id']);
            $akun = json_decode(file_get_contents(dirname($path).'/accounts_list.json'), true)['accounts'];
            $codes = collect($akun)->whereIn('id', $ids)->pluck('number')->all();
            $gl['report']['accounts'] = array_values(array_filter($gl['report']['accounts'],
                fn ($r) => array_any($codes, fn ($c) => str_starts_with($r['subheader'], '('.$c.')'))));
        }

        return match ($tool) {
            'list_subcategories' => ['subkategori' => ($argumen['include_inactive'] ?? false)
                ? $data['subkategori']
                : array_values(array_filter($data['subkategori'], fn (array $item): bool => $item['is_active']))],
            'budget_usage' => ['year' => $data['year'], 'rows' => array_values(array_filter($data['rows'],
                fn (array $item): bool => in_array($item['unit_id'], $argumen['units'], true)
                    && $item['month'] >= $argumen['month_from'] && $item['month'] <= $argumen['month_to']))],
            default => $data,
        };
    }
}
