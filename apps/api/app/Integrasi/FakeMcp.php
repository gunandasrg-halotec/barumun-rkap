<?php

namespace App\Integrasi;

// SRS-20, MCP-01..03: gunakan hanya fixture sintetis.
final class FakeMcp implements TransportMcp
{
    public function panggil(string $tool, array $argumen, float $timeout): mixed
    {
        $path = match ($tool) {
            'list_units', 'list_estates', 'list_subcategories' => base_path("tests/Fixtures/mcp/barumun-pdo/{$tool}.json"),
            default => throw new GalatMcp(502),
        };

        if (! is_file($path)) {
            throw new GalatMcp(503);
        }

        $data = json_decode(file_get_contents($path), true);

        return $tool === 'list_subcategories' && ! ($argumen['include_inactive'] ?? false)
            ? array_values(array_filter($data, fn (array $item): bool => $item['is_active']))
            : $data;
    }
}
