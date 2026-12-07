<?php

namespace App\Modules\Vehicle\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin \App\Modules\Booking\Models\ServiceHistory */
class ServiceHistoryResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'booking_id' => $this->booking_id,
            'booking_code' => $this->whenLoaded('booking', fn () => $this->booking->code),
            'service' => $this->whenLoaded('serviceType', fn () => [
                'id' => $this->serviceType->id,
                'name' => $this->serviceType->name,
            ]),
            'service_date' => $this->service_date,
            'odometer_km' => $this->odometer_km,
            'notes' => $this->notes,
            'next_due_date' => $this->next_due_date,
            'next_due_km' => $this->next_due_km,
        ];
    }
}
