<?php

namespace App\Integrasi;

use App\Models\McpCallLog;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use InvalidArgumentException;

// SRS-20/21, ENT-31, MCP-01..03
final class McpClient
{
    public const SERVER = 'barumun-pdo';

    public function panggil(string $tool, array $argumen = [], bool $paksa = false): array
    {
        $boleh = match ($tool) {
            'list_units', 'list_estates' => $argumen === [],
            'list_subcategories' => $argumen === [] || (count($argumen) === 1 && is_bool($argumen['include_inactive'] ?? null)),
            default => false,
        };
        if (! $boleh) {
            throw new InvalidArgumentException('Tool atau argumen MCP tidak diizinkan.');
        }

        $fake = config('mcp.fake') && app()->environment('local', 'testing');
        $kunci = implode(':', ['rkap', self::SERVER, $tool, $fake ? 'fake' : 'http', hash('sha256', json_encode((object) $argumen))]);
        $tersimpan = Cache::get($kunci);
        if (! $paksa && $tersimpan && ($tersimpan['batas'] > now()->timestamp)) {
            return ['data' => $tersimpan['data'], 'sumber_basi' => null];
        }

        $mulai = hrtime(true);
        $galat = null;
        try {
            $transport = $fake ? app(FakeMcp::class) : app(HttpMcp::class);
            $data = $transport->panggil($tool, $argumen, config($paksa ? 'mcp.timeout' : 'mcp.timeout_layar'));
            $data = $this->validasi($tool, $data);
            $waktu = now();
            // Simpan satu sukses terakhir; TTL satu jam berlaku untuk kesegaran, bukan cadangan saat gangguan.
            Cache::forever($kunci, ['data' => $data, 'tersimpan_pada' => $waktu->toISOString(), 'batas' => $waktu->timestamp + 3600]);

            return ['data' => $data, 'sumber_basi' => null];
        } catch (GalatMcp $e) {
            $galat = $e;
            if (! $tersimpan) {
                throw $e;
            }

            return [
                'data' => $tersimpan['data'],
                'sumber_basi' => ['server' => self::SERVER, 'terakhir_sukses_pada' => $tersimpan['tersimpan_pada']],
            ];
        } finally {
            McpCallLog::create([
                'server' => self::SERVER,
                'tool' => $tool,
                'argumen' => (object) $argumen,
                'durasi_ms' => (int) ((hrtime(true) - $mulai) / 1e6),
                'status' => $galat ? ($galat->waktuHabis ? 'timeout' : 'galat') : 'ok',
                'pesan_galat' => $galat?->getMessage(),
                'pada' => now(),
            ]);
        }
    }

    private function validasi(string $tool, mixed $data): array
    {
        // Server SDK dapat membungkus array sebagai objek data; tidak menerima data bila amplop menyatakan gagal.
        if (is_array($data) && array_key_exists('data', $data)) {
            if (array_key_exists('success', $data) && $data['success'] !== true) {
                throw new GalatMcp(503);
            }
            $data = $data['data'];
        }
        if (! is_array($data) || ! array_is_list($data)) {
            throw new GalatMcp(502);
        }

        return array_map(function (mixed $item) use ($tool): array {
            if (! is_array($item)) {
                throw new GalatMcp(502);
            }

            $identitas = $this->identitas($item);
            if ($tool === 'list_estates') {
                return [...$identitas, 'units' => $this->validasi('list_units', $item['units'] ?? null)];
            }

            if (! is_bool($item['is_active'] ?? null)) {
                throw new GalatMcp(502);
            }
            $identitas['is_active'] = $item['is_active'];
            if ($tool === 'list_subcategories') {
                if (! is_array($item['category'] ?? null) || ! is_int($item['item_count'] ?? null) || $item['item_count'] < 0) {
                    throw new GalatMcp(502);
                }

                return [...$identitas, 'category' => $this->identitas($item['category']), 'item_count' => $item['item_count']];
            }

            return $identitas;
        }, $data);
    }

    private function identitas(array $item): array
    {
        if (! is_string($item['id'] ?? null) || ! Str::isUuid($item['id']) || ! is_string($item['code'] ?? null) || trim($item['code']) === '' || ! is_string($item['name'] ?? null) || trim($item['name']) === '') {
            throw new GalatMcp(502);
        }

        return array_intersect_key($item, array_flip(['id', 'code', 'name']));
    }
}
