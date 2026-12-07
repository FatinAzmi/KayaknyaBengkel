<?php

namespace App\Modules\Auth\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class LoginRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            // Nomor HP atau email.
            'login' => ['required', 'string', 'max:255'],
            'password' => ['required', 'string', 'max:72'],
            // Nama perangkat untuk penamaan token, opsional.
            'device_name' => ['nullable', 'string', 'max:100'],
        ];
    }
}
