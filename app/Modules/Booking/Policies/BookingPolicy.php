<?php

namespace App\Modules\Booking\Policies;

use App\Models\User;
use App\Modules\Booking\Enums\BookingStatus;
use App\Modules\Booking\Models\Booking;

/**
 * Tabel 14 (RBAC) dan Bagian 8.2. Policy hanya memeriksa peran dan kepemilikan (403).
 * Aturan status dan waktu (batas 2 jam, transisi valid) diperiksa di Service dan dijawab 409.
 */
class BookingPolicy
{
    public function create(User $user): bool
    {
        return $user->isPelanggan();
    }

    public function view(User $user, Booking $booking): bool
    {
        if ($user->isAdmin()) {
            return true;
        }

        if ($user->isPelanggan()) {
            return $this->owns($user, $booking);
        }

        // Mekanik melihat semua booking (nomor HP pelanggan disembunyikan di resource), tetapi hanya
        // boleh mengubah yang sedang ditangani (lihat updateStatus).
        return $user->isMekanik();
    }

    /** E14: pelanggan membatalkan miliknya sendiri, admin membatalkan semua. */
    public function cancel(User $user, Booking $booking): bool
    {
        return $user->isAdmin()
            || ($user->isPelanggan() && $this->owns($user, $booking));
    }

    /** E15: admin untuk semua transisi, mekanik hanya setelah Diterima sampai Selesai. */
    public function updateStatus(User $user, Booking $booking): bool
    {
        return $user->isAdmin()
            || ($user->isMekanik() && $this->isWorking($booking));
    }

    private function owns(User $user, Booking $booking): bool
    {
        return (int) $booking->user_id === (int) $user->id;
    }

    private function isWorking(Booking $booking): bool
    {
        return in_array($booking->status, BookingStatus::working(), true);
    }
}
