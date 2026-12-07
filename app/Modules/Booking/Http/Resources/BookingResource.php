<?php

namespace App\Modules\Booking\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Pelanggan tidak menerima data pelanggan lain. Admin menerima nama dan nomor HP pelanggan,
 * mekanik hanya nama (OWASP API3).
 *
 * @mixin \App\Modules\Booking\Models\Booking
 */
class BookingResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $viewer = $request->user();

        return [
            'id' => $this->id,
            'code' => $this->code,
            'status' => $this->status->value,
            'status_label' => $this->status->label(),
            'customer_note' => $this->customer_note,
            'cancel_reason' => $this->cancel_reason,
            'odometer_km' => $this->odometer_km,
            'vehicle' => $this->whenLoaded('vehicle', fn () => [
                'id' => $this->vehicle->id,
                'plate_number' => $this->vehicle->plate_number,
                'type' => $this->vehicle->type,
                'brand_model' => $this->vehicle->brand_model,
            ]),
            'service' => $this->whenLoaded('serviceType', fn () => [
                'id' => $this->serviceType->id,
                'name' => $this->serviceType->name,
                'duration_minutes' => $this->serviceType->duration_minutes,
            ]),
            'slot' => $this->whenLoaded('slot', fn () => [
                'id' => $this->slot->id,
                'slot_date' => $this->slot->slot_date,
                'start_time' => $this->slot->start_time,
                'end_time' => $this->slot->end_time,
            ]),
            'mechanic' => $this->whenLoaded('mechanic', fn () => [
                'id' => $this->mechanic->id,
                'name' => $this->mechanic->name,
            ]),
            'customer' => $this->when(
                $viewer !== null && ! $viewer->isPelanggan() && $this->relationLoaded('customer'),
                fn () => array_filter([
                    'id' => $this->customer->id,
                    'name' => $this->customer->name,
                    'phone' => $viewer->isAdmin() ? $this->customer->phone : null,
                ], fn ($value) => $value !== null),
            ),
            'service_history' => $this->whenLoaded('serviceHistory', fn () => $this->serviceHistory === null ? null : [
                'service_date' => $this->serviceHistory->service_date,
                'odometer_km' => $this->serviceHistory->odometer_km,
                'notes' => $this->serviceHistory->notes,
                'next_due_date' => $this->serviceHistory->next_due_date,
                'next_due_km' => $this->serviceHistory->next_due_km,
            ]),
            // Jejak status (E-detail booking). Nama pelaku hanya untuk staf; pelanggan hanya melihat perannya.
            'status_logs' => $this->whenLoaded('statusLogs', fn () => $this->statusLogs->map(fn ($log) => [
                'status' => $log->status->value,
                'status_label' => $log->status->label(),
                'changed_by' => $log->changed_by === null
                    ? ['role' => 'sistem']
                    : array_filter([
                        'role' => $log->changedBy?->role->value,
                        'name' => $viewer !== null && ! $viewer->isPelanggan() ? $log->changedBy?->name : null,
                    ], fn ($value) => $value !== null),
                'note' => $log->note,
                'created_at' => $log->created_at?->toIso8601String(),
            ])->values()->all()),
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
