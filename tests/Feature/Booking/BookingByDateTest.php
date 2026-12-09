<?php

namespace Tests\Feature\Booking;

use App\Models\User;
use App\Modules\Booking\Enums\BookingStatus;
use App\Modules\Booking\Models\Booking;
use App\Modules\Slot\Models\Slot;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/** Menu "Booking" staf (E13): daftar HANYA untuk tanggal yang dipilih, bisa tanggal berapa pun. */
class BookingByDateTest extends TestCase
{
    use RefreshDatabase;

    private int $urut = 0;

    private function booking(string $date, BookingStatus $status = BookingStatus::Dibooking): Booking
    {
        $start = Carbon::createFromTime(6, 0)->addMinutes(30 * $this->urut++);
        $slot = Slot::factory()->create([
            'slot_date' => $date,
            'start_time' => $start->format('H:i:s'),
            'end_time' => $start->copy()->addMinutes(30)->format('H:i:s'),
            'capacity_units' => 4,
        ]);

        return Booking::factory()->create(['slot_id' => $slot->id, 'status' => $status]);
    }

    public function test_hanya_booking_pada_tanggal_terpilih_yang_tampil_untuk_admin_dan_mekanik(): void
    {
        $hariIni = $this->booking(today()->toDateString());
        $lusa = $this->booking(today()->addDays(2)->toDateString());
        $kemarin = $this->booking(today()->subDay()->toDateString(), BookingStatus::Selesai);

        foreach (['admin' => User::factory()->admin()->create(), 'mekanik' => User::factory()->mekanik()->create()] as $peran => $user) {
            Sanctum::actingAs($user);

            $this->getJson('/api/v1/bookings?date='.today()->addDays(2)->toDateString())
                ->assertOk()
                ->assertJsonCount(1, 'data')
                ->assertJsonPath('data.0.id', $lusa->id)
                ->assertJsonPath('meta.date', today()->addDays(2)->toDateString());

            $this->getJson('/api/v1/bookings?date='.today()->toDateString())
                ->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $hariIni->id);

            $this->getJson('/api/v1/bookings?date='.today()->subDay()->toDateString())
                ->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $kemarin->id);

            $this->getJson('/api/v1/bookings?date='.today()->addDays(9)->toDateString())
                ->assertOk()->assertJsonCount(0, 'data');
        }
    }

    public function test_booking_baru_dari_pelanggan_langsung_terlihat_admin_dan_mekanik(): void
    {
        $pelanggan = User::factory()->create();
        $vehicle = \App\Modules\Vehicle\Models\Vehicle::factory()->create(['user_id' => $pelanggan->id]);
        $service = \App\Modules\Catalog\Models\ServiceType::factory()->create(['slot_units' => 1]);
        $slot = Slot::factory()->create([
            'slot_date' => today()->addDays(3)->toDateString(), 'start_time' => '09:00:00', 'end_time' => '10:00:00', 'capacity_units' => 4,
        ]);

        Sanctum::actingAs($pelanggan);
        $this->postJson('/api/v1/bookings', ['vehicle_id' => $vehicle->id, 'service_id' => $service->id, 'slot_id' => $slot->id])
            ->assertCreated();

        foreach ([User::factory()->admin()->create(), User::factory()->mekanik()->create()] as $staf) {
            Sanctum::actingAs($staf);
            $this->getJson('/api/v1/bookings?date='.$slot->slot_date)
                ->assertOk()
                ->assertJsonCount(1, 'data')
                ->assertJsonPath('data.0.status', 'dibooking');
        }
    }

    public function test_status_counts_menghitung_semua_status_pada_tanggal_itu_walau_ada_filter(): void
    {
        $tanggal = today()->addDay()->toDateString();
        $this->booking($tanggal, BookingStatus::Dibooking);
        $this->booking($tanggal, BookingStatus::Dibooking);
        $this->booking($tanggal, BookingStatus::Dikerjakan);
        $this->booking(today()->addDays(5)->toDateString(), BookingStatus::Selesai);

        Sanctum::actingAs(User::factory()->admin()->create());

        $r = $this->getJson("/api/v1/bookings?date={$tanggal}&status=dibooking")->assertOk();
        $r->assertJsonCount(2, 'data');
        $r->assertJsonPath('meta.status_counts.dibooking', 2);
        $r->assertJsonPath('meta.status_counts.dikerjakan', 1);
        $r->assertJsonPath('meta.status_counts.selesai', 0);
        $r->assertJsonPath('meta.status_counts.dibatalkan', 0);
        $this->assertCount(8, $r->json('meta.status_counts'));
    }

    public function test_tanggal_wajib_dan_format_harus_benar(): void
    {
        Sanctum::actingAs(User::factory()->admin()->create());

        $this->getJson('/api/v1/bookings')->assertUnprocessable();
        $this->getJson('/api/v1/bookings?date=09-12-2026')->assertUnprocessable();
    }
}
