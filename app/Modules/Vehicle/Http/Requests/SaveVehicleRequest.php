<?php

namespace App\Modules\Vehicle\Http\Requests;

use App\Core\Support\PlateNumber;
use App\Modules\Vehicle\Models\Vehicle;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Dipakai bersama oleh E05 (tambah) dan E06 (ubah).
 */
class SaveVehicleRequest extends FormRequest
{
    /**
     * Otorisasi dijalankan sebelum validasi: pengguna yang bukan pemilik mendapat 403
     * tanpa sempat melihat pesan validasi (misalnya info nomor polisi sudah terdaftar).
     */
    public function authorize(): bool
    {
        $vehicle = $this->route('vehicle');

        return $vehicle instanceof Vehicle
            ? $this->user()->can('update', $vehicle)
            : $this->user()->can('create', Vehicle::class);
    }

    protected function prepareForValidation(): void
    {
        $data = [];

        if (is_string($this->input('plate_number'))) {
            $data['plate_number'] = PlateNumber::normalize($this->input('plate_number'));
        }

        if (is_string($this->input('type'))) {
            $data['type'] = mb_strtolower(trim($this->input('type')));
        }

        if (is_string($this->input('brand_model'))) {
            $data['brand_model'] = trim($this->input('brand_model'));
        }

        $this->merge($data);
    }

    /**
     * Hanya field di bawah yang diterima (OWASP API3): user_id dan is_active tidak bisa diisi.
     */
    public function rules(): array
    {
        return [
            'plate_number' => [
                'required',
                'string',
                'regex:/^[A-Z]{1,2} \d{1,4}( [A-Z]{1,3})?$/',
                Rule::unique('vehicles', 'plate_number')->ignore($this->route('vehicle')),
            ],
            'type' => ['required', 'string', Rule::in(Vehicle::TYPES)],
            'brand_model' => ['required', 'string', 'max:100'],
            'year' => ['required', 'integer', 'min:1980', 'max:'.(now()->year + 1)],
            'current_km' => ['required', 'integer', 'min:0', 'max:9999999'],
        ];
    }

    public function messages(): array
    {
        return [
            'plate_number.regex' => 'Nomor polisi tidak valid, contoh: B 1234 XYZ.',
            'plate_number.unique' => 'Nomor polisi sudah terdaftar.',
            'type.in' => 'Jenis kendaraan harus motor atau mobil.',
        ];
    }
}
