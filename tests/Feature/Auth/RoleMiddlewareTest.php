<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class RoleMiddlewareTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        // Rute khusus pengujian; tidak ada di aplikasi.
        Route::middleware(['auth:sanctum', 'role:admin'])
            ->get('/api/v1/_uji/admin', fn () => response()->json(['ok' => true]));
        Route::middleware(['auth:sanctum', 'role:admin,mekanik'])
            ->get('/api/v1/_uji/staf', fn () => response()->json(['ok' => true]));
        Route::middleware(['auth:sanctum', 'role'])
            ->get('/api/v1/_uji/tanpa-peran', fn () => response()->json(['ok' => true]));
    }

    public function test_pelanggan_ditolak_di_endpoint_admin(): void
    {
        Sanctum::actingAs(User::factory()->create());

        $this->getJson('/api/v1/_uji/admin')
            ->assertForbidden()
            ->assertJsonPath('success', false)
            ->assertJsonPath('error.code', 'FORBIDDEN');
    }

    public function test_admin_diizinkan_di_endpoint_admin(): void
    {
        Sanctum::actingAs(User::factory()->admin()->create());

        $this->getJson('/api/v1/_uji/admin')->assertOk();
    }

    public function test_mekanik_diizinkan_di_endpoint_staf_tetapi_ditolak_di_endpoint_admin(): void
    {
        Sanctum::actingAs(User::factory()->mekanik()->create());

        $this->getJson('/api/v1/_uji/staf')->assertOk();
        $this->getJson('/api/v1/_uji/admin')->assertForbidden();
    }

    public function test_pelanggan_ditolak_di_endpoint_staf(): void
    {
        Sanctum::actingAs(User::factory()->create());

        $this->getJson('/api/v1/_uji/staf')->assertForbidden();
    }

    public function test_tanpa_daftar_peran_semua_ditolak(): void
    {
        Sanctum::actingAs(User::factory()->admin()->create());

        $this->getJson('/api/v1/_uji/tanpa-peran')->assertForbidden();
    }

    public function test_tanpa_login_menghasilkan_401(): void
    {
        $this->getJson('/api/v1/_uji/admin')
            ->assertUnauthorized()
            ->assertJsonPath('error.code', 'UNAUTHENTICATED');
    }
}
