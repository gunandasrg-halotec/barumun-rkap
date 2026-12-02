<?php

namespace App\Console\Commands;

use App\Integrasi\GalatMcp;
use App\Integrasi\McpClient;
use App\Services\SinkronMasterDasar;
use Illuminate\Console\Command;

// JOB-02, MCP-01..03
final class SinkronReferensi extends Command
{
    protected $signature = 'rkap:sinkron-referensi';

    protected $description = 'Segarkan cache unit, kebun, dan sub-kategori PDO';

    public function handle(McpClient $mcp): int
    {
        $berhasil = true;
        $data = [];
        foreach ([
            ['list_units', []],
            ['list_estates', []],
            ['list_subcategories', ['include_inactive' => false]],
            ['list_subcategories', ['include_inactive' => true]],
        ] as [$tool, $argumen]) {
            try {
                $hasil = $mcp->panggil($tool, $argumen, paksa: true);
                if ($hasil['sumber_basi']) {
                    $berhasil = false;
                } else {
                    $data[$tool] = $hasil['data'];
                }
            } catch (GalatMcp) {
                $berhasil = false;
            }
        }

        if (! $berhasil) {
            return self::FAILURE;
        }
        app(SinkronMasterDasar::class)->jalankan($data['list_units'], $data['list_estates'], $data['list_subcategories']);

        return self::SUCCESS;
    }
}
