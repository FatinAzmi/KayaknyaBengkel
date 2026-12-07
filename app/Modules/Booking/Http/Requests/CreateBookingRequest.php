<?php

namespace App\Modules\Booking\Http\Requests;

use App\Modules\Booking\Models\Booking;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * E11. Hanya empat field ini yang diterima (OWASP API3): status, mekanik, pemilik, dan kode
 * ditentukan server.
 */
class CreateBookingRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('create', Booking::class);
    }

    public function rules(): array
    {
        return [
            // Kendaraan harus milik pelanggan yang login dan aktif; selain itu dijawab "tidak ditemukan".
            'vehicle_id' => [
                'required',
                'integer',
                Rule::exists('vehicles', 'id')->where('user_id', $this->user()->id)->where('is_active', true),
            ],
            'service_id' => [
                'required',
                'integer',
                Rule::exists('service_types', 'id')->where('is_active', true),
            ],
            'slot_id' => ['required', 'integer', 'exists:slots,id'],
            'customer_note' => ['nullable', 'string', 'max:500'],
        ];
    }

    public function messages(): array
    {
        return [
            'vehicle_id.exists' => 'Kendaraan tidak ditemukan.',
            'service_id.exists' => 'Jenis servis tidak ditemukan.',
            'slot_id.exists' => 'Slot tidak ditemukan.',
        ];
    }
}
