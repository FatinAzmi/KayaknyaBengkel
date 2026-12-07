<?php

namespace App\Modules\Booking\Http\Requests;

use App\Modules\Auth\Enums\UserRole;
use App\Modules\Booking\Enums\BookingStatus;
use App\Modules\Booking\Models\Booking;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** E15. Otorisasi (peran dan status kerja) dijalankan sebelum validasi, sehingga non-berhak mendapat 403. */
class UpdateBookingStatusRequest extends FormRequest
{
    public function authorize(): bool
    {
        $booking = $this->route('booking');

        return $booking instanceof Booking && $this->user()->can('updateStatus', $booking);
    }

    public function rules(): array
    {
        return [
            'status' => ['required', 'string', Rule::in(BookingStatus::values(BookingStatus::cases()))],
            // Tambahan pekerjaan harus dijelaskan agar admin dapat mengonfirmasinya ke pelanggan.
            'note' => [
                'nullable', 'string', 'max:500',
                Rule::requiredIf(fn () => $this->input('status') === BookingStatus::MenungguPersetujuan->value),
            ],
            'odometer_km' => ['nullable', 'integer', 'min:0', 'max:9999999'],
            'mechanic_id' => [
                'nullable', 'integer',
                Rule::exists('users', 'id')->where('role', UserRole::Mekanik->value),
            ],
        ];
    }

    public function attributes(): array
    {
        return [
            'status' => 'status',
            'note' => 'catatan',
            'odometer_km' => 'kilometer',
            'mechanic_id' => 'mekanik',
        ];
    }
}
