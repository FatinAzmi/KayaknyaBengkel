<?php

namespace Tests\Feature\Vehicle;

use App\Models\User;
use App\Modules\Booking\Models\Booking;
use App\Modules\Booking\Models\ServiceHistory;
use App\Modules\Catalog\Models\ServiceType;
use App\Modules\Vehicle\Models\Vehicle;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class VehicleHistoryTest extends TestCase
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
    private function riwayat(Vehicle $vehicle, string $tanggal, string $namaServis = 'Ganti Oli', int $km = 10000): ServiceHistory
    {
        $service = ServiceType::factory()->create(['name' => $namaServis.' '.$tanggal]);
        $booking = Booking::factory()->create([
            'user_id' => $vehicle->user_id, 'vehicle_id' => $vehicle->id, 'service_type_id' => $service->id, 'slot_id' => $this->slotId(), 'status' => 'selesai',
        ]);

        return ServiceHistory::create([
            'booking_id' => $booking->id, 'vehicle_id' => $vehicle->id, 'service_type_id' => $service->id,
            'service_date' => $tanggal, 'odometer_km' => $km, 'notes' => 'Catatan '.$tanggal,
            'next_due_date' => '2027-06-01', 'next_due_km' => $km + 5000,
        ]);
    }

    public function test_pemilik_melihat_riwayat_servis_kendaraannya_terbaru_dulu(): void
    {
        $user = User::factory()->create();
        $vehicle = Vehicle::factory()->create(['user_id' => $user->id]);
        $lama = $this->riwayat($vehicle, '2026-01-10', km: 5000);
        $baru = $this->riwayat($vehicle, '2026-06-10', km: 10000);
        $this->riwayat(Vehicle::factory()->create(), '2026-03-01'); // kendaraan lain
        Sanctum::actingAs($user);

        $this->getJson("/api/v1/vehicles/{$vehicle->id}/history")
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('data.0.id', $baru->id)
            ->assertJsonPath('data.0.service_date', '2026-06-10')
            ->assertJsonPath('data.0.odometer_km', 10000)
            ->assertJsonPath('data.0.next_due_km', 15000)
            ->assertJsonPath('data.0.service.name', 'Ganti Oli 2026-06-10')
            ->assertJsonPath('data.0.booking_code', $baru->booking->code)
            ->assertJsonPath('data.1.id', $lama->id)
            ->assertJsonStructure([
                'data' => [['id', 'booking_id', 'booking_code', 'service' => ['id', 'name'], 'service_date', 'odometer_km', 'notes', 'next_due_date', 'next_due_km']],
                'meta' => ['current_page', 'per_page', 'total', 'last_page'],
            ]);
    }

    public function test_kendaraan_tanpa_riwayat_mengembalikan_daftar_kosong(): void
    {
        $user = User::factory()->create();
        $vehicle = Vehicle::factory()->create(['user_id' => $user->id]);
        Sanctum::actingAs($user);

        $this->getJson("/api/v1/vehicles/{$vehicle->id}/history")->assertOk()->assertJsonCount(0, 'data')->assertJsonPath('meta.total', 0);
    }

    public function test_admin_boleh_melihat_riwayat_kendaraan_mana_pun(): void
    {
        $vehicle = Vehicle::factory()->create();
        $this->riwayat($vehicle, '2026-06-10');
        Sanctum::actingAs(User::factory()->admin()->create());

        $this->getJson("/api/v1/vehicles/{$vehicle->id}/history")->assertOk()->assertJsonCount(1, 'data');
    }

    public function test_pelanggan_lain_ditolak_403_dan_mekanik_403(): void
    {
        $vehicle = Vehicle::factory()->create();
        $this->riwayat($vehicle, '2026-06-10');

        Sanctum::actingAs(User::factory()->create());
        $this->getJson("/api/v1/vehicles/{$vehicle->id}/history")->assertForbidden();

        Sanctum::actingAs(User::factory()->mekanik()->create());
        $this->getJson("/api/v1/vehicles/{$vehicle->id}/history")->assertForbidden();
    }

    public function test_kendaraan_tidak_ada_404_dan_tanpa_login_401(): void
    {
        $this->getJson('/api/v1/vehicles/1/history')->assertUnauthorized();

        Sanctum::actingAs(User::factory()->create());
        $this->getJson('/api/v1/vehicles/99999/history')->assertNotFound();
    }

    public function test_kendaraan_nonaktif_riwayatnya_tetap_terlihat(): void
    {
        $user = User::factory()->create();
        $vehicle = Vehicle::factory()->inactive()->create(['user_id' => $user->id]);
        $this->riwayat($vehicle, '2026-06-10');
        Sanctum::actingAs($user);

        $this->getJson("/api/v1/vehicles/{$vehicle->id}/history")->assertOk()->assertJsonCount(1, 'data');
    }

    public function test_per_page_dibatasi_maksimum_100(): void
    {
        $user = User::factory()->create();
        $vehicle = Vehicle::factory()->create(['user_id' => $user->id]);
        Sanctum::actingAs($user);

        $this->getJson("/api/v1/vehicles/{$vehicle->id}/history?per_page=1000")->assertJsonPath('meta.per_page', 100);
    }

    public function test_endpoint_kendaraan_lain_tetap_khusus_pelanggan(): void
    {
        Sanctum::actingAs(User::factory()->admin()->create());

        $this->getJson('/api/v1/vehicles')->assertForbidden();
    }
}
