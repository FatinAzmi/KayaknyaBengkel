<?php

namespace Tests\Feature\Booking;

use App\Models\User;
use App\Modules\Booking\Enums\BookingStatus;
use App\Modules\Booking\Models\Booking;
use App\Modules\Booking\Models\BookingStatusLog;
use App\Modules\Booking\Models\ServiceHistory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class BookingShowTest extends TestCase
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
    private function log(Booking $b, BookingStatus $s, ?User $by, ?string $note = null): void
    {
        BookingStatusLog::create(['booking_id' => $b->id, 'status' => $s, 'changed_by' => $by?->id, 'note' => $note]);
    }

    public function test_pelanggan_melihat_detail_booking_miliknya_dengan_riwayat_status_berurutan(): void
    {
        $booking = Booking::factory()->create(['status' => BookingStatus::Diterima]);
        $admin = User::factory()->admin()->create(['name' => 'Admin Bengkel']);
        $this->log($booking, BookingStatus::Dibooking, $booking->customer);
        $this->log($booking, BookingStatus::Diterima, $admin, 'Datang tepat waktu');
        Sanctum::actingAs($booking->customer);

        $this->getJson("/api/v1/bookings/{$booking->id}")
            ->assertOk()
            ->assertJsonPath('data.id', $booking->id)
            ->assertJsonPath('data.code', $booking->code)
            ->assertJsonPath('data.status', 'diterima')
            ->assertJsonCount(2, 'data.status_logs')
            ->assertJsonPath('data.status_logs.0.status', 'dibooking')
            ->assertJsonPath('data.status_logs.0.changed_by.role', 'pelanggan')
            ->assertJsonPath('data.status_logs.1.status', 'diterima')
            ->assertJsonPath('data.status_logs.1.status_label', 'Diterima')
            ->assertJsonPath('data.status_logs.1.changed_by.role', 'admin')
            ->assertJsonPath('data.status_logs.1.note', 'Datang tepat waktu')
            // Pelanggan tidak menerima nama staf maupun data pelanggan lain.
            ->assertJsonMissingPath('data.status_logs.1.changed_by.name')
            ->assertJsonMissingPath('data.customer')
            ->assertJsonStructure(['data' => ['vehicle', 'service', 'slot' => ['slot_date', 'start_time', 'end_time']]]);
    }

    public function test_perubahan_oleh_sistem_ditandai_sistem(): void
    {
        $booking = Booking::factory()->create(['status' => BookingStatus::Dibatalkan]);
        $this->log($booking, BookingStatus::Dibatalkan, null, 'Tidak hadir melewati batas waktu');
        Sanctum::actingAs($booking->customer);

        $this->getJson("/api/v1/bookings/{$booking->id}")
            ->assertOk()
            ->assertJsonPath('data.status_logs.0.changed_by.role', 'sistem')
            ->assertJsonPath('data.status_logs.0.note', 'Tidak hadir melewati batas waktu');
    }

    public function test_admin_melihat_semua_booking_dengan_nama_pelaku_dan_data_pelanggan(): void
    {
        $booking = Booking::factory()->create(['status' => BookingStatus::Selesai]);
        $mekanik = User::factory()->mekanik()->create(['name' => 'Mekanik Budi']);
        $this->log($booking, BookingStatus::Selesai, $mekanik);
        ServiceHistory::create([
            'booking_id' => $booking->id, 'vehicle_id' => $booking->vehicle_id, 'service_type_id' => $booking->service_type_id,
            'service_date' => today()->toDateString(), 'odometer_km' => 12500, 'next_due_date' => '2027-03-01', 'next_due_km' => 17500,
        ]);
        Sanctum::actingAs(User::factory()->admin()->create());

        $this->getJson("/api/v1/bookings/{$booking->id}")
            ->assertOk()
            ->assertJsonPath('data.customer.phone', $booking->customer->phone)
            ->assertJsonPath('data.status_logs.0.changed_by.name', 'Mekanik Budi')
            ->assertJsonPath('data.service_history.odometer_km', 12500)
            ->assertJsonPath('data.service_history.next_due_date', '2027-03-01');
    }

    public function test_pelanggan_lain_ditolak_403(): void
    {
        $booking = Booking::factory()->create();
        Sanctum::actingAs(User::factory()->create());

        $this->getJson("/api/v1/bookings/{$booking->id}")->assertForbidden();
    }

    public function test_mekanik_hanya_melihat_booking_yang_sedang_ditangani(): void
    {
        Sanctum::actingAs(User::factory()->mekanik()->create());

        $sedang = Booking::factory()->create(['slot_id' => $this->slotId(), 'status' => BookingStatus::Dikerjakan]);
        $this->getJson("/api/v1/bookings/{$sedang->id}")
            ->assertOk()
            ->assertJsonPath('data.customer.name', $sedang->customer->name)
            ->assertJsonMissingPath('data.customer.phone');

        foreach ([BookingStatus::Dibooking, BookingStatus::Selesai, BookingStatus::Diambil, BookingStatus::Dibatalkan] as $status) {
            $b = Booking::factory()->create(['slot_id' => $this->slotId(), 'status' => $status]);
            $this->getJson("/api/v1/bookings/{$b->id}")->assertForbidden();
        }
    }

    public function test_booking_tidak_ada_404_dan_tanpa_login_401(): void
    {
        $this->getJson('/api/v1/bookings/1')->assertUnauthorized();

        Sanctum::actingAs(User::factory()->admin()->create());
        $this->getJson('/api/v1/bookings/99999')->assertNotFound();
    }

    public function test_rute_me_tidak_bentrok_dengan_detail(): void
    {
        $booking = Booking::factory()->create();
        Sanctum::actingAs($booking->customer);

        $this->getJson('/api/v1/bookings/me')->assertOk()->assertJsonCount(1, 'data');
    }
}
