<?php

namespace Tests\Feature\Report;

use App\Models\User;
use App\Modules\Booking\Enums\BookingStatus;
use App\Modules\Booking\Models\Booking;
use App\Modules\Catalog\Models\ServiceType;
use App\Modules\Slot\Models\Slot;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class DailyReportTest extends TestCase
{
    use RefreshDatabase;

    private int $urut = 0;

    private function slot(string $date, int $capacity = 4, int $used = 0): Slot
    {
        $start = Carbon::createFromTime(6, 0)->addMinutes(30 * $this->urut++);

        return Slot::factory()->create([
            'slot_date' => $date,
            'start_time' => $start->format('H:i:s'),
            'end_time' => $start->copy()->addMinutes(30)->format('H:i:s'),
            'capacity_units' => $capacity,
            'used_units' => $used,
        ]);
    }

    private function booking(Slot $slot, ServiceType $service, BookingStatus $status): Booking
    {
        return Booking::factory()->create(['slot_id' => $slot->id, 'service_type_id' => $service->id, 'status' => $status]);
    }

    public function test_rekap_menghitung_per_status_per_servis_dan_pemakaian_slot(): void
    {
        $tanggal = '2026-12-10';
        $oli = ServiceType::factory()->create(['name' => 'Ganti Oli']);
        $rem = ServiceType::factory()->create(['name' => 'Servis Rem']);
        $s1 = $this->slot($tanggal, capacity: 4, used: 3);
        $s2 = $this->slot($tanggal, capacity: 6, used: 2);

        $this->booking($s1, $oli, BookingStatus::Selesai);
        $this->booking($s1, $oli, BookingStatus::Diambil);
        $this->booking($s1, $rem, BookingStatus::Dikerjakan);
        $this->booking($s2, $oli, BookingStatus::Dibatalkan);
        $this->booking($s2, $rem, BookingStatus::Dibooking);
        // Tanggal lain tidak ikut.
        $this->booking($this->slot('2026-12-11'), $oli, BookingStatus::Selesai);

        Sanctum::actingAs(User::factory()->admin()->create());

        $this->getJson("/api/v1/reports/daily?date={$tanggal}")
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.date', $tanggal)
            ->assertJsonPath('data.total_bookings', 5)
            ->assertJsonPath('data.completed_services', 2)
            ->assertJsonPath('data.cancelled', 1)
            ->assertJsonPath('data.by_status.selesai', 1)
            ->assertJsonPath('data.by_status.diambil', 1)
            ->assertJsonPath('data.by_status.dikerjakan', 1)
            ->assertJsonPath('data.by_status.dibatalkan', 1)
            ->assertJsonPath('data.by_status.dibooking', 1)
            ->assertJsonPath('data.by_status.diterima', 0)
            ->assertJsonPath('data.by_service.0.name', 'Ganti Oli')
            ->assertJsonPath('data.by_service.0.total', 3)
            ->assertJsonPath('data.by_service.0.completed', 2)
            ->assertJsonPath('data.by_service.0.cancelled', 1)
            ->assertJsonPath('data.by_service.1.name', 'Servis Rem')
            ->assertJsonPath('data.by_service.1.total', 2)
            ->assertJsonPath('data.by_service.1.completed', 0)
            ->assertJsonPath('data.slots.total', 2)
            ->assertJsonPath('data.slots.capacity_units', 10)
            ->assertJsonPath('data.slots.used_units', 5)
            ->assertJsonPath('data.slots.utilization_percent', 50);
    }

    public function test_tanggal_tanpa_data_mengembalikan_nol_dan_semua_status_hadir(): void
    {
        Sanctum::actingAs(User::factory()->admin()->create());

        $res = $this->getJson('/api/v1/reports/daily?date=2026-12-10')
            ->assertOk()
            ->assertJsonPath('data.total_bookings', 0)
            ->assertJsonPath('data.by_service', [])
            ->assertJsonPath('data.slots.total', 0)
            ->assertJsonPath('data.slots.utilization_percent', 0);

        $this->assertSame(
            ['dibooking', 'diterima', 'diperiksa', 'menunggu_persetujuan', 'dikerjakan', 'selesai', 'diambil', 'dibatalkan'],
            array_keys($res->json('data.by_status')),
        );
    }

    public function test_hanya_admin_dan_tanggal_wajib_valid(): void
    {
        $this->getJson('/api/v1/reports/daily?date=2026-12-10')->assertUnauthorized();

        foreach ([User::factory()->create(), User::factory()->mekanik()->create()] as $user) {
            Sanctum::actingAs($user);
            $this->getJson('/api/v1/reports/daily?date=2026-12-10')->assertForbidden();
        }

        Sanctum::actingAs(User::factory()->admin()->create());
        $this->getJson('/api/v1/reports/daily')->assertStatus(422)->assertJsonStructure(['errors' => ['date']]);
        $this->getJson('/api/v1/reports/daily?date=10-12-2026')->assertStatus(422);
        $this->getJson('/api/v1/reports/daily?date=2026-02-30')->assertStatus(422);
    }
}
