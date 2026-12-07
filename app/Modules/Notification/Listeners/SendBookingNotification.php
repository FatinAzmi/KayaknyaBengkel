<?php

namespace App\Modules\Notification\Listeners;

use App\Modules\Booking\Events\BookingStatusChanged;
use App\Modules\Notification\Services\NotificationService;
use Throwable;

class SendBookingNotification
{
    public function __construct(private readonly NotificationService $notifications)
    {
    }

    public function handle(BookingStatusChanged $event): void
    {
        // Status sudah tersimpan; galat pada notifikasi tidak boleh menggagalkan respons.
        try {
            $this->notifications->notifyBookingStatus($event->booking, $event->actor);
        } catch (Throwable $e) {
            report($e);
        }
    }
}
