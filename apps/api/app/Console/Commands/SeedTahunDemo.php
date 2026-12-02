<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

// ENT-01; API-20 baru dibuka di Fase 3.
final class SeedTahunDemo extends Command
{
    protected $signature = 'rkap:seed-tahun-demo';

    protected $description = 'Siapkan tahun anggaran lokal untuk demo data dasar';

    public function handle(): int
    {
        if (! app()->environment('local', 'testing')) {
            $this->error('Perintah hanya tersedia di lingkungan lokal atau pengujian.');

            return self::FAILURE;
        }

        foreach ([2026, 2027] as $tahun) {
            DB::table('tahun_anggaran')->insertOrIgnore([
                'id' => Str::orderedUuid()->toString(), 'tahun' => $tahun, 'status' => 'dibuka',
                'dibuka_pada' => now(), 'created_at' => now(), 'updated_at' => now(),
            ]);
        }

        return self::SUCCESS;
    }
}
