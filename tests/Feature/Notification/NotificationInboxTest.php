<?php

namespace Tests\Feature\Notification;

use App\Models\User;
use App\Modules\Notification\Models\UserNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class NotificationInboxTest extends TestCase
{
    use RefreshDatabase;

    private function notif(User $user, array $attrs = []): UserNotification
    {
        return UserNotification::create(array_merge([
            'user_id' => $user->id,
            'type' => 'booking_status',
            'title' => 'Kendaraan diterima',
            'body' => 'Kendaraan B 1234 XYZ telah diterima bengkel.',
        ], $attrs));
    }

    public function test_pelanggan_hanya_melihat_notifikasi_miliknya_terbaru_dulu(): void
    {
        $user = User::factory()->create();
        $lain = User::factory()->create();
        $a = $this->notif($user, ['title' => 'Pertama']);
        $b = $this->notif($user, ['title' => 'Kedua']);
        $this->notif($lain, ['title' => 'Milik orang lain']);
        Sanctum::actingAs($user);

        $this->getJson('/api/v1/notifications')
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('data.0.id', $b->id)
            ->assertJsonPath('data.1.id', $a->id)
            ->assertJsonPath('data.0.is_read', false)
            ->assertJsonPath('data.0.read_at', null)
            ->assertJsonPath('meta.total', 2)
            ->assertJsonPath('meta.unread_count', 2)
            ->assertJsonStructure(['data' => [['id', 'type', 'title', 'body', 'booking_id', 'sent_at', 'read_at', 'is_read']]]);
    }

    public function test_filter_belum_dibaca_dan_hitungan_belum_dibaca(): void
    {
        $user = User::factory()->create();
        $this->notif($user, ['read_at' => now()]);
        $belum = $this->notif($user);
        Sanctum::actingAs($user);

        $this->getJson('/api/v1/notifications?unread=1')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $belum->id)
            ->assertJsonPath('meta.unread_count', 1);

        $this->getJson('/api/v1/notifications?unread=0')->assertOk()->assertJsonCount(2, 'data');
        $this->getJson('/api/v1/notifications?unread=abc')->assertStatus(422);
    }

    public function test_menandai_dibaca_bersifat_idempoten(): void
    {
        $user = User::factory()->create();
        $n = $this->notif($user);
        Sanctum::actingAs($user);

        $this->patchJson("/api/v1/notifications/{$n->id}/read")
            ->assertOk()
            ->assertJsonPath('data.is_read', true);

        $pertama = $n->fresh()->read_at;
        $this->assertNotNull($pertama);

        $this->travel(5)->minutes();
        $this->patchJson("/api/v1/notifications/{$n->id}/read")->assertOk();

        $this->assertEquals($pertama, $n->fresh()->read_at);
    }

    public function test_tidak_bisa_menandai_notifikasi_orang_lain(): void
    {
        $n = $this->notif(User::factory()->create());
        Sanctum::actingAs(User::factory()->create());

        $this->patchJson("/api/v1/notifications/{$n->id}/read")->assertForbidden();

        $this->assertNull($n->fresh()->read_at);
    }

    public function test_notifikasi_tidak_ada_404(): void
    {
        Sanctum::actingAs(User::factory()->create());

        $this->patchJson('/api/v1/notifications/99999/read')->assertNotFound();
    }

    public function test_admin_dan_mekanik_ditolak_dan_tanpa_login_401(): void
    {
        $n = $this->notif(User::factory()->create());

        $this->getJson('/api/v1/notifications')->assertUnauthorized();
        $this->patchJson("/api/v1/notifications/{$n->id}/read")->assertUnauthorized();

        foreach ([User::factory()->admin()->create(), User::factory()->mekanik()->create()] as $user) {
            Sanctum::actingAs($user);
            $this->getJson('/api/v1/notifications')->assertForbidden();
            $this->patchJson("/api/v1/notifications/{$n->id}/read")->assertForbidden();
        }
    }

    public function test_per_page_dibatasi_maksimum_100(): void
    {
        Sanctum::actingAs(User::factory()->create());

        $this->getJson('/api/v1/notifications?per_page=1000')->assertJsonPath('meta.per_page', 100);
    }
}
