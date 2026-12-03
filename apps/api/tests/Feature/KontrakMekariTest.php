<?php

namespace Tests\Feature;

use App\Integrasi\FakeMcp;
use App\Integrasi\GalatMcp;
use App\Integrasi\Mekari;
use Tests\TestCase;

final class KontrakMekariTest extends TestCase
{
    public function test_daftar_akun_parsial_ditolak(): void
    {
        $this->expectException(GalatMcp::class);
        Mekari::hasil(Mekari::AKUN, ['accounts' => [], 'total_count' => 1], []);
    }

    public function test_mcp13_membedakan_mutasi_bn_dan_jm_serta_menolak_periode_lain(): void
    {
        $fake = new FakeMcp;
        $args = ['start_date' => '01/01/2026', 'end_date' => '31/01/2026', 'account_id' => '102'];
        $data = $fake->panggil('mekari-jurnal', Mekari::MUTASI, $args, 1);
        self::assertSame(['4-002' => 40000], Mekari::hasil(Mekari::MUTASI, $data, $args));
        $args['account_id'] = '101';
        $bn = $fake->panggil('mekari-jurnal', Mekari::MUTASI, $args, 1);
        self::assertSame(['4-001' => 100000], Mekari::hasil(Mekari::MUTASI, $bn, $args));
        $args['end_date'] = '28/02/2026';
        $this->expectException(GalatMcp::class);
        Mekari::hasil(Mekari::MUTASI, $bn, $args);
    }
}
