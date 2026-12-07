<?php

namespace App\Modules\Vehicle\Http\Requests;

use App\Modules\Vehicle\Models\Vehicle;
use Illuminate\Foundation\Http\FormRequest;

/** E16. Pemilik atau admin; otorisasi dijalankan sebelum apa pun (OWASP API1). */
class VehicleHistoryRequest extends FormRequest
{
    public function authorize(): bool
    {
        $vehicle = $this->route('vehicle');

        return $vehicle instanceof Vehicle && $this->user()->can('viewHistory', $vehicle);
    }

    public function rules(): array
    {
        return [];
    }
}
