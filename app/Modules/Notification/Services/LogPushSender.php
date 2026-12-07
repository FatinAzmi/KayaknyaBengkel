<?php

namespace App\Modules\Notification\Services;

use App\Modules\Notification\Contracts\PushSender;
use Illuminate\Support\Facades\Log;

/** Pengirim bawaan selama FCM belum diaktifkan: hanya mencatat ke log. */
class LogPushSender implements PushSender
{
    public function send(array $tokens, string $title, string $body, array $data = []): array
    {
        Log::info('Push (log saja, FCM nonaktif)', [
            'devices' => count($tokens),
            'title' => $title,
            'body' => $body,
            'data' => $data,
        ]);

        return [];
    }
}
