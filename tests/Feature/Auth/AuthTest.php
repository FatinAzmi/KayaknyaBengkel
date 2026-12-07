<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class AuthTest extends TestCase
{
    use RefreshDatabase;

    private function registerPayload(array $override = []): array
    {
        return array_merge([
            'name' => 'Budi Santoso',
            'phone' => '081234567890',
            'email' => 'budi@example.test',
            'password' => 'rahasia123',
        ], $override);
    }

    private function makeCustomer(): User
    {
        return User::factory()->create([
            'phone' => '081234567890',
            'email' => 'budi@example.test',
            'password' => 'rahasia123',
        ]);
    }

    // ---- E01 registrasi ----

    public function test_registrasi_berhasil_menghasilkan_pelanggan(): void
    {
        $this->postJson('/api/v1/auth/register', $this->registerPayload())
            ->assertCreated()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.role', 'pelanggan')
            ->assertJsonPath('data.phone', '081234567890')
            ->assertJsonMissingPath('data.password');

        $user = User::firstWhere('phone', '081234567890');
        $this->assertTrue(Hash::check('rahasia123', $user->password));
        $this->assertNotSame('rahasia123', $user->password);
    }

    public function test_peran_tidak_bisa_diisi_dari_request(): void
    {
        $this->postJson('/api/v1/auth/register', $this->registerPayload(['role' => 'admin']))
            ->assertCreated()
            ->assertJsonPath('data.role', 'pelanggan');

        $this->assertDatabaseHas('users', ['phone' => '081234567890', 'role' => 'pelanggan']);
    }

    public function test_nomor_hp_diseragamkan_ke_bentuk_lokal(): void
    {
        $this->postJson('/api/v1/auth/register', $this->registerPayload(['phone' => '+62 812-3456-7890']))
            ->assertCreated()
            ->assertJsonPath('data.phone', '081234567890');
    }

    public function test_email_boleh_kosong(): void
    {
        $this->postJson('/api/v1/auth/register', $this->registerPayload(['email' => null]))
            ->assertCreated()
            ->assertJsonPath('data.email', null);
    }

    public function test_registrasi_data_kosong_menghasilkan_422_dengan_detail_field(): void
    {
        $this->postJson('/api/v1/auth/register', [])
            ->assertUnprocessable()
            ->assertJsonPath('success', false)
            ->assertJsonPath('error.code', 'VALIDATION_FAILED')
            ->assertJsonStructure(['error' => ['details' => ['name', 'phone', 'password']]]);
    }

    public function test_registrasi_menolak_nomor_hp_dan_email_ganda(): void
    {
        $this->makeCustomer();

        $this->postJson('/api/v1/auth/register', $this->registerPayload())
            ->assertUnprocessable()
            ->assertJsonStructure(['error' => ['details' => ['phone', 'email']]]);
    }

    public function test_registrasi_menolak_password_lemah_dan_nomor_tidak_valid(): void
    {
        $this->postJson('/api/v1/auth/register', $this->registerPayload(['password' => 'abc', 'phone' => '12345']))
            ->assertUnprocessable()
            ->assertJsonStructure(['error' => ['details' => ['password', 'phone']]]);

        $this->postJson('/api/v1/auth/register', $this->registerPayload(['password' => 'hanyahuruf']))
            ->assertUnprocessable()
            ->assertJsonStructure(['error' => ['details' => ['password']]]);
    }

    // ---- E02 login ----

    public function test_login_dengan_nomor_hp_berhasil(): void
    {
        $this->makeCustomer();

        $this->postJson('/api/v1/auth/login', ['login' => '081234567890', 'password' => 'rahasia123'])
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.token_type', 'Bearer')
            ->assertJsonPath('data.user.role', 'pelanggan')
            ->assertJsonStructure([
                'data' => ['token', 'token_type', 'expires_at', 'user' => ['id', 'name', 'phone', 'email', 'role']],
            ])
            ->assertJsonMissingPath('data.user.password');
    }

    public function test_login_dengan_email_dan_format_nomor_berbeda_berhasil(): void
    {
        $this->makeCustomer();

        $this->postJson('/api/v1/auth/login', ['login' => 'BUDI@example.test', 'password' => 'rahasia123'])
            ->assertOk();

        $this->postJson('/api/v1/auth/login', ['login' => '+6281234567890', 'password' => 'rahasia123'])
            ->assertOk();
    }

    public function test_login_gagal_memberi_pesan_sama_untuk_akun_salah_dan_password_salah(): void
    {
        $this->makeCustomer();

        $passwordSalah = $this->postJson('/api/v1/auth/login', ['login' => '081234567890', 'password' => 'salah12345'])
            ->assertUnauthorized()
            ->assertJsonPath('error.code', 'INVALID_CREDENTIALS')
            ->assertJsonPath('error.message', 'Nomor HP/email atau password salah');

        $akunTidakAda = $this->postJson('/api/v1/auth/login', ['login' => '089999999999', 'password' => 'rahasia123'])
            ->assertUnauthorized();

        $this->assertSame($passwordSalah->json('error'), $akunTidakAda->json('error'));
    }

    public function test_login_data_kosong_menghasilkan_422(): void
    {
        $this->postJson('/api/v1/auth/login', [])
            ->assertUnprocessable()
            ->assertJsonPath('error.code', 'VALIDATION_FAILED')
            ->assertJsonStructure(['error' => ['details' => ['login', 'password']]]);
    }

    public function test_login_dibatasi_lima_kali_per_menit(): void
    {
        $this->makeCustomer();

        for ($i = 0; $i < 5; $i++) {
            $this->postJson('/api/v1/auth/login', ['login' => '081234567890', 'password' => 'salah12345'])
                ->assertUnauthorized();
        }

        $this->postJson('/api/v1/auth/login', ['login' => '081234567890', 'password' => 'rahasia123'])
            ->assertStatus(429)
            ->assertJsonPath('success', false)
            ->assertJsonPath('error.code', 'TOO_MANY_REQUESTS')
            ->assertHeader('Retry-After');
    }

    // ---- E03 logout ----

    public function test_logout_mencabut_token(): void
    {
        $this->makeCustomer();

        $token = $this->postJson('/api/v1/auth/login', ['login' => '081234567890', 'password' => 'rahasia123'])
            ->json('data.token');

        $this->withToken($token)->postJson('/api/v1/auth/logout')->assertNoContent();
        $this->assertDatabaseCount('personal_access_tokens', 0);

        // Guard menyimpan pengguna dalam satu proses pengujian; reset agar token dicek ulang.
        $this->app['auth']->forgetGuards();

        $this->withToken($token)->postJson('/api/v1/auth/logout')
            ->assertUnauthorized()
            ->assertJsonPath('error.code', 'UNAUTHENTICATED');
    }

    public function test_logout_tanpa_token_menghasilkan_401(): void
    {
        $this->postJson('/api/v1/auth/logout')
            ->assertUnauthorized()
            ->assertJsonPath('success', false)
            ->assertJsonPath('error.code', 'UNAUTHENTICATED');
    }

    public function test_token_kedaluwarsa_ditolak(): void
    {
        $user = $this->makeCustomer();
        $token = $user->createToken('uji', ['*'], now()->subMinute())->plainTextToken;

        $this->withToken($token)->postJson('/api/v1/auth/logout')->assertUnauthorized();
    }
}
