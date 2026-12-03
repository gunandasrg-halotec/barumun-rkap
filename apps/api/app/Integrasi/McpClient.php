<?php

namespace App\Integrasi;

use App\Models\McpCallLog;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use InvalidArgumentException;

// SRS-20/21, ENT-31, MCP-01..03, MCP-05..07
final class McpClient
{
    public const SERVER = 'barumun-pdo';

    public const SERVER_PANEN = 'barumun-panen';

    public const SERVER_PMO = 'barumun-pmo';

    // MCP-10, B-5: WBD hanya dibaca sekali ketika disalin.
    public function wbd(string $proyek): array
    {
        if (trim($proyek) === '' || strlen($proyek) > 255) {
            throw new InvalidArgumentException('Referensi proyek PMO tidak sah.');
        }

        return $this->panggilServer(self::SERVER_PMO, 'get_wbd', ['project' => $proyek], true)['data'];
    }

    public function biayaPmo(string $tool, string $project, int $tahun): array
    {
        if (! in_array($tool, ['get_realisasi_biaya_bulanan', 'budget_vs_realization'], true)
            || trim($project) === '' || strlen($project) > 255 || $tahun < 1900 || $tahun > 9999) {
            throw new InvalidArgumentException('Tool atau argumen MCP tidak diizinkan.');
        }

        return $this->panggilServer(self::SERVER_PMO, $tool, compact('project', 'tahun'), false);
    }

    public function panggil(string $tool, array $argumen = [], bool $paksa = false): array
    {
        $boleh = match ($tool) {
            'list_units', 'list_estates' => $argumen === [],
            'budget_usage' => count($argumen) === 4
                && is_int($argumen['year'] ?? null) && $argumen['year'] >= 1900 && $argumen['year'] <= 9999
                && is_array($argumen['units'] ?? null) && array_is_list($argumen['units'])
                && count($argumen['units']) >= 1 && count($argumen['units']) <= 100
                && array_all($argumen['units'], fn ($unit) => is_string($unit) && Str::isUuid($unit))
                && is_int($argumen['month_from'] ?? null) && is_int($argumen['month_to'] ?? null)
                && $argumen['month_from'] >= 1 && $argumen['month_to'] <= 12 && $argumen['month_from'] <= $argumen['month_to'],
            'list_subcategories' => $argumen === [] || (count($argumen) === 1 && is_bool($argumen['include_inactive'] ?? null)),
            default => false,
        };
        if (! $boleh) {
            throw new InvalidArgumentException('Tool atau argumen MCP tidak diizinkan.');
        }

        if ($tool === 'budget_usage') {
            $argumen['units'] = array_values(array_unique($argumen['units']));
            sort($argumen['units']);
        }

        return $this->panggilServer(self::SERVER, $tool, $argumen, $paksa);
    }

    // MCP-05..07; pemanggil wajib memeriksa akses unit sebelum meminta data Panen.
    public function panggilPanen(string $tool, array $argumen, bool $paksa = false): array
    {
        $unit = $argumen['unit'] ?? null;
        $tahun = $argumen['tahun'] ?? null;
        $tahunValid = is_int($tahun) && $tahun >= 1900 && $tahun <= 9999;
        $boleh = match ($tool) {
            'get_realisasi_bulanan', 'get_production_summary', 'get_harga_tbs_trend', 'get_pemeliharaan_vs_rencana' => KontrakPanen::argumen($tool, $argumen),
            'list_blok', 'list_tarif_pekerjaan' => is_string($unit) && preg_match('/\A[A-Za-z0-9_-]{1,64}\z/', $unit)
                && (count($argumen) === 1 || (count($argumen) === 2 && $tahunValid)),
            'list_hari_libur' => count($argumen) === 1 && $tahunValid,
            default => false,
        };
        if (! $boleh) {
            throw new InvalidArgumentException('Tool atau argumen MCP tidak diizinkan.');
        }

        ksort($argumen);

        return $this->panggilServer(self::SERVER_PANEN, $tool, $argumen, $paksa);
    }

    private function panggilServer(string $server, string $tool, array $argumen, bool $paksa): array
    {
        $fake = config('mcp.fake') && app()->environment('local', 'testing');
        $kunci = implode(':', ['rkap', $server, $tool, $fake ? 'fake' : 'http', hash('sha256', json_encode((object) $argumen))]);
        $tersimpan = $tool === 'get_wbd' ? null : Cache::get($kunci);
        if (! $paksa && $tersimpan && ($tersimpan['batas'] > now()->timestamp)) {
            return ['data' => $tersimpan['data'], 'sumber_basi' => null, ...(in_array($tool, ['budget_usage', 'get_realisasi_biaya_bulanan', ...KontrakPanen::TOOLS], true) ? ['diambil_pada' => $tersimpan['tersimpan_pada']] : [])];
        }

        $mulai = hrtime(true);
        $galat = null;
        try {
            $transport = $fake ? app(FakeMcp::class) : app(HttpMcp::class);
            $data = $transport->panggil($server, $tool, $argumen, config($paksa ? 'mcp.timeout' : 'mcp.timeout_layar'));
            $data = $this->validasi($tool, $data, $argumen);
            $waktu = now();
            $ttl = match ($tool) {
                'list_hari_libur' => 86400,
                'budget_usage', 'get_realisasi_biaya_bulanan', 'budget_vs_realization' => 600,
                default => 3600,
            };
            // TTL berlaku untuk kesegaran, bukan cadangan saat gangguan.
            if ($tool !== 'get_wbd') {
                Cache::forever($kunci, ['data' => $data, 'tersimpan_pada' => $waktu->toISOString(), 'batas' => $waktu->timestamp + $ttl]);
            }

            return ['data' => $data, 'sumber_basi' => null, ...(in_array($tool, ['budget_usage', 'get_realisasi_biaya_bulanan', ...KontrakPanen::TOOLS], true) ? ['diambil_pada' => $waktu->toISOString()] : [])];
        } catch (GalatMcp $e) {
            $galat = $e;
            if (! $tersimpan) {
                throw $e;
            }

            return [
                'data' => $tersimpan['data'],
                'sumber_basi' => ['server' => $server, 'terakhir_sukses_pada' => $tersimpan['tersimpan_pada']],
            ];
        } finally {
            McpCallLog::create([
                'server' => $server,
                'tool' => $tool,
                'argumen' => (object) $argumen,
                'durasi_ms' => (int) ((hrtime(true) - $mulai) / 1e6),
                'status' => $galat ? ($galat->waktuHabis ? 'timeout' : 'galat') : 'ok',
                'pesan_galat' => $galat?->getMessage(),
                'pada' => now(),
            ]);
        }
    }

    private function validasi(string $tool, mixed $data, array $argumen = []): array
    {
        // Server SDK dapat membungkus array sebagai objek data; tidak menerima data bila amplop menyatakan gagal.
        if (is_array($data) && array_key_exists('data', $data)) {
            if (array_key_exists('success', $data) && $data['success'] !== true) {
                throw new GalatMcp(503);
            }
            $data = $data['data'];
        }
        if (in_array($tool, KontrakPanen::TOOLS, true)) {
            return KontrakPanen::hasil($tool, $data, $argumen);
        }
        if (in_array($tool, ['get_realisasi_biaya_bulanan', 'budget_vs_realization'], true)) {
            return ValidasiBiayaPmo::hasil($tool, $data, $argumen);
        }
        if ($tool === 'get_wbd') {
            return ValidasiWbd::hasil($data);
        }
        if (! is_array($data) || ! array_is_list($data)) {
            throw new GalatMcp(502);
        }

        if ($tool === 'budget_usage') {
            return ValidasiRealisasi::pdo($data, $argumen);
        }

        return array_map(function (mixed $item) use ($tool, $argumen): array {
            if (! is_array($item)) {
                throw new GalatMcp(502);
            }

            if (in_array($tool, ['list_blok', 'list_hari_libur', 'list_tarif_pekerjaan'], true)) {
                return $this->validasiPanen($tool, $item, $argumen);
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

    // SRS Lampiran B-1..3: hanya field kontrak diteruskan ke pemanggil.
    private function validasiPanen(string $tool, array $item, array $argumen): array
    {
        $teks = static fn (mixed $nilai): bool => is_string($nilai) && trim($nilai) !== '';
        $jumlah = static fn (mixed $nilai): bool => is_int($nilai) && $nilai >= 0;
        $angka = static fn (mixed $nilai): bool => (is_int($nilai) || is_float($nilai)) && is_finite($nilai) && $nilai >= 0;
        $tanggal = static fn (mixed $nilai): bool => is_string($nilai)
            && preg_match('/\A[0-9]{4}-[0-9]{2}-[0-9]{2}\z/', $nilai)
            && checkdate((int) substr($nilai, 5, 2), (int) substr($nilai, 8, 2), (int) substr($nilai, 0, 4));

        if ($tool === 'list_hari_libur') {
            if (! $tanggal($item['tanggal'] ?? null) || (int) substr($item['tanggal'], 0, 4) !== $argumen['tahun']
                || ! $teks($item['nama'] ?? null) || ! $teks($item['jenis'] ?? null)) {
                throw new GalatMcp(502);
            }

            return array_intersect_key($item, array_flip(['tanggal', 'nama', 'jenis']));
        }

        if ($tool === 'list_tarif_pekerjaan') {
            if (! $tanggal($item['berlaku_mulai'] ?? null) || ! $teks($item['kode_pekerjaan'] ?? null)
                || ! $teks($item['nama'] ?? null) || ! $teks($item['satuan'] ?? null) || ! $angka($item['tarif'] ?? null)) {
                throw new GalatMcp(502);
            }

            return array_intersect_key($item, array_flip(['kode_pekerjaan', 'nama', 'satuan', 'tarif', 'berlaku_mulai']));
        }

        $id = $item['id'] ?? null;
        if ((! is_int($id) && ! $teks($id)) || ! $teks($item['kode_blok'] ?? null)
            || ($item['unit'] ?? null) !== $argumen['unit'] || ! is_int($item['tahun_tanam'] ?? null)
            || ! $angka($item['luas_ha'] ?? null) || ! $jumlah($item['pokok'] ?? null) || ! $teks($item['status'] ?? null)
            || ! is_bool($item['aktif'] ?? null)) {
            throw new GalatMcp(502);
        }

        $komposisi = array_intersect_key($item, array_flip(['produktif', 'sisipan', 'jantan', 'mati']));
        foreach ($komposisi as $nilai) {
            if (! $jumlah($nilai)) {
                throw new GalatMcp(502);
            }
        }

        $blok = array_intersect_key($item, array_flip(['id', 'kode_blok', 'unit', 'tahun_tanam', 'luas_ha', 'pokok', 'status', 'aktif']));
        $blok['id'] = (string) $id;

        return [...$blok, ...$komposisi];
    }

    private function identitas(array $item): array
    {
        if (! is_string($item['id'] ?? null) || ! Str::isUuid($item['id']) || ! is_string($item['code'] ?? null) || trim($item['code']) === '' || ! is_string($item['name'] ?? null) || trim($item['name']) === '') {
            throw new GalatMcp(502);
        }

        return array_intersect_key($item, array_flip(['id', 'code', 'name']));
    }
}
