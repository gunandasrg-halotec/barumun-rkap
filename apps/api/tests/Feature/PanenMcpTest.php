<?php

namespace Tests\Feature;

use App\Integrasi\GalatMcp;
use App\Integrasi\McpClient;
use App\Models\McpCallLog;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use InvalidArgumentException;
use Tests\TestCase;

// MCP-05..07, SRS-20/21, SRS Lampiran B-1..3, ENT-31
final class PanenMcpTest extends TestCase
{
    use RefreshDatabase;

    protected function beforeRefreshingDatabase(): void
    {
        $this->withoutMockingConsoleOutput();
    }

    public function test_mcp05_06_07_menggunakan_fixture_dan_cache_berdasarkan_unit_tahun(): void
    {
        Http::fake();
        config(['mcp.fake' => true]);
        $client = app(McpClient::class);
        $blok = $client->panggilPanen('list_blok', ['unit' => 'KP', 'tahun' => 2027]);
        self::assertSame(['DEMO-KP-01', 'DEMO-KP-02'], array_column($blok['data'], 'id'));
        self::assertSame(2400, $blok['data'][0]['produktif']);
        self::assertSame($blok, $client->panggilPanen('list_blok', ['tahun' => 2027, 'unit' => 'KP']));
        self::assertSame(['DEMO-BN-01', 'DEMO-BN-02'], array_column($client->panggilPanen('list_blok', ['unit' => 'BN'])['data'], 'id'));

        $libur = $client->panggilPanen('list_hari_libur', ['tahun' => 2027]);
        self::assertCount(4, $libur['data']);
        self::assertCount(1, $client->panggilPanen('list_hari_libur', ['tahun' => 2026])['data']);
        self::assertSame(170000, $client->panggilPanen('list_tarif_pekerjaan', ['unit' => 'KP', 'tahun' => 2027])['data'][0]['tarif']);
        self::assertSame([], $client->panggilPanen('list_tarif_pekerjaan', ['unit' => 'HO', 'tahun' => 2027])['data']);
        self::assertSame(6, McpCallLog::where('server', McpClient::SERVER_PANEN)->count());
        Http::assertNothingSent();
    }

    public function test_mcp06_cache_satu_hari_dan_fallback_tanpa_bocorkan_rahasia(): void
    {
        $this->konfigurasiHttp();
        Http::fakeSequence()
            ->push(['jsonrpc' => '2.0', 'id' => 1, 'result' => ['protocolVersion' => '2025-03-26']])
            ->push('', 202)
            ->push(['jsonrpc' => '2.0', 'id' => 2, 'result' => ['structuredContent' => ['data' => [
                ['tanggal' => '2027-01-01', 'nama' => 'Tahun Baru', 'jenis' => 'nasional'],
            ]]]])
            ->push(['private' => 'jangan-masuk-log'], 503);

        $client = app(McpClient::class);
        $awal = $client->panggilPanen('list_hari_libur', ['tahun' => 2027]);
        self::assertNull($awal['sumber_basi']);
        $this->travel(23)->hours();
        self::assertSame($awal, $client->panggilPanen('list_hari_libur', ['tahun' => 2027]));
        Http::assertSentCount(3);
        $this->travel(2)->hours();
        $fallback = $client->panggilPanen('list_hari_libur', ['tahun' => 2027]);
        self::assertSame($awal['data'], $fallback['data']);
        self::assertSame(McpClient::SERVER_PANEN, $fallback['sumber_basi']['server']);
        self::assertNotEmpty($fallback['sumber_basi']['terakhir_sukses_pada']);
        Http::assertSent(fn (Request $request): bool => $request->url() === 'https://panen.example.test/mcp'
            && $request->hasHeader('Authorization', 'Bearer panen-lokal')
            && ($request->data()['method'] ?? null) === 'tools/call'
            && $request['params']['name'] === 'list_hari_libur');

        $log = McpCallLog::where('status', 'galat')->firstOrFail();
        self::assertSame(['tahun' => 2027], (array) $log->argumen);
        self::assertStringNotContainsString('jangan-masuk-log', $log->pesan_galat);
    }

    public function test_mcp05_menolak_blok_dari_unit_lain(): void
    {
        $this->konfigurasiHttp();
        $blok = ['id' => 123, 'kode_blok' => '01', 'unit' => 'BN', 'tahun_tanam' => 2021, 'luas_ha' => 10.5, 'pokok' => 105, 'status' => 'TM', 'aktif' => true];
        Http::fakeSequence()
            ->push(['jsonrpc' => '2.0', 'id' => 1, 'result' => ['protocolVersion' => '2025-03-26']])
            ->push('', 202)
            ->push(['jsonrpc' => '2.0', 'id' => 2, 'result' => ['structuredContent' => ['data' => [$blok]]]]);

        try {
            app(McpClient::class)->panggilPanen('list_blok', ['unit' => 'KP']);
            self::fail('Blok dari unit lain harus ditolak.');
        } catch (GalatMcp $galat) {
            self::assertSame(502, $galat->http);
            self::assertSame('galat', McpCallLog::firstOrFail()->status);
        }
    }

    public function test_srs20_panen_menolak_tool_bebas_tanpa_request(): void
    {
        Http::fake();
        $this->expectException(InvalidArgumentException::class);
        try {
            app(McpClient::class)->panggilPanen('query', ['unit' => 'KP']);
        } finally {
            Http::assertNothingSent();
            self::assertSame(0, McpCallLog::count());
        }
    }

    private function konfigurasiHttp(): void
    {
        config(['mcp.fake' => false, 'mcp.panen.url' => 'https://panen.example.test/mcp', 'mcp.panen.token' => 'panen-lokal']);
        Http::preventStrayRequests();
    }
}
