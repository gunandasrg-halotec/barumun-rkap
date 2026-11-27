<?php

namespace App\Console\Commands;

use App\Integrasi\GalatMcp;
use App\Integrasi\McpClient;
use Illuminate\Console\Command;

// JOB-02, MCP-01..03
final class SinkronReferensi extends Command
{
    protected $signature = 'rkap:sinkron-referensi';

    protected $description = 'Segarkan cache unit, kebun, dan sub-kategori PDO';

    public function handle(McpClient $mcp): int
    {
        $berhasil = true;
        // shortcut: belum ada model RKAP yang menyimpan referensi mutabel; tandai referensi hilang ketika model tersebut tersedia.
        foreach ([
            ['list_units', []],
            ['list_estates', []],
            ['list_subcategories', ['include_inactive' => false]],
            ['list_subcategories', ['include_inactive' => true]],
        ] as [$tool, $argumen]) {
            try {
                if ($mcp->panggil($tool, $argumen, paksa: true)['sumber_basi']) {
                    $berhasil = false;
                }
            } catch (GalatMcp) {
                $berhasil = false;
            }
        }

        return $berhasil ? self::SUCCESS : self::FAILURE;
    }
}
