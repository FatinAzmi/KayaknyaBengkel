<?php

namespace App\Modules\Booking\Http\Requests;

use App\Modules\Booking\Enums\BookingStatus;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** E12: GET /bookings/me?status= */
class ListMyBookingsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'status' => ['nullable', 'string', Rule::in(BookingStatus::values(BookingStatus::cases()))],
        ];
    }

    public function messages(): array
    {
        return ['status.in' => 'Status tidak dikenal.'];
    }
}
