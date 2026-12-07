<?php

namespace App\Modules\Notification\Services;

use App\Modules\Notification\Contracts\PushSender;
use Kreait\Firebase\Contract\Messaging;
use Kreait\Firebase\Messaging\CloudMessage;
use Kreait\Firebase\Messaging\Notification;

/**
 * Pengirim FCM lewat kreait/laravel-firebase. Hanya dibuat bila kayaknya.fcm.enabled = true.
 * Kredensial service account dibaca dari FIREBASE_CREDENTIALS di .env (tidak pernah di repositori).
 */
class FirebasePushSender implements PushSender
{
    public function __construct(private readonly Messaging $messaging)
    {
    }

    public function send(array $tokens, string $title, string $body, array $data = []): array
    {
        if ($tokens === []) {
            return [];
        }

        $message = CloudMessage::new()
            ->withNotification(Notification::create($title, $body))
            // Nilai data FCM wajib string.
            ->withData(array_map('strval', $data));

        $report = $this->messaging->sendMulticast($message, $tokens);

        return array_values(array_unique([...$report->invalidTokens(), ...$report->unknownTokens()]));
    }
}
