<?php

namespace App\Modules\Notification\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/** E18. Hanya pelanggan; user_id selalu dari pengguna yang login, tidak dari body. */
class StoreDeviceTokenRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->isPelanggan();
    }

    public function rules(): array
    {
        return [
            'token' => ['required', 'string', 'min:10', 'max:255'],
            'platform' => ['required', 'string', 'in:android,ios,web'],
        ];
    }

    public function attributes(): array
    {
        return ['token' => 'token perangkat', 'platform' => 'platform'];
    }
}
