<?php

namespace App\Modules\Booking\Http\Requests;

use App\Modules\Booking\Models\Booking;
use Illuminate\Foundation\Http\FormRequest;

/** E14. Otorisasi (pemilik atau admin) dijalankan sebelum validasi. */
class CancelBookingRequest extends FormRequest
{
    public function authorize(): bool
    {
        $booking = $this->route('booking');

        return $booking instanceof Booking && $this->user()->can('cancel', $booking);
    }

    public function rules(): array
    {
        return [
            'cancel_reason' => ['nullable', 'string', 'max:255'],
        ];
    }

    public function attributes(): array
    {
        return ['cancel_reason' => 'alasan pembatalan'];
    }
}
