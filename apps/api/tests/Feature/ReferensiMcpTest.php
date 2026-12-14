<?php

namespace Tests\Feature;

use App\Auth\Otentikasi;
use App\Integrasi\GalatMcp;
use App\Integrasi\McpClient;
use App\Models\McpCallLog;
use App\Models\PenggunaSesi;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use InvalidArgumentException;
use Tests\TestCase;

// SRS-07/20/21, API-04..06, ENT-31, MCP-01..03, JOB-02
final class ReferensiMcpTest extends TestCase
{
    use RefreshDatabase;

    private const KP = '00000000-0000-4000-8000-000000000001';

    protected function beforeRefreshingDatabase(): void
    {
        $this->withoutMockingConsoleOutput();
    }

    public function test_api04_menyaring_unit_dan_anggota_kebun_berdasarkan_uuid(): void
    {
        config(['mcp.fake' => true]);
        // SRS-07: penyaringan cakupan diuji dengan peran yang memang terikat unit; Manajer
        // Kebun kini lintas unit seperti Manajer Keuangan (X-07).
        $token = $this->token('ASISTEN_KEBUN', [self::KP]);
        $this->getJson('/api/v1/referensi/unit', $token)
            ->assertOk()
            ->assertJsonCount(1, 'data.unit')
            ->assertJsonCount(1, 'data.kebun')
            ->assertJsonCount(1, 'data.kebun.0.units')
            ->assertJsonPath('data.unit.0.code', 'KP')
            ->assertJsonPath('data.kebun.0.units.0.id', self::KP);

        $this->getJson('/api/v1/referensi/unit', $token)->assertOk();
        self::assertSame(2, McpCallLog::count(), 'Cache segar tidak memanggil MCP ulang.');
    }

    // K-44: SS-RPL (tanam ulang Sosa, berakhir 31 Des 2026) bukan unit RKAP.
    public function test_k44_ss_rpl_tidak_ditawarkan_sebagai_unit_rkap(): void
    {
        config(['mcp.fake' => true]);
        $hasil = $this->getJson('/api/v1/referensi/unit', $this->token('MANAJER_KEUANGAN', []))->assertOk();
        $kode = array_column($hasil->json('data.unit'), 'code');
        self::assertContains('SS', $kode);
        self::assertNotContains('SS-RPL', array_map('strtoupper', $kode));
        foreach ($hasil->json('data.kebun') as $kebun) {
            self::assertNotContains('SS-RPL', array_map('strtoupper', array_column($kebun['units'], 'code')));
        }
    }

    public function test_api05_memfilter_subkategori_nonaktif_dan_job02_menyegarkan_cache(): void
    {
        config(['mcp.fake' => true]);
        $token = $this->token('ADMIN');
        self::assertSame(0, $this->artisan('rkap:sinkron-referensi'));
        self::assertSame(4, McpCallLog::count());

        $aktif = $this->getJson('/api/v1/referensi/subkategori', $token)->assertOk()->json('data');
        self::assertNotEmpty($aktif);
        self::assertNotEmpty($aktif[0]['category']['id']);
        self::assertTrue(collect($aktif)->every(fn (array $item): bool => $item['is_active']));
        $semua = $this->getJson('/api/v1/referensi/subkategori?include_inactive=true', $token)->assertOk()->json('data');
        self::assertCount(count($aktif) + 1, $semua);
        self::assertSame(4, McpCallLog::count());

        $this->getJson('/api/v1/referensi/subkategori?include_inactive=tidak-valid', $token)->assertUnprocessable();
    }

    public function test_api06_hanya_admin_dan_manajer_keuangan(): void
    {
        $this->getJson('/api/v1/integrasi/status')->assertUnauthorized();
        $this->getJson('/api/v1/integrasi/status', $this->token('MANAJER_KEBUN'))->assertForbidden();

        foreach (['ADMIN', 'MANAJER_KEUANGAN'] as $role) {
            $this->getJson('/api/v1/integrasi/status', $this->token($role))
                ->assertOk()
                ->assertJsonPath('data.0.server', 'barumun-pdo')
                ->assertJsonPath('data.1.server', 'barumun-panen')
                ->assertJsonPath('data.0.terakhir_sukses_pada', null);
        }
    }

    public function test_srs20_http_negosiasi_sesi_sse_dan_cadangan_saat_gagal(): void
    {
        config(['mcp.fake' => false, 'mcp.pdo.url' => 'https://pdo.example.test/mcp', 'mcp.pdo.token' => 'rahasia-layanan']);
        Http::preventStrayRequests();
        $json = [
            'jsonrpc' => '2.0',
            'id' => 2,
            'result' => ['structuredContent' => ['data' => $this->fixture('list_subcategories')]],
        ];
        $sukses = [
            'jsonrpc' => '2.0',
            'id' => 1,
            'result' => ['protocolVersion' => '2025-06-18'],
        ];
        Http::fakeSequence()
            ->push($sukses, 200, ['Mcp-Session-Id' => 'rkap-test-session'])
            ->push('', 202)
            ->push(": heartbeat\r\n\r\nevent: message\r\ndata: ".json_encode($json)."\r\n\r\n", 200, ['Content-Type' => 'text/event-stream'])
            ->push('', 204)
            ->push(['secret' => 'jangan-bocor'], 503);

        $token = $this->token('ADMIN');
        $this->getJson('/api/v1/referensi/subkategori', $token)->assertOk()->assertJsonMissingPath('meta');
        Http::assertSent(fn (Request $request): bool => ($request->data()['method'] ?? null) === 'tools/call'
            && $request['params']['name'] === 'list_subcategories'
            && ((array) $request['params']['arguments'])['include_inactive'] === false
            && $request->hasHeader('Authorization', 'Bearer rahasia-layanan')
            && $request->hasHeader('Mcp-Session-Id', 'rkap-test-session')
            && $request->hasHeader('MCP-Protocol-Version', '2025-06-18'));
        $this->travel(61)->minutes();
        $this->getJson('/api/v1/referensi/subkategori', $this->token('ADMIN'))
            ->assertOk()
            ->assertJsonPath('meta.sumber_basi.server', 'barumun-pdo');

        $log = McpCallLog::where('status', 'galat')->firstOrFail();
        self::assertSame(['include_inactive' => false], (array) $log->argumen);
        self::assertStringNotContainsString('jangan-bocor', $log->pesan_galat);
        $this->getJson('/api/v1/integrasi/status', $this->token('ADMIN'))
            ->assertOk()
            ->assertJsonPath('data.0.galat_terakhir', 'MCP sumber tidak tersedia.');
    }

    public function test_err_mcp_01_dan_02_tanpa_cadangan(): void
    {
        config(['mcp.fake' => false, 'mcp.pdo.url' => 'https://pdo.example.test/mcp', 'mcp.pdo.token' => 'rahasia-layanan']);
        Http::preventStrayRequests();
        Http::fakeSequence()
            ->push('', 503)
            ->push(['jsonrpc' => '2.0', 'id' => 1, 'result' => ['protocolVersion' => '2025-03-26']])
            ->push('', 202)
            ->push(['jsonrpc' => '2.0', 'id' => 2, 'result' => ['structuredContent' => ['data' => [['id' => 'rusak']]]]]);
        $token = $this->token('ADMIN');
        $this->getJson('/api/v1/referensi/subkategori', $token)
            ->assertServiceUnavailable()
            ->assertJsonPath('error.code', 'ERR-MCP-01');
        $this->getJson('/api/v1/referensi/subkategori', $token)
            ->assertStatus(502)
            ->assertJsonPath('error.code', 'ERR-MCP-02');
    }

    public function test_srs20_tolak_tool_bebas_sebelum_request(): void
    {
        Http::fake();
        $this->expectException(InvalidArgumentException::class);
        try {
            app(McpClient::class)->panggil('query');
        } finally {
            Http::assertNothingSent();
            self::assertSame(0, McpCallLog::count());
        }
    }

    public function test_pdo_mcp03_amplop_budget_usage_dan_penolakan_tahun_salah(): void
    {
        $args = ['year' => 2027, 'units' => [self::KP], 'month_from' => 1, 'month_to' => 1];
        config(['mcp.fake' => true]);
        $client = app(McpClient::class);
        $hasil = $client->panggil('budget_usage', $args);
        self::assertCount(1, $hasil['data']);
        self::assertSame(25000, $hasil['data'][0]['realisasi']);
        config(['mcp.fake' => false, 'mcp.pdo.url' => 'https://pdo.example.test/mcp', 'mcp.pdo.token' => 'uji']);
        Http::fakeSequence()
            ->push(['jsonrpc' => '2.0', 'id' => 1, 'result' => ['protocolVersion' => '2025-06-18']])
            ->push('', 202)
            ->push(['jsonrpc' => '2.0', 'id' => 2, 'result' => ['content' => [['type' => 'text', 'text' => '{"year":2026,"rows":[]}']]]]);
        $this->expectException(GalatMcp::class);
        $client->panggil('budget_usage', $args);
    }

    private function token(string $role, array $units = []): array
    {
        config(['rkap_auth.driver' => 'pdo']);
        $id = (string) Str::uuid();
        $sesi = PenggunaSesi::create([
            'pdo_user_id' => $id,
            'nama' => 'Pengguna Uji',
            'email' => $id.'@example.test',
            'peran' => $role,
            'unit_refs' => $units,
            'diperbarui_pada' => now(),
        ]);

        // Bersihkan guard yang dipakai permintaan tes sebelumnya sebelum menyajikan token baru.
        app('auth')->forgetGuards();

        return ['Authorization' => 'Bearer '.$sesi->createToken(Otentikasi::namaToken(), expiresAt: now()->addHours(8))->plainTextToken];
    }

    private function fixture(string $tool): array
    {
        return json_decode(file_get_contents(base_path("tests/Fixtures/mcp/barumun-pdo/{$tool}.json")), true);
    }
}
