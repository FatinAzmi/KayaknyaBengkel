<?php

namespace App\Modules\Notification\Http\Requests;

use App\Modules\Notification\Models\UserNotification;
use Illuminate\Foundation\Http\FormRequest;

/** PATCH /notifications/{id}/read. Hanya pemilik notifikasi (OWASP API1). */
class MarkNotificationReadRequest extends FormRequest
{
    public function authorize(): bool
    {
        $notification = $this->route('notification');

        return $notification instanceof UserNotification
            && (int) $notification->user_id === (int) $this->user()->id;
    }

    public function rules(): array
    {
        return [];
    }
}
