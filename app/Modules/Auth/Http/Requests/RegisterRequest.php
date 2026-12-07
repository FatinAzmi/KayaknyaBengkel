<?php

namespace App\Modules\Auth\Http\Requests;

use App\Core\Support\PhoneNumber;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rules\Password;

class RegisterRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $data = [];

        if (is_string($this->input('name'))) {
            $data['name'] = trim($this->input('name'));
        }

        if (is_string($this->input('phone'))) {
            $data['phone'] = PhoneNumber::normalize($this->input('phone'));
        }

        if (is_string($this->input('email'))) {
            $email = mb_strtolower(trim($this->input('email')));
            $data['email'] = $email === '' ? null : $email;
        }

        $this->merge($data);
    }

    /**
     * Hanya field di bawah yang diterima (OWASP API3). Peran tidak bisa diisi dari request.
     */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:100'],
            'phone' => ['required', 'string', 'regex:/^08[0-9]{8,12}$/', 'unique:users,phone'],
            'email' => ['nullable', 'string', 'email:rfc', 'max:255', 'unique:users,email'],
            // max 72: bcrypt hanya memakai 72 byte pertama.
            'password' => ['required', 'string', 'max:72', Password::min(8)->letters()->numbers()],
        ];
    }

    public function messages(): array
    {
        return [
            'phone.regex' => 'Nomor HP harus berformat nomor Indonesia, misalnya 081234567890.',
            'phone.unique' => 'Nomor HP sudah terdaftar.',
            'email.unique' => 'Email sudah terdaftar.',
        ];
    }
}
