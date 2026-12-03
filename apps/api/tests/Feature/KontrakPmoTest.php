<?php

namespace Tests\Feature;

use App\Integrasi\FakeMcp;
use App\Integrasi\GalatMcp;
use App\Integrasi\McpClient;
use App\Integrasi\ValidasiBiayaPmo;
use App\Integrasi\ValidasiWbd;
use Tests\TestCase;

final class KontrakPmoTest extends TestCase
{
    public function test_fixture_wbd_dan_biaya_tahun_yang_sama(): void
    {
        $fake = new FakeMcp;
        $args = ['project' => 'Tanam Ulang Sosa 2026', 'tahun' => 2026];
        $panggil = fn ($tool) => $fake->panggil(McpClient::SERVER_PMO, $tool, $args, 1);
        $wbd = ValidasiWbd::hasil($panggil('get_wbd'));
        self::assertCount(8, $wbd['kelompok']);
        self::assertSame(93, array_sum(array_map(fn ($g) => count($g['item']), $wbd['kelompok'])));
        $biaya = ValidasiBiayaPmo::hasil('get_realisasi_biaya_bulanan', $panggil('get_realisasi_biaya_bulanan'), $args);
        $cek = ValidasiBiayaPmo::hasil('budget_vs_realization', $panggil('budget_vs_realization'), $args);
        self::assertSame($cek['total_biaya_realisasi'], $biaya['total']);
        $this->expectException(GalatMcp::class);
        ValidasiBiayaPmo::hasil('get_realisasi_biaya_bulanan', array_replace($biaya, ['total' => 0]), $args);
    }
}
