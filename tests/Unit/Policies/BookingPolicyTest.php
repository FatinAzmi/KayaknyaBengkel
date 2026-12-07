<?php

namespace Tests\Unit\Policies;

use App\Models\User;
use App\Modules\Booking\Enums\BookingStatus;
use App\Modules\Booking\Models\Booking;
use App\Modules\Booking\Policies\BookingPolicy;
use Tests\TestCase;

class BookingPolicyTest extends TestCase
{
    private BookingPolicy $policy;

    protected function setUp(): void
    {
        parent::setUp();
        $this->policy = new BookingPolicy();
    }

    private function booking(int $ownerId, BookingStatus $status = BookingStatus::Dibooking): Booking
    {
        $booking = new Booking();
        $booking->user_id = $ownerId;
        $booking->status = $status;

        return $booking;
    }

    public function test_pelanggan_hanya_mengakses_booking_miliknya(): void
    {
        $pemilik = User::factory()->make(['id' => 1]);
        $lain = User::factory()->make(['id' => 2]);
        $booking = $this->booking(1);

        $this->assertTrue($this->policy->view($pemilik, $booking));
        $this->assertTrue($this->policy->cancel($pemilik, $booking));

        $this->assertFalse($this->policy->view($lain, $booking));
        $this->assertFalse($this->policy->cancel($lain, $booking));
    }

    public function test_pelanggan_tidak_boleh_mengubah_status_pengerjaan(): void
    {
        $pemilik = User::factory()->make(['id' => 1]);

        $this->assertFalse($this->policy->updateStatus($pemilik, $this->booking(1, BookingStatus::Diterima)));
    }

    public function test_admin_boleh_semua_aksi_pada_booking(): void
    {
        $admin = User::factory()->admin()->make(['id' => 9]);
        $booking = $this->booking(1);

        $this->assertTrue($this->policy->view($admin, $booking));
        $this->assertTrue($this->policy->cancel($admin, $booking));
        $this->assertTrue($this->policy->updateStatus($admin, $booking));
    }

    public function test_admin_tidak_boleh_membuat_booking(): void
    {
        $this->assertFalse($this->policy->create(User::factory()->admin()->make(['id' => 9])));
        $this->assertFalse($this->policy->create(User::factory()->mekanik()->make(['id' => 5])));
        $this->assertTrue($this->policy->create(User::factory()->make(['id' => 1])));
    }

    public function test_mekanik_hanya_melihat_dan_mengubah_booking_yang_sedang_ditangani(): void
    {
        $mekanik = User::factory()->mekanik()->make(['id' => 5]);

        foreach (BookingStatus::working() as $status) {
            $booking = $this->booking(1, $status);
            $this->assertTrue($this->policy->view($mekanik, $booking), "view {$status->value}");
            $this->assertTrue($this->policy->updateStatus($mekanik, $booking), "updateStatus {$status->value}");
        }

        foreach ([BookingStatus::Dibooking, BookingStatus::Selesai, BookingStatus::Diambil, BookingStatus::Dibatalkan] as $status) {
            $booking = $this->booking(1, $status);
            $this->assertFalse($this->policy->view($mekanik, $booking), "view {$status->value}");
            $this->assertFalse($this->policy->updateStatus($mekanik, $booking), "updateStatus {$status->value}");
        }
    }

    public function test_mekanik_tidak_boleh_membatalkan_booking(): void
    {
        $mekanik = User::factory()->mekanik()->make(['id' => 5]);

        $this->assertFalse($this->policy->cancel($mekanik, $this->booking(1, BookingStatus::Diterima)));
    }
}
