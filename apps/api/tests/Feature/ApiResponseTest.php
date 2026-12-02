<?php

namespace Tests\Feature;

use App\Http\ApiResponse;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Support\Facades\Route;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use Tests\TestCase;

// SRS-01, SRS-02
final class ApiResponseTest extends TestCase
{
    public function test_srs01_framework_health(): void
    {
        $this->get('/up')->assertOk();
    }

    public function test_srs02_success_envelope(): void
    {
        Route::get('/api/v1/uji', fn () => ApiResponse::success(['uji' => true], 'Berhasil.'));

        $this->getJson('/api/v1/uji')->assertOk()->assertExactJson([
            'success' => true,
            'data' => ['uji' => true],
            'message' => 'Berhasil.',
        ]);
    }

    public function test_srs02_not_found_is_json_without_accept_header(): void
    {
        $this->get('/api/v1/tidak-ada')->assertNotFound()->assertExactJson([
            'success' => false,
            'error' => ['code' => 'ERR-HTTP-404', 'message' => 'Halaman API tidak ditemukan.', 'details' => []],
        ]);
    }

    public function test_srs02_method_error_preserves_allow_header(): void
    {
        Route::get('/api/v1/uji', fn () => ApiResponse::success(null));

        $this->postJson('/api/v1/uji')
            ->assertStatus(405)
            ->assertHeader('Allow', 'GET, HEAD')
            ->assertJsonPath('error.code', 'ERR-HTTP-405');
    }

    public function test_srs02_validation_error_contains_details(): void
    {
        Route::post('/api/v1/uji', fn () => throw ValidationException::withMessages(['nama' => 'Nama wajib diisi.']));

        $this->postJson('/api/v1/uji')->assertUnprocessable()->assertExactJson([
            'success' => false,
            'error' => [
                'code' => 'ERR-HTTP-422',
                'message' => 'Data tidak valid.',
                'details' => ['nama' => ['Nama wajib diisi.']],
            ],
        ]);
    }

    public function test_srs02_authentication_error_is_not_an_internal_error(): void
    {
        Route::get('/api/v1/uji', fn () => throw new AuthenticationException);

        $this->getJson('/api/v1/uji')->assertUnauthorized()->assertJsonPath('error.code', 'ERR-HTTP-401');
    }

    public function test_srs02_server_error_hides_exception_in_debug_mode(): void
    {
        Route::get('/api/v1/uji', fn () => throw new RuntimeException('Detail internal pengujian'));

        $this->getJson('/api/v1/uji')->assertStatus(500)->assertExactJson([
            'success' => false,
            'error' => ['code' => 'ERR-HTTP-500', 'message' => 'Terjadi galat pada server.', 'details' => []],
        ]);
    }
}
