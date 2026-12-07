<?php

namespace Tests\Feature\Notification;

use App\Models\User;
use App\Modules\Notification\Models\DeviceToken;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class DeviceTokenApiTest extends TestCase
{
    use RefreshDatabase;

    private const URL = '/api/v1/device-tokens';

    private function token(string $suffix = 'a'): string
    {
        return 'fcm-token-'.str_repeat($suffix, 40);
    }

    public function test_pelanggan_menyimpan_token_perangkat(): void
    {
        $user = User::factory()->create();
        Sanctum::actingAs($user);

        $this->postJson(self::URL, ['token' => $this->token(), 'platform' => 'android'])
            ->assertCreated()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.platform', 'android')
            ->assertJsonMissingPath('data.token');

        $this->assertDatabaseHas('device_tokens', ['user_id' => $user->id, 'token' => $this->token(), 'platform' => 'android']);
    }

    public function test_token_yang_sama_dari_pengguna_yang_sama_tidak_menggandakan(): void
    {
        $user = User::factory()->create();
        Sanctum::actingAs($user);

        $this->postJson(self::URL, ['token' => $this->token(), 'platform' => 'android'])->assertCreated();
        $this->postJson(self::URL, ['token' => $this->token(), 'platform' => 'ios'])->assertCreated();

        $this->assertSame(1, DeviceToken::count());
        $this->assertSame('ios', DeviceToken::first()->platform);
    }

    public function test_token_berpindah_ke_akun_terbaru_pada_perangkat_bersama(): void
    {
        $lama = User::factory()->create();
        $baru = User::factory()->create();

        Sanctum::actingAs($lama);
        $this->postJson(self::URL, ['token' => $this->token(), 'platform' => 'android'])->assertCreated();

        Sanctum::actingAs($baru);
        $this->postJson(self::URL, ['token' => $this->token(), 'platform' => 'android'])->assertCreated();

        $this->assertSame(1, DeviceToken::count());
        $this->assertSame($baru->id, DeviceToken::first()->user_id);
    }

    public function test_user_id_dari_body_diabaikan(): void
    {
        $user = User::factory()->create();
        $lain = User::factory()->create();
        Sanctum::actingAs($user);

        $this->postJson(self::URL, ['token' => $this->token(), 'platform' => 'web', 'user_id' => $lain->id])->assertCreated();

        $this->assertSame($user->id, DeviceToken::first()->user_id);
    }

    public function test_pengguna_dapat_memiliki_beberapa_perangkat_tetapi_dibatasi(): void
    {
        $user = User::factory()->create();
        Sanctum::actingAs($user);
        $max = (int) config('kayaknya.max_device_tokens');

        for ($i = 0; $i < $max + 2; $i++) {
            $this->postJson(self::URL, ['token' => $this->token().$i, 'platform' => 'android'])->assertCreated();
        }

        $this->assertSame($max, DeviceToken::where('user_id', $user->id)->count());
        // Yang terlama dipangkas, yang terbaru tetap ada.
        $this->assertDatabaseMissing('device_tokens', ['token' => $this->token().'0']);
        $this->assertDatabaseHas('device_tokens', ['token' => $this->token().($max + 1)]);
    }

    public function test_admin_dan_mekanik_ditolak_403(): void
    {
        foreach ([User::factory()->admin()->create(), User::factory()->mekanik()->create()] as $user) {
            Sanctum::actingAs($user);
            $this->postJson(self::URL, ['token' => $this->token(), 'platform' => 'android'])->assertForbidden();
        }

        $this->assertSame(0, DeviceToken::count());
    }

    public function test_tanpa_login_401(): void
    {
        $this->postJson(self::URL, ['token' => $this->token(), 'platform' => 'android'])->assertUnauthorized();
    }

    public function test_validasi_input(): void
    {
        Sanctum::actingAs(User::factory()->create());

        $this->postJson(self::URL, [])->assertStatus(422)->assertJsonPath('error.code', 'VALIDATION_FAILED');
        $this->postJson(self::URL, ['platform' => 'android'])->assertStatus(422);
        $this->postJson(self::URL, ['token' => $this->token()])->assertStatus(422);
        $this->postJson(self::URL, ['token' => $this->token(), 'platform' => 'symbian'])->assertStatus(422);
        $this->postJson(self::URL, ['token' => 'pendek', 'platform' => 'android'])->assertStatus(422);
        $this->postJson(self::URL, ['token' => str_repeat('x', 256), 'platform' => 'android'])->assertStatus(422);
        $this->postJson(self::URL, ['token' => ['a'], 'platform' => 'android'])->assertStatus(422);
    }
}
