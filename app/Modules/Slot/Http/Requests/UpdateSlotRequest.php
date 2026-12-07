<?php

namespace App\Modules\Slot\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/** E10: admin mengubah kapasitas slot. Hanya capacity_units yang diterima. */
class UpdateSlotRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        // Kapasitas 0 berarti slot ditutup (selama belum ada booking).
        return [
            'capacity_units' => ['required', 'integer', 'min:0', 'max:1000'],
        ];
    }
}
