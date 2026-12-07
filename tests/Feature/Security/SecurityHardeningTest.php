<?php

namespace Tests\Feature\Security;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

class SecurityHardeningTest extends TestCase
{
    use RefreshDatabase;

    public function test_header_keamanan_terpasang_pada_respons_api(): void
    {
        $r = $this->getJson('/api/v1/ping');

        $r->assertOk();
        $r->assertHeader('X-Content-Type-Options', 'nosniff');
        $r->assertHeader('X-Frame-Options', 'DENY');
        $r->assertHeader('Referrer-Policy', 'no-referrer');
        $this->assertStringContainsString('no-store', (string) $r->headers->get('Cache-Control'));
    }

    public function test_hsts_hanya_dikirim_pada_koneksi_https(): void
    {
        $this->getJson('/api/v1/ping')->assertHeaderMissing('Strict-Transport-Security');

        $this->getJson('https://localhost/api/v1/ping')->assertHeader('Strict-Transport-Security');
    }

    public function test_permintaan_terlalu_besar_ditolak_413(): void
    {
        config(['kayaknya.max_request_kb' => 1]);

        $this->postJson('/api/v1/auth/login', ['phone' => '0812', 'password' => str_repeat('x', 5000)])
            ->assertStatus(413)
            ->assertJsonPath('success', false)
            ->assertJsonPath('error.code', 'PAYLOAD_TOO_LARGE');
    }

    public function test_https_wajib_menolak_http_biasa_bila_diaktifkan(): void
    {
        config(['kayaknya.require_https' => true]);

        $this->getJson('/api/v1/ping')
            ->assertStatus(403)
            ->assertJsonPath('error.code', 'FORBIDDEN');

        $this->getJson('https://localhost/api/v1/ping')->assertOk();
    }

    public function test_https_tidak_dipaksa_saat_dimatikan(): void
    {
        config(['kayaknya.require_https' => false]);

        $this->getJson('/api/v1/ping')->assertOk();
    }

    public function test_cors_menolak_origin_yang_tidak_terdaftar(): void
    {
        config(['cors.allowed_origins' => ['https://app.contoh.test']]);

        $r = $this->call('OPTIONS', '/api/v1/ping', [], [], [], [
            'HTTP_ORIGIN' => 'https://jahat.test',
            'HTTP_ACCESS_CONTROL_REQUEST_METHOD' => 'GET',
        ]);

        // Pustaka CORS mengirim origin terdaftar (bukan origin peminta), sehingga browser memblokir origin lain.
        $this->assertNotSame('https://jahat.test', $r->headers->get('Access-Control-Allow-Origin'));
        $this->assertNotSame('*', $r->headers->get('Access-Control-Allow-Origin'));
    }

    public function test_cors_mengizinkan_origin_terdaftar(): void
    {
        config(['cors.allowed_origins' => ['https://app.contoh.test']]);

        $r = $this->call('OPTIONS', '/api/v1/ping', [], [], [], [
            'HTTP_ORIGIN' => 'https://app.contoh.test',
            'HTTP_ACCESS_CONTROL_REQUEST_METHOD' => 'GET',
        ]);

        $this->assertSame('https://app.contoh.test', $r->headers->get('Access-Control-Allow-Origin'));
    }

    public function test_galat_500_tidak_membocorkan_detail_internal_saat_debug_mati(): void
    {
        config(['app.debug' => false]);
        Route::middleware('api')->get('/api/v1/_boom', fn () => throw new \RuntimeException('rahasia-koneksi-db'));

        $r = $this->getJson('/api/v1/_boom');

        $r->assertStatus(500)->assertJsonPath('error.code', 'SERVER_ERROR');
        $this->assertStringNotContainsString('rahasia-koneksi-db', $r->getContent());
        $this->assertStringNotContainsString('RuntimeException', $r->getContent());
    }

    public function test_respons_pengguna_tidak_memuat_kata_sandi(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user, 'sanctum');

        $content = $this->getJson('/api/v1/auth/me')->assertOk()->getContent();

        $this->assertStringNotContainsStringIgnoringCase('password', $content);
        $this->assertStringNotContainsStringIgnoringCase('remember_token', $content);
    }
}
