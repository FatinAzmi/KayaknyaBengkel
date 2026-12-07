<?php

namespace App\Modules\Notification\Jobs;

use App\Modules\Notification\Contracts\PushSender;
use App\Modules\Notification\Models\DeviceToken;
use App\Modules\Notification\Models\UserNotification;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Pengiriman push berjalan di latar belakang (antrean). Kegagalan FCM tidak pernah membatalkan
 * perubahan status; catatan notifikasi sudah tersimpan di tabel notifications sebelum job ini jalan.
 */
class SendPushNotification implements ShouldQueue
{
    use Dispatchable, Queueable;

    public int $tries = 3;

    public function __construct(public readonly int $notificationId)
    {
    }

    /** @return list<int> */
    public function backoff(): array
    {
        return [30, 120];
    }

    public function handle(PushSender $sender): void
    {
        $notification = UserNotification::query()->find($this->notificationId);
        if ($notification === null) {
            return;
        }

        $tokens = DeviceToken::query()->where('user_id', $notification->user_id)->pluck('token')->all();
        if ($tokens === []) {
            return;
        }

        try {
            $invalid = $sender->send($tokens, $notification->title, $notification->body, array_filter([
                'notification_id' => $notification->id,
                'type' => $notification->type,
                'booking_id' => $notification->booking_id,
            ], fn ($value) => $value !== null));
        } catch (Throwable $e) {
            Log::warning('Pengiriman push gagal', ['notification_id' => $notification->id, 'error' => $e->getMessage()]);

            // Antrean sungguhan mencoba ulang; driver sync (uji, lokal) tidak boleh menggagalkan request.
            if (config('queue.default') === 'sync') {
                return;
            }

            throw $e;
        }

        if ($invalid !== []) {
            DeviceToken::query()->whereIn('token', $invalid)->delete();
        }

        $notification->forceFill(['sent_at' => now()])->save();
    }
}
