<?php

namespace App\Modules\Catalog\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * is_active hanya ditampilkan ke admin (peran lain hanya menerima jenis servis aktif).
 *
 * @mixin \App\Modules\Catalog\Models\ServiceType
 */
class ServiceTypeResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'slot_units' => $this->slot_units,
            'duration_minutes' => $this->duration_minutes,
            'interval_days' => $this->interval_days,
            'interval_km' => $this->interval_km,
            $this->mergeWhen($request->user()?->isAdmin() === true, [
                'is_active' => (bool) $this->is_active,
            ]),
        ];
    }
}
