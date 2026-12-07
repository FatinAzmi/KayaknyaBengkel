<?php

namespace App\Modules\Booking\Events;

use App\Models\User;
use App\Modules\Booking\Enums\BookingStatus;
use App\Modules\Booking\Models\Booking;
use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

/**
 * Dipancarkan setelah transaksi perubahan status berhasil di-commit: booking dibuat (from = null),
 * status diubah (E15), dibatalkan (E14, E15), atau dibatalkan Sistem (actor = null).
 * Listener di modul Notification mencatat notifikasi dan mengirim push lewat antrean.
 */
class BookingStatusChanged implements ShouldDispatchAfterCommit
{
    use Dispatchable, SerializesModels;

    public function __construct(
        public readonly Booking $booking,
        public readonly ?BookingStatus $from,
        public readonly ?User $actor,
    ) {
    }
}
