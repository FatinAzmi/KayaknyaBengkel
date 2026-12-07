<?php

namespace App\Modules\Slot\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Pelanggan hanya melihat sisa kuota. Kapasitas dan kuota terpakai hanya untuk admin (OWASP API3).
 *
 * @mixin \App\Modules\Slot\Models\Slot
 */
class SlotResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'slot_date' => $this->slot_date,
            'start_time' => $this->start_time,
            'end_time' => $this->end_time,
            'remaining_units' => $this->remaining_units,
            $this->mergeWhen($request->user()?->isAdmin() === true, [
                'capacity_units' => $this->capacity_units,
                'used_units' => $this->used_units,
            ]),
        ];
    }
}
