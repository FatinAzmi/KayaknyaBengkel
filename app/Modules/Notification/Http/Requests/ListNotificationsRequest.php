<?php

namespace App\Modules\Notification\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/** GET /notifications?unread=1&per_page=20 */
class ListNotificationsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->isPelanggan();
    }

    public function rules(): array
    {
        return ['unread' => ['nullable', 'boolean']];
    }
}
