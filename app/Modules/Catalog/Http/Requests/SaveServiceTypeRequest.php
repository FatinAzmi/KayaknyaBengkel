<?php

namespace App\Modules\Catalog\Http\Requests;

use App\Modules\Catalog\Models\ServiceType;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** Kelola katalog servis (Tabel 14: hanya admin). Dipakai untuk POST dan PUT /services. */
class SaveServiceTypeRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->isAdmin();
    }

    public function rules(): array
    {
        $current = $this->route('service');

        return [
            'name' => [
                'required', 'string', 'max:100',
                Rule::unique('service_types', 'name')->ignore($current instanceof ServiceType ? $current->id : null),
            ],
            'slot_units' => ['required', 'integer', 'min:1', 'max:10'],
            'duration_minutes' => ['required', 'integer', 'min:5', 'max:720'],
            'interval_days' => ['nullable', 'integer', 'min:1', 'max:3650'],
            'interval_km' => ['nullable', 'integer', 'min:100', 'max:1000000'],
            'is_active' => ['sometimes', 'boolean'],
        ];
    }

    public function messages(): array
    {
        return ['name.unique' => 'Nama jenis servis sudah dipakai.'];
    }

    public function attributes(): array
    {
        return [
            'name' => 'nama servis',
            'slot_units' => 'kebutuhan unit slot',
            'duration_minutes' => 'durasi',
            'interval_days' => 'interval hari',
            'interval_km' => 'interval kilometer',
            'is_active' => 'status aktif',
        ];
    }
}
