<?php

namespace App\Modules\Slot\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** E08: GET /slots?date=YYYY-MM-DD&service_id=N (service_id opsional). */
class ListSlotsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'date' => ['required', 'date_format:Y-m-d'],
            'service_id' => [
                'nullable',
                'integer',
                Rule::exists('service_types', 'id')->where('is_active', true),
            ],
        ];
    }

    public function messages(): array
    {
        return [
            'date.date_format' => 'Tanggal harus berformat YYYY-MM-DD, misalnya 2026-11-12.',
            'service_id.exists' => 'Jenis servis tidak ditemukan.',
        ];
    }
}
