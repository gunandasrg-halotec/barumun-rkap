<?php

namespace Tests\Feature;

use App\Models\PenggunaFake;
use App\Models\PenggunaSesi;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Laravel\Sanctum\PersonalAccessToken;
use Tests\TestCase;

// API-01..03, SRS-05..07, ENT-02, JOB-03
final class OtentikasiTest extends TestCase
{
    use DatabaseMigrations;

    private const PDO_URL = 'https://pdo.example.test';

    private const UNIT_KP = '00000000-0000-4000-8000-000000000001';

    private const UNIT_BN = '00000000-0000-4000-8000-000000000002';

    private const UNIT_JM = '00000000-0000-4000-8000-000000000003';

    private const PASSWORD = 'contoh-lokal-pengujian';

    private const EMAIL = 'manajer.kebun@rkap.test';

    private const ID = '00000000-0000-4000-8000-000000000100';

    protected function beforeRefreshingDatabase(): void
    {
        $this->withoutMockingConsoleOutput();
    }

    protected function setUp(): void
    {
        parent::setUp();
        config(['rkap_auth.pdo_url' => self::PDO_URL, 'rkap_auth.driver' => 'pdo']);
        Http::preventStrayRequests();
    }

    public function test_api01_pdo_reads_whoami_and_does_not_store_pdo_token(): void
    {
        $this->pdo();
        $res = $this->masuk()->assertOk()
            ->assertJsonPath('data.pengguna.id', self::ID)
            ->assertJsonPath('data.peran', 'MANAJER_KEBUN')
            ->assertJsonPath('data.unit', [self::UNIT_BN, self::UNIT_JM]);
        Http::assertSent(fn (Request $req) => $req->url() === self::PDO_URL.'/api/v1/auth/login' && $req['email'] === self::EMAIL && $req['password'] === self::PASSWORD);
        Http::assertSent(fn (Request $req) => $req->url() === self::PDO_URL.'/api/v1/integration/whoami' && $req->hasHeader('Authorization', 'Bearer pdo-token-sementara'));
        $res->assertDontSee('pdo-token-sementara')->assertHeader('Cache-Control', 'no-store, private');
        $token = $res->json('data.token');
        self::assertNotNull(PersonalAccessToken::findToken($token));
        $this->assertDatabaseMissing('personal_access_tokens', ['token' => 'pdo-token-sementara']);
        $this->assertDatabaseHas('pengguna_sesi', ['pdo_user_id' => self::ID, 'peran' => 'MANAJER_KEBUN']);
    }

    public function test_api01_pdo_legacy_me_keeps_unit_scope(): void
    {
        Http::fake([
            '*/auth/login' => Http::response(['success' => true, 'data' => ['access_token' => 'valid']]),
            '*/integration/whoami' => Http::response([], 404),
            '*/auth/me' => Http::response(['success' => true, 'data' => [
                'id' => self::ID, 'email' => self::EMAIL, 'full_name' => 'Kerani',
                'is_active' => true, 'role' => ['code' => 'KERANI'],
                'plantation_unit' => ['id' => self::UNIT_BN],
                'linked_plantation_unit' => ['id' => self::UNIT_JM],
            ]]),
        ]);
        $this->masuk()->assertOk()->assertJsonPath('data.peran', 'KERANI')
            ->assertJsonPath('data.unit', [self::UNIT_BN, self::UNIT_JM]);
    }

    public function test_api01_wrong_credentials_have_domain_error(): void
    {
        Http::fake([self::PDO_URL.'/api/v1/auth/login' => Http::response([], 401)]);
        $this->masuk()->assertUnauthorized()->assertJsonPath('error.code', 'ERR-AUTH-01');
        Http::assertSentCount(1);
        $this->assertDatabaseEmpty('pengguna_sesi');
    }

    public function test_api01_unknown_role_is_denied(): void
    {
        $this->pdo(['role_code' => 'TIDAK_DIKENAL']);
        $this->masuk()->assertForbidden()->assertJsonPath('error.code', 'ERR-AUTH-02');
        $this->assertDatabaseEmpty('pengguna_sesi');
    }

    public function test_api01_inactive_profile_is_denied(): void
    {
        $this->pdo(['is_active' => false]);
        $this->masuk()->assertForbidden()->assertJsonPath('error.code', 'ERR-AUTH-02');
        $this->assertDatabaseEmpty('pengguna_sesi');
    }

    public function test_api01_malformed_profile_fails_closed(): void
    {
        $this->pdo(['unit_ids' => [42]]);
        $this->masuk()->assertServiceUnavailable()->assertJsonPath('error.code', 'ERR-HTTP-503');
        $this->assertDatabaseEmpty('pengguna_sesi');
    }

    public function test_api01_fake_login_can_find_seeded_account(): void
    {
        $this->seedFake();
        $this->masuk()->assertOk()->assertJsonPath('data.unit', [self::UNIT_BN, self::UNIT_JM]);
        Http::assertNothingSent();
    }

    public function test_api02_revokes_only_used_token_and_api03_requires_bearer(): void
    {
        $this->seedFake();
        $token = $this->masuk()->assertOk()->json('data.token');
        $lain = $this->masuk()->assertOk()->json('data.token');
        $this->getJson('/api/v1/me')->assertUnauthorized();
        $this->app['auth']->forgetGuards();
        $this->postJson('/api/v1/auth/logout', headers: ['Authorization' => 'Bearer '.$token])->assertOk();
        $this->app['auth']->forgetGuards();
        $this->getJson('/api/v1/me', ['Authorization' => 'Bearer '.$token])->assertUnauthorized();
        $this->app['auth']->forgetGuards();
        $this->getJson('/api/v1/me', ['Authorization' => 'Bearer '.$lain])->assertOk()->assertJsonPath('data.peran', 'MANAJER_KEBUN');
    }

    /**
     * Tamu pada rute terjaga harus menerima 401, APA PUN header Accept-nya.
     *
     * Tanpa `redirectGuestsTo(null)` di bootstrap/app.php, Authenticate mencoba
     * mengarahkan ke `route('login')` yang tidak ada di aplikasi khusus-API ini,
     * sehingga 401 berubah jadi RouteNotFoundException → 500. Uji di atas tidak
     * menangkapnya karena getJson() mengirim Accept: application/json, dan
     * Authenticate melewati pengalihan untuk permintaan JSON.
     */
    public function test_api03_tamu_dapat_401_meski_tanpa_accept_json(): void
    {
        $this->seedFake();

        foreach (['*/*', 'text/html', ''] as $accept) {
            $this->app['auth']->forgetGuards();
            $this->call('GET', '/api/v1/me', server: ['HTTP_ACCEPT' => $accept])
                ->assertUnauthorized()
                ->assertJsonPath('error.code', 'ERR-HTTP-401');
        }
    }

    public function test_srs05_token_slides_and_expires_after_eight_inactive_hours(): void
    {
        $this->seedFake();
        $token = $this->masuk()->assertOk()->json('data.token');
        $expires = PersonalAccessToken::findToken($token)->expires_at;
        $this->travel(7)->hours();
        $this->getJson('/api/v1/me', ['Authorization' => 'Bearer '.$token])->assertOk();
        self::assertTrue(PersonalAccessToken::findToken($token)->expires_at->greaterThan($expires));
        $this->travel(8)->hours();
        $this->travel(1)->seconds();
        $this->app['auth']->forgetGuards();
        $this->getJson('/api/v1/me', ['Authorization' => 'Bearer '.$token])->assertUnauthorized();
    }

    public function test_job03_refreshes_fake_scope_from_seeded_record(): void
    {
        $this->seedFake();
        $token = $this->masuk()->assertOk()->json('data.token');
        PenggunaFake::query()->where('email', self::EMAIL)->firstOrFail()
            ->update(['peran' => 'KERANI', 'unit_refs' => [self::UNIT_KP]]);
        $this->travel(61)->minutes();
        self::assertSame(0, Artisan::call('rkap:segarkan-sesi'));
        $this->getJson('/api/v1/me', ['Authorization' => 'Bearer '.$token])
            ->assertOk()->assertJsonPath('data.peran', 'KERANI')->assertJsonPath('data.unit', [self::UNIT_KP]);
    }

    public function test_job03_pdo_scope_requires_relogin_after_one_hour(): void
    {
        $this->pdo();
        $token = $this->masuk()->assertOk()->json('data.token');
        $this->travel(61)->minutes();
        $this->getJson('/api/v1/me', ['Authorization' => 'Bearer '.$token])->assertUnauthorized();
        self::assertNull(PersonalAccessToken::findToken($token));
        $this->assertDatabaseHas('pengguna_sesi', ['pdo_user_id' => self::ID]);
        Http::assertSentCount(2);
    }

    public function test_job03_refreshes_configured_pdo_scope(): void
    {
        config(['rkap_auth.access_token' => 'layanan']);
        $url = self::PDO_URL.'/api/v1/integration/users/'.self::ID.'/access';
        Http::fake([$url => Http::response(['success' => true, 'data' => [
            'id' => self::ID, 'name' => 'Uji', 'email' => self::EMAIL, 'role_code' => 'KERANI',
            'unit_ids' => [self::UNIT_KP], 'is_active' => true,
        ]])]);
        $this->pdo();
        $token = $this->masuk()->assertOk()->json('data.token');
        $this->travel(61)->minutes();
        $this->getJson('/api/v1/me', ['Authorization' => 'Bearer '.$token])
            ->assertOk()->assertJsonPath('data.peran', 'KERANI')->assertJsonPath('data.unit', [self::UNIT_KP]);
        Http::assertSent(fn (Request $r) => $r->url() === $url && $r->hasHeader('Authorization', 'Bearer layanan'));
    }

    public function test_job03_revokes_stale_pdo_tokens_without_pdo_credentials(): void
    {
        $this->pdo();
        $token = $this->masuk()->assertOk()->json('data.token');
        $this->travel(61)->minutes();
        self::assertSame(0, Artisan::call('rkap:segarkan-sesi'));
        self::assertNull(PersonalAccessToken::findToken($token));
        Http::assertSentCount(2);
    }

    public function test_fake_token_is_not_valid_when_switching_to_pdo(): void
    {
        $this->seedFake();
        $token = $this->masuk()->assertOk()->json('data.token');
        config(['rkap_auth.driver' => 'pdo']);
        $this->getJson('/api/v1/me', ['Authorization' => 'Bearer '.$token])->assertUnauthorized();
    }

    public function test_srs06_prd_staff_see_all_units_even_when_profile_has_unit_refs(): void
    {
        $this->pdo(['role_code' => 'STAFF_KEUANGAN', 'unit_ids' => [self::UNIT_KP]]);
        $this->masuk()->assertOk()->assertJsonPath('data.unit', [self::UNIT_KP]);
        self::assertTrue(PenggunaSesi::query()->firstOrFail()->punyaAksesSemuaUnit());
    }

    private function seedFake(): void
    {
        config(['rkap_auth.driver' => 'fake', 'rkap_auth.fake_password' => self::PASSWORD]);
        self::assertSame(0, Artisan::call('rkap:seed-auth'));
    }

    // Peran tambahan RKAP: hanya Admin yang mengelola; peran dan unit divalidasi (SS-RPL bukan unit RKAP, K-44).
    public function test_peran_tambahan_dikelola_admin_rkap(): void
    {
        config(['mcp.fake' => true]);
        $admin = $this->tokenSesi('ADMIN', 'admin@rkap.test');
        $ssRpl = collect(json_decode(file_get_contents(base_path('tests/Fixtures/mcp/barumun-pdo/list_units.json')), true))
            ->firstWhere('code', 'SS-RPL')['id'];
        $this->putJson('/api/v1/pengguna-rkap', ['email' => self::EMAIL, 'peran' => 'MANAJER_KEUANGAN', 'unit_refs' => [self::UNIT_KP]], $admin)
            ->assertUnprocessable();
        $this->putJson('/api/v1/pengguna-rkap', ['email' => self::EMAIL, 'peran' => 'STAFF_AGRONOMI', 'unit_refs' => [$ssRpl]], $admin)
            ->assertUnprocessable();
        $this->putJson('/api/v1/pengguna-rkap', ['email' => strtoupper(self::EMAIL), 'nama' => 'Staf Agronomi',
            'peran' => 'STAFF_AGRONOMI', 'unit_refs' => [self::UNIT_KP]], $admin)->assertOk()->assertJsonPath('data.email', self::EMAIL);
        $id = $this->getJson('/api/v1/pengguna-rkap', $admin)->assertOk()->assertJsonCount(1, 'data')->json('data.0.id');
        $this->assertDatabaseHas('audit_log', ['objek_jenis' => 'peran_rkap', 'aksi' => 'buat']);

        $this->getJson('/api/v1/pengguna-rkap', $this->tokenSesi('MANAJER_KEUANGAN', 'mk@rkap.test'))->assertForbidden();
        $this->deleteJson('/api/v1/pengguna-rkap/'.$id, [], $admin)->assertOk();
        $this->assertDatabaseCount('peran_rkap', 0);
    }

    // Login tetap lewat akun PDO; peran PDO apa pun diganti Staff Agronomi dengan unit dari RKAP.
    public function test_login_pdo_memakai_peran_tambahan_rkap(): void
    {
        $this->peranTambahan();
        $this->pdo(['role_code' => 'PERAN_LAIN_PDO']);
        $this->masuk()->assertOk()->assertJsonPath('data.peran', 'STAFF_AGRONOMI')->assertJsonPath('data.unit', [self::UNIT_KP]);
    }

    public function test_peran_tambahan_tidak_menghidupkan_akun_pdo_nonaktif(): void
    {
        $this->peranTambahan();
        $this->pdo(['is_active' => false]);
        $this->masuk()->assertForbidden();
    }

    private function peranTambahan(): void
    {
        DB::table('peran_rkap')->insert(['id' => (string) Str::uuid(), 'email' => self::EMAIL, 'peran' => 'STAFF_AGRONOMI',
            'unit_refs' => json_encode([self::UNIT_KP]), 'created_at' => now(), 'updated_at' => now()]);
    }

    private function tokenSesi(string $peran, string $email): array
    {
        $sesi = PenggunaSesi::create(['pdo_user_id' => (string) Str::uuid(), 'nama' => $peran, 'email' => $email,
            'peran' => $peran, 'unit_refs' => [], 'diperbarui_pada' => now()]);

        return ['Authorization' => 'Bearer '.$sesi->createToken('RKAP PDO')->plainTextToken];
    }

    private function masuk(): TestResponse
    {
        return $this->postJson('/api/v1/auth/login', ['email' => self::EMAIL, 'password' => self::PASSWORD]);
    }

    private function pdo(array $override = []): void
    {
        Http::fake([
            self::PDO_URL.'/api/v1/auth/login' => Http::response(['success' => true, 'data' => ['access_token' => 'pdo-token-sementara']]),
            self::PDO_URL.'/api/v1/integration/whoami' => Http::response(['success' => true, 'data' => [
                'id' => self::ID,
                'name' => 'Manajer Kebun',
                'email' => self::EMAIL,
                'role_code' => 'MANAJER_KEBUN',
                'unit_ids' => [self::UNIT_BN, self::UNIT_JM],
                'is_active' => true,
                ...$override,
            ]]),
        ]);
    }
}
