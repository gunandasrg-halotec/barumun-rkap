<?php

namespace App\Integrasi;

use App\Models\McpCallLog;
use Illuminate\Support\Carbon;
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

    public function akunMekari(): array
    {
        return $this->panggilServer('mekari-jurnal', Mekari::AKUN, ['include_archive' => false], false);
    }

    public function mutasiMekari(array $ids, int $tahun, int $bulan): array
    {
        if ($ids === [] || count($ids) > 100 || ! array_all($ids, fn ($v) => is_string($v) && preg_match('/^[1-9][0-9]{0,18}$/D', $v))
            || $tahun < 1900 || $tahun > 9999 || $bulan < 1 || $bulan > 12) {
            throw new InvalidArgumentException('Argumen mutasi akun tidak sah.');
        }
        sort($ids, SORT_STRING);
        $awal = Carbon::createMidnightDate($tahun, $bulan, 1);

        return $this->panggilServer('mekari-jurnal', Mekari::MUTASI, [
            'account_id' => implode(',', $ids), 'compare_type' => 'custom',
            'start_date' => $awal->format('d/m/Y'), 'end_date' => $awal->endOfMonth()->format('d/m/Y'),
        ], false);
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
        $tahunValid = is_int($tahun) && $tahun >= 2020 && $tahun <= 2100;
        $boleh = match ($tool) {
            'get_realisasi_bulanan', 'get_production_summary', 'get_harga_tbs_trend', 'get_pemeliharaan_vs_rencana' => KontrakPanen::argumen($tool, $argumen),
            'list_blok', 'list_tarif_pekerjaan' => is_string($unit) && preg_match('/\A[A-Za-z0-9_-]{1,64}\z/', $unit)
                && (count($argumen) === 1 || ($tool === 'list_tarif_pekerjaan' && count($argumen) === 2 && is_bool($argumen['aktif_saja'] ?? null))),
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
                'budget_usage', 'get_realisasi_biaya_bulanan', 'budget_vs_realization', Mekari::MUTASI => 600,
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
        if (in_array($tool, ['list_blok', 'list_tarif_pekerjaan', 'list_hari_libur'], true)) {
            return $this->masterPanen($tool, $data, $argumen);
        }
        if (in_array($tool, KontrakPanen::TOOLS, true)) {
            return KontrakPanen::hasil($tool, $data, $argumen);
        }
        if (in_array($tool, [Mekari::AKUN, Mekari::MUTASI], true)) {
            return Mekari::hasil($tool, $data, $argumen);
        }
        if (in_array($tool, ['get_realisasi_biaya_bulanan', 'budget_vs_realization'], true)) {
            return ValidasiBiayaPmo::hasil($tool, $data, $argumen);
        }
        if ($tool === 'get_wbd') {
            return ValidasiWbd::hasil($data);
        }
        // PDO-MCP-01..03: verifikasi amplop domain sebelum meneruskan daftar ke layar.
        if ($tool === 'budget_usage' && ($data['year'] ?? null) !== $argumen['year']) {
            throw new GalatMcp(502);
        }
        $data = match ($tool) {
            'budget_usage' => $data['rows'] ?? null,
            'list_estates' => $data['kebun'] ?? null,
            'list_subcategories' => $data['subkategori'] ?? null,
            default => $data,
        };
        if (! is_array($data) || ! array_is_list($data)) {
            throw new GalatMcp(502);
        }

        if ($tool === 'budget_usage') {
            return ValidasiRealisasi::pdo($data, $argumen);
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

    // PNN-T-01..03: ubah kontrak domain ke proyeksi layar RKAP di satu tempat.
    private function masterPanen(string $tool, mixed $data, array $argumen): array
    {
        $libur = $tool === 'list_hari_libur';
        $key = match ($tool) {
            'list_hari_libur' => 'hari_libur', 'list_blok' => 'blok', default => 'tarif',
        };
        if (! is_array($data[$key] ?? null) || ! array_is_list($data[$key])
            || ($libur ? ($data['tahun'] ?? null) !== $argumen['tahun']
                : (($data['unit_kode'] ?? null) !== $argumen['unit'] || ! is_string($data['unit_id'] ?? null) || $data['unit_id'] === ''))) {
            throw new GalatMcp(502);
        }
        $hasil = [];
        foreach ($data[$key] as $r) {
            if (! is_array($r)) {
                throw new GalatMcp(502);
            }
            if ($libur) {
                $tgl = $r['tanggal'] ?? null;
                if (! is_string($tgl) || ! preg_match('/\A(\d{4})-(\d\d)-(\d\d)\z/', $tgl, $m)
                    || ! checkdate((int) $m[2], (int) $m[3], (int) $m[1]) || (int) $m[1] !== $argumen['tahun']
                    || ! is_string($r['keterangan'] ?? null)) {
                    throw new GalatMcp(502);
                }
                $hasil[] = ['tanggal' => $tgl, 'nama' => $r['keterangan'], 'jenis' => null];
            } elseif ($key === 'tarif') {
                if (! is_string($r['pekerjaan_id'] ?? null) || ! is_string($r['nama_pekerjaan'] ?? null)
                    || ! is_string($r['satuan'] ?? null) || ! is_int($r['tarif'] ?? null) || $r['tarif'] < 0
                    || ! is_bool($r['aktif'] ?? null)) {
                    throw new GalatMcp(502);
                }
                $hasil[] = ['kode_pekerjaan' => $r['pekerjaan_id'], 'nama' => $r['nama_pekerjaan'], 'satuan' => $r['satuan'],
                    'tarif' => $r['tarif'], 'berlaku_mulai' => null, 'aktif' => $r['aktif']];
            } else {
                if (! is_string($r['id'] ?? null) || ! is_string($r['kode_blok'] ?? null)
                    || ! is_string($r['status'] ?? null) || ! array_key_exists('komposisi_pokok', $r)
                    || ! array_key_exists('tahun_tanam', $r) || ($r['tahun_tanam'] !== null && ! is_int($r['tahun_tanam']))
                    || ! array_key_exists('jumlah_pokok', $r) || ($r['jumlah_pokok'] !== null && (! is_int($r['jumlah_pokok']) || $r['jumlah_pokok'] < 0))
                    || ! array_key_exists('luas_ha', $r) || ($r['luas_ha'] !== null && ((! is_int($r['luas_ha']) && ! is_float($r['luas_ha'])) || $r['luas_ha'] < 0))) {
                    throw new GalatMcp(502);
                }
                $hasil[] = ['id' => $r['id'], 'kode_blok' => $r['kode_blok'], 'unit' => $data['unit_kode'],
                    'tahun_tanam' => $r['tahun_tanam'], 'luas_ha' => $r['luas_ha'], 'pokok' => $r['jumlah_pokok'],
                    'status' => $r['status'], 'aktif' => ! in_array(strtolower($r['status']), ['nonaktif', 'tidak aktif'], true)];
            }
        }

        return $hasil;
    }

    private function identitas(array $item): array
    {
        if (! is_string($item['id'] ?? null) || ! Str::isUuid($item['id']) || ! is_string($item['code'] ?? null) || trim($item['code']) === '' || ! is_string($item['name'] ?? null) || trim($item['name']) === '') {
            throw new GalatMcp(502);
        }

        return array_intersect_key($item, array_flip(['id', 'code', 'name']));
    }
}
