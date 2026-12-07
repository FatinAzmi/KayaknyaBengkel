<?php

namespace Tests\Feature\Catalog;

use App\Models\User;
use App\Modules\Booking\Enums\BookingStatus;
use App\Modules\Booking\Models\Booking;
use App\Modules\Catalog\Models\ServiceType;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class ServiceAdminTest extends TestCase
{
    use RefreshDatabase;


    private int $urutSlot = 0;

    /** Slot unik per pemanggilan, karena factory bawaan selalu memakai tanggal dan jam yang sama (UNIQUE). */
    private function slotId(): int
    {
        $start = \Carbon\Carbon::createFromTime(6, 0)->addMinutes(30 * $this->urutSlot++);

        return \App\Modules\Slot\Models\Slot::factory()->create([
            'slot_date' => '2026-11-01',
            'start_time' => $start->format('H:i:s'),
            'end_time' => $start->copy()->addMinutes(30)->format('H:i:s'),
        ])->id;
    }
    private function payload(array $override = []): array
    {
        return array_merge([
            'name' => 'Cuci Mesin',
            'slot_units' => 2,
            'duration_minutes' => 60,
            'interval_days' => 120,
            'interval_km' => 8000,
        ], $override);
    }

    public function test_admin_menambah_jenis_servis(): void
    {
        Sanctum::actingAs(User::factory()->admin()->create());

        $this->postJson('/api/v1/services', $this->payload())
            ->assertCreated()
            ->assertJsonPath('data.name', 'Cuci Mesin')
            ->assertJsonPath('data.slot_units', 2)
            ->assertJsonPath('data.is_active', true);

        $this->assertDatabaseHas('service_types', ['name' => 'Cuci Mesin', 'interval_km' => 8000, 'is_active' => true]);
    }

    public function test_interval_boleh_kosong(): void
    {
        Sanctum::actingAs(User::factory()->admin()->create());

        $this->postJson('/api/v1/services', $this->payload(['interval_days' => null, 'interval_km' => null]))
            ->assertCreated()
            ->assertJsonPath('data.interval_days', null)
            ->assertJsonPath('data.interval_km', null);
    }

    public function test_hanya_admin_yang_boleh_mengelola_katalog(): void
    {
        $servis = ServiceType::factory()->create();

        foreach ([User::factory()->create(), User::factory()->mekanik()->create()] as $user) {
            Sanctum::actingAs($user);
            $this->postJson('/api/v1/services', $this->payload())->assertForbidden();
            $this->putJson("/api/v1/services/{$servis->id}", $this->payload())->assertForbidden();
        }

        $this->assertDatabaseCount('service_types', 1);
    }

    public function test_tanpa_login_401(): void
    {
        $this->postJson('/api/v1/services', $this->payload())->assertUnauthorized();
        $this->putJson('/api/v1/services/1', $this->payload())->assertUnauthorized();
    }

    public function test_validasi_input(): void
    {
        Sanctum::actingAs(User::factory()->admin()->create());
        ServiceType::factory()->create(['name' => 'Ganti Oli']);

        $this->postJson('/api/v1/services', [])->assertStatus(422)
            ->assertJsonStructure(['errors' => ['name', 'slot_units', 'duration_minutes']]);
        $this->postJson('/api/v1/services', $this->payload(['name' => 'Ganti Oli']))->assertStatus(422)
            ->assertJsonStructure(['errors' => ['name']]);
        $this->postJson('/api/v1/services', $this->payload(['slot_units' => 0]))->assertStatus(422);
        $this->postJson('/api/v1/services', $this->payload(['slot_units' => 11]))->assertStatus(422);
        $this->postJson('/api/v1/services', $this->payload(['duration_minutes' => 1]))->assertStatus(422);
        $this->postJson('/api/v1/services', $this->payload(['interval_days' => 0]))->assertStatus(422);
        $this->postJson('/api/v1/services', $this->payload(['is_active' => 'mungkin']))->assertStatus(422);
        $this->postJson('/api/v1/services', $this->payload(['name' => str_repeat('a', 101)]))->assertStatus(422);

        $this->assertDatabaseCount('service_types', 1);
    }

    public function test_admin_mengubah_jenis_servis_dan_nama_sendiri_tidak_dianggap_ganda(): void
    {
        Sanctum::actingAs(User::factory()->admin()->create());
        $servis = ServiceType::factory()->create(['name' => 'Tune Up', 'slot_units' => 2]);

        $this->putJson("/api/v1/services/{$servis->id}", $this->payload(['name' => 'Tune Up', 'duration_minutes' => 150, 'slot_units' => 2]))
            ->assertOk()
            ->assertJsonPath('data.duration_minutes', 150);

        $this->assertSame(150, $servis->fresh()->duration_minutes);
    }

    public function test_nama_tidak_boleh_sama_dengan_servis_lain_saat_ubah(): void
    {
        Sanctum::actingAs(User::factory()->admin()->create());
        ServiceType::factory()->create(['name' => 'Ganti Oli']);
        $lain = ServiceType::factory()->create(['name' => 'Tune Up']);

        $this->putJson("/api/v1/services/{$lain->id}", $this->payload(['name' => 'Ganti Oli']))->assertStatus(422);
    }

    public function test_ubah_jenis_servis_tidak_ada_404(): void
    {
        Sanctum::actingAs(User::factory()->admin()->create());

        $this->putJson('/api/v1/services/99999', $this->payload())->assertNotFound();
    }

    public function test_menonaktifkan_menyembunyikan_dari_pelanggan_tetapi_admin_tetap_melihat(): void
    {
        $admin = User::factory()->admin()->create();
        Sanctum::actingAs($admin);
        $servis = ServiceType::factory()->create(['name' => 'Servis Lama', 'slot_units' => 1]);

        $this->putJson("/api/v1/services/{$servis->id}", $this->payload(['name' => 'Servis Lama', 'slot_units' => 1, 'is_active' => false]))
            ->assertOk()
            ->assertJsonPath('data.is_active', false);

        $this->getJson('/api/v1/services')->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.is_active', false);

        Sanctum::actingAs(User::factory()->create());
        $this->getJson('/api/v1/services')->assertOk()->assertJsonCount(0, 'data');
    }

    public function test_ubah_tanpa_is_active_tidak_mengubah_status_aktif(): void
    {
        Sanctum::actingAs(User::factory()->admin()->create());
        $servis = ServiceType::factory()->inactive()->create(['slot_units' => 1]);

        $this->putJson("/api/v1/services/{$servis->id}", $this->payload(['slot_units' => 1]))->assertOk();

        $this->assertFalse((bool) $servis->fresh()->is_active);
    }

    public function test_unit_slot_tidak_bisa_diubah_saat_ada_booking_aktif(): void
    {
        Sanctum::actingAs(User::factory()->admin()->create());
        $servis = ServiceType::factory()->create(['slot_units' => 1]);
        Booking::factory()->create(['service_type_id' => $servis->id, 'status' => BookingStatus::Dibooking]);

        $this->putJson("/api/v1/services/{$servis->id}", $this->payload(['name' => $servis->name, 'slot_units' => 3]))
            ->assertStatus(409)
            ->assertJsonPath('error.code', 'CONFLICT');

        $this->assertSame(1, $servis->fresh()->slot_units);

        // Bidang lain tetap boleh diubah.
        $this->putJson("/api/v1/services/{$servis->id}", $this->payload(['name' => $servis->name, 'slot_units' => 1, 'duration_minutes' => 99]))
            ->assertOk();
    }

    public function test_unit_slot_boleh_diubah_bila_booking_sudah_selesai_atau_batal(): void
    {
        Sanctum::actingAs(User::factory()->admin()->create());
        $servis = ServiceType::factory()->create(['slot_units' => 1]);
        Booking::factory()->create(['slot_id' => $this->slotId(), 'service_type_id' => $servis->id, 'status' => BookingStatus::Selesai]);
        Booking::factory()->create(['slot_id' => $this->slotId(), 'service_type_id' => $servis->id, 'status' => BookingStatus::Dibatalkan]);

        $this->putJson("/api/v1/services/{$servis->id}", $this->payload(['name' => $servis->name, 'slot_units' => 3]))
            ->assertOk()
            ->assertJsonPath('data.slot_units', 3);
    }

    public function test_peran_lain_tidak_melihat_is_active(): void
    {
        ServiceType::factory()->create();
        Sanctum::actingAs(User::factory()->mekanik()->create());

        $this->getJson('/api/v1/services')->assertOk()->assertJsonMissingPath('data.0.is_active');
    }
}
