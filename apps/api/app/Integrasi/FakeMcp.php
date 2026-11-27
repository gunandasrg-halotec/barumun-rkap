<?php

namespace App\Integrasi;

// SRS-20, MCP-01..03, MCP-05..07: gunakan hanya fixture sintetis.
final class FakeMcp implements TransportMcp
{
    public function panggil(string $server, string $tool, array $argumen, float $timeout): mixed
    {
        $diizinkan = match ($server) {
            McpClient::SERVER => ['list_units', 'list_estates', 'list_subcategories', 'budget_usage'],
            McpClient::SERVER_PANEN => ['list_blok', 'list_hari_libur', 'list_tarif_pekerjaan'],
            McpClient::SERVER_PMO => ['get_wbd'],
            default => [],
        };
        if (! in_array($tool, $diizinkan, true)) {
            throw new GalatMcp(502);
        }

        $path = base_path("tests/Fixtures/mcp/{$server}/{$tool}.json");

        if (! is_file($path)) {
            throw new GalatMcp(503);
        }

        $data = json_decode(file_get_contents($path), true);
        if ($tool === 'get_wbd' && ($data['proyek'] ?? null) !== $argumen['project']) {
            throw new GalatMcp(503);
        }

        return match ($tool) {
            'list_subcategories' => ($argumen['include_inactive'] ?? false)
                ? $data
                : array_values(array_filter($data, fn (array $item): bool => $item['is_active'])),
            'budget_usage' => array_values(array_map(
                fn (array $item): array => array_diff_key($item, ['year' => true]),
                array_filter($data, fn (array $item): bool => $item['year'] === $argumen['year']
                    && in_array($item['unit_id'], $argumen['units'], true)
                    && $item['month'] >= $argumen['month_from'] && $item['month'] <= $argumen['month_to']),
            )),
            'list_blok' => array_values(array_filter($data, fn (array $item): bool => $item['unit'] === $argumen['unit']
                && $item['tahun_tanam'] <= ($argumen['tahun'] ?? PHP_INT_MAX))),
            'list_hari_libur' => array_values(array_filter($data, fn (array $item): bool => (int) substr($item['tanggal'], 0, 4) === $argumen['tahun'])),
            // Tarif sintetis sama untuk semua unit kebun pada fixture demo.
            'list_tarif_pekerjaan' => in_array($argumen['unit'], ['KP', 'BN', 'JM', 'SS', 'SS-RPL'], true)
                ? array_values(array_filter($data, fn (array $item): bool => (int) substr($item['berlaku_mulai'], 0, 4) <= ($argumen['tahun'] ?? PHP_INT_MAX)))
                : [],
            default => $data,
        };
    }
}
