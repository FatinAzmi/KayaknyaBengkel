<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class MeTest extends TestCase
{
    use RefreshDatabase;

    public function test_me_mengembalikan_pengguna_yang_login_tanpa_data_sensitif(): void
    {
        $user = User::factory()->mekanik()->create();
        Sanctum::actingAs($user);

        $this->getJson('/api/v1/auth/me')
            ->assertOk()
            ->assertJsonPath('data.id', $user->id)
            ->assertJsonPath('data.role', 'mekanik')
            ->assertJsonStructure(['data' => ['id', 'name', 'phone', 'email', 'role']])
            ->assertJsonMissingPath('data.password');
    }

    public function test_me_tanpa_token_atau_token_dicabut_401(): void
    {
        $this->getJson('/api/v1/auth/me')->assertUnauthorized();

        $user = User::factory()->create();
        $token = $user->createToken('uji')->plainTextToken;
        $this->withToken($token)->getJson('/api/v1/auth/me')->assertOk();

        $this->withToken($token)->postJson('/api/v1/auth/logout')->assertNoContent();
        $this->app['auth']->forgetGuards();

        $this->withToken($token)->getJson('/api/v1/auth/me')->assertUnauthorized();
    }
}
