<?php

namespace App\Modules\Notification\Http\Controllers;

use App\Core\Http\ApiController;
use App\Modules\Notification\Http\Requests\ListNotificationsRequest;
use App\Modules\Notification\Http\Requests\MarkNotificationReadRequest;
use App\Modules\Notification\Http\Resources\NotificationResource;
use App\Modules\Notification\Models\UserNotification;
use App\Modules\Notification\Services\NotificationInboxService;
use Illuminate\Http\JsonResponse;

class NotificationController extends ApiController
{
    public function __construct(private readonly NotificationInboxService $inbox)
    {
    }

    /** Daftar notifikasi milik pelanggan; meta.unread_count untuk lencana di aplikasi. */
    public function index(ListNotificationsRequest $request): JsonResponse
    {
        $user = $request->user();

        return $this->paginated(
            $this->inbox->paginateFor($user, $request->boolean('unread'), $this->perPage($request)),
            NotificationResource::class,
            extraMeta: ['unread_count' => $this->inbox->unreadCount($user)],
        );
    }

    /** Tandai satu notifikasi sebagai sudah dibaca. */
    public function read(MarkNotificationReadRequest $request, UserNotification $notification): JsonResponse
    {
        $notification = $this->inbox->markRead($notification);

        return $this->success((new NotificationResource($notification))->resolve(), 'Notifikasi ditandai sudah dibaca');
    }
}
