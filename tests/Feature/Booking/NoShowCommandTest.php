<?php

namespace Tests\Feature\Booking;

use App\Models\User;
use App\Modules\Booking\Enums\BookingStatus;
use App\Modules\Booking\Models\Booking;
use App\Modules\Booking\Models\BookingStatusLog;
use App\Modules\Catalog\Models\ServiceType;
use App\Modules\Notification\Models\UserNotification;
use App\Modules\Slot\Models\Slot;
use App\Modules\Vehicle\Models\Vehicle;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class NoShowCommandTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        // Waktu dibekukan pada tengah hari agar "sekian menit lalu" tidak melewati tengah malam.
        Carbon::setTestNow(Carbon::parse('2026-12-10 12:00:00', 'Asia/Jakarta'));
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function booking(string $date, string $start, BookingStatus $status = BookingStatus::Dibooking): Booking
    {
        $slot = Slot::factory()->create([
            'slot_date' => $date,
            'start_time' => $start.':00',
            'end_time' => Carbon::createFromFormat('H:i', $start)->addMinutes(30)->format('H:i:s'),
            'capacity_units' => 4,
            'used_units' => 1,
        ]);
        $customer = User::factory()->create();

        return Booking::factory()->create([
            'user_id' => $customer->id,
            'vehicle_id' => Vehicle::factory()->create(['user_id' => $customer->id])->id,
            'service_type_id' => ServiceType::factory()->create(['slot_units' => 1])->id,
            'slot_id' => $slot->id,
            'status' => $status,
        ]);
    }

    public function test_booking_tidak_hadir_dibatalkan_sistem_dan_kuota_kembali(): void
    {
        $lewat = $this->booking('2026-12-10', '08:00');

        $this->artisan('bookings:cancel-no-show')->assertSuccessful();

        $fresh = $lewat->fresh();
        $this->assertSame(BookingStatus::Dibatalkan, $fresh->status);
        $this->assertSame('Tidak hadir melewati batas waktu', $fresh->cancel_reason);
        $this->assertSame(0, $fresh->slot->used_units);

        $log = BookingStatusLog::where('booking_id', $lewat->id)->latest('id')->firstOrFail();
        $this->assertSame(BookingStatus::Dibatalkan, $log->status);
        $this->assertNull($log->changed_by);
    }

    public function test_pelanggan_menerima_notifikasi_pembatalan_otomatis(): void
    {
        $lewat = $this->booking('2026-12-10', '08:00');

        $this->artisan('bookings:cancel-no-show')->assertSuccessful();

        $n = UserNotification::where('booking_id', $lewat->id)->firstOrFail();
        $this->assertSame($lewat->user_id, $n->user_id);
        $this->assertStringContainsString('dibatalkan otomatis', $n->body);
    }

    public function test_booking_yang_belum_melewati_batas_tidak_disentuh(): void
    {
        // Slot mulai 11:30: baru 30 menit, batas toleransi 60 menit.
        $masihToleransi = $this->booking('2026-12-10', '11:30');
        $nanti = $this->booking('2026-12-10', '14:00');
        $besok = $this->booking('2026-12-11', '08:00');

        $this->artisan('bookings:cancel-no-show')->assertSuccessful();

        foreach ([$masihToleransi, $nanti, $besok] as $b) {
            $this->assertSame(BookingStatus::Dibooking, $b->fresh()->status);
            $this->assertSame(1, $b->fresh()->slot->used_units);
        }
    }

    public function test_tepat_di_batas_toleransi_dibatalkan(): void
    {
        $tepat = $this->booking('2026-12-10', '11:00');

        $this->artisan('bookings:cancel-no-show')->assertSuccessful();

        $this->assertSame(BookingStatus::Dibatalkan, $tepat->fresh()->status);
    }

    public function test_hari_sebelumnya_yang_terlewat_juga_dibatalkan(): void
    {
        $kemarin = $this->booking('2026-12-09', '16:00');

        $this->artisan('bookings:cancel-no-show')->assertSuccessful();

        $this->assertSame(BookingStatus::Dibatalkan, $kemarin->fresh()->status);
    }

    public function test_status_selain_dibooking_tidak_dibatalkan(): void
    {
        $daftar = [];
        foreach ([BookingStatus::Diterima, BookingStatus::Dikerjakan, BookingStatus::Selesai, BookingStatus::Diambil, BookingStatus::Dibatalkan] as $i => $status) {
            $daftar[] = [$this->booking('2026-12-10', sprintf('%02d:00', 6 + $i), $status), $status];
        }

        $this->artisan('bookings:cancel-no-show')->assertSuccessful();

        foreach ($daftar as [$booking, $status]) {
            $this->assertSame($status, $booking->fresh()->status);
            $this->assertSame(1, $booking->fresh()->slot->used_units);
        }
    }

    public function test_dijalankan_dua_kali_tidak_mengembalikan_kuota_dua_kali(): void
    {
        $lewat = $this->booking('2026-12-10', '08:00');

        $this->artisan('bookings:cancel-no-show')->assertSuccessful();
        $this->artisan('bookings:cancel-no-show')->assertSuccessful();

        $this->assertSame(0, $lewat->fresh()->slot->used_units);
        $this->assertSame(1, UserNotification::where('booking_id', $lewat->id)->count());
    }

    public function test_batas_toleransi_dapat_diatur(): void
    {
        config(['kayaknya.no_show_grace_minutes' => 15]);
        $b = $this->booking('2026-12-10', '11:30');

        $this->artisan('bookings:cancel-no-show')->assertSuccessful();

        $this->assertSame(BookingStatus::Dibatalkan, $b->fresh()->status);
    }
}
