<?php

namespace App\Modules\Booking\Http\Requests;

use App\Modules\Booking\Enums\BookingStatus;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** E13: GET /bookings?date=YYYY-MM-DD&status= (tanggal wajib agar daftar selalu terbatas). */
class ListBookingsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'date' => ['required', 'date_format:Y-m-d'],
            'status' => ['nullable', 'string', Rule::in(BookingStatus::values(BookingStatus::cases()))],
        ];
    }

    public function messages(): array
    {
        return [
            'date.date_format' => 'Tanggal harus berformat YYYY-MM-DD, misalnya 2026-11-12.',
            'status.in' => 'Status tidak dikenal.',
        ];
    }
}
