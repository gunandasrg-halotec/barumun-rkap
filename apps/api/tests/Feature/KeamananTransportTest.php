<?php

namespace Tests\Feature;

use Tests\TestCase;

// SRS-35.
final class KeamananTransportTest extends TestCase
{
    public function test_https_hanya_menerima_header_skema_dari_proxy_terdaftar(): void
    {
        $this->app->instance('env', 'production');
        config(['keamanan.proxy' => ['192.0.2.10']]);

        $this->withServerVariables(['REMOTE_ADDR' => '192.0.2.11'])
            ->getJson('/api/v1/me', ['X-Forwarded-Proto' => 'https'])
            ->assertForbidden();
        $this->withServerVariables(['REMOTE_ADDR' => '192.0.2.10'])
            ->getJson('/api/v1/me', ['X-Forwarded-Proto' => 'https'])
            ->assertUnauthorized();
    }

    public function test_cors_hanya_mengizinkan_origin_web(): void
    {
        config(['cors.allowed_origins_patterns' => ['~^https://web\.example\.test$~D']]);
        $headers = ['Access-Control-Request-Method' => 'POST', 'Access-Control-Request-Headers' => 'authorization'];
        $this->options('/api/v1/auth/login', [], $headers + ['Origin' => 'https://web.example.test'])
            ->assertHeader('Access-Control-Allow-Origin', 'https://web.example.test');
        $this->options('/api/v1/auth/login', [], $headers + ['Origin' => 'https://lain.example.test'])
            ->assertHeaderMissing('Access-Control-Allow-Origin');
    }

    public function test_login_dibatasi_lima_per_menit_per_ip(): void
    {
        foreach (range(1, 5) as $i) {
            $this->postJson('/api/v1/auth/login')->assertUnprocessable();
        }
        $this->postJson('/api/v1/auth/login')->assertTooManyRequests();
        $this->withServerVariables(['REMOTE_ADDR' => '192.0.2.11'])
            ->postJson('/api/v1/auth/login')->assertUnprocessable();
    }
}
