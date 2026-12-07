<?php

namespace App\Modules\Notification\Services;

use App\Models\User;
use App\Modules\Notification\Models\UserNotification;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;

class NotificationInboxService
{
    /** Notifikasi milik pengguna, terbaru lebih dulu. $unreadOnly = true hanya yang belum dibaca. */
    public function paginateFor(User $user, bool $unreadOnly, int $perPage): LengthAwarePaginator
    {
        return UserNotification::query()
            ->where('user_id', $user->id)
            ->when($unreadOnly, fn ($q) => $q->whereNull('read_at'))
            ->orderByDesc('id')
            ->paginate($perPage);
    }

    public function unreadCount(User $user): int
    {
        return UserNotification::query()->where('user_id', $user->id)->whereNull('read_at')->count();
    }

    /** Idempoten: notifikasi yang sudah dibaca tidak diubah waktu bacanya. */
    public function markRead(UserNotification $notification): UserNotification
    {
        if ($notification->read_at === null) {
            $notification->forceFill(['read_at' => now()])->save();
        }

        return $notification;
    }
}
