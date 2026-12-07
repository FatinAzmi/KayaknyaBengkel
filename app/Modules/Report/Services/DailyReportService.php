<?php

namespace App\Modules\Report\Services;

use App\Modules\Booking\Enums\BookingStatus;
use App\Modules\Catalog\Models\ServiceType;
use App\Modules\Slot\Models\Slot;
use Illuminate\Support\Facades\DB;

/** E17 / KF-12: rekap servis harian berdasarkan tanggal slot booking. */
class DailyReportService
{
    /** @return array<string, mixed> */
    public function forDate(string $date): array
    {
        // Query builder (bukan model) agar kolom status tetap string, tidak diubah menjadi enum.
        $rows = DB::table('bookings')
            ->join('slots', 'slots.id', '=', 'bookings.slot_id')
            ->where('slots.slot_date', $date)
            ->selectRaw('bookings.service_type_id as service_type_id, bookings.status as status, count(*) as total')
            ->groupBy('bookings.service_type_id', 'bookings.status')
            ->get();

        $byStatus = array_fill_keys(BookingStatus::values(BookingStatus::cases()), 0);
        $perService = [];

        foreach ($rows as $row) {
            $status = (string) $row->status;
            $total = (int) $row->total;
            $byStatus[$status] += $total;

            $serviceId = (int) $row->service_type_id;
            $perService[$serviceId] ??= ['total' => 0, 'completed' => 0, 'cancelled' => 0];
            $perService[$serviceId]['total'] += $total;

            if (in_array($status, [BookingStatus::Selesai->value, BookingStatus::Diambil->value], true)) {
                $perService[$serviceId]['completed'] += $total;
            }
            if ($status === BookingStatus::Dibatalkan->value) {
                $perService[$serviceId]['cancelled'] += $total;
            }
        }

        $names = ServiceType::query()->whereIn('id', array_keys($perService))->pluck('name', 'id');
        $byService = [];
        foreach ($perService as $id => $counts) {
            $byService[] = ['service_id' => $id, 'name' => $names[$id] ?? '-'] + $counts;
        }
        usort($byService, fn ($a, $b) => strcmp($a['name'], $b['name']));

        $slots = Slot::query()
            ->where('slot_date', $date)
            ->selectRaw('count(*) as total, coalesce(sum(capacity_units), 0) as capacity, coalesce(sum(used_units), 0) as used')
            ->first();
        $capacity = (int) $slots->capacity;
        $used = (int) $slots->used;

        return [
            'date' => $date,
            'total_bookings' => array_sum($byStatus),
            'completed_services' => $byStatus[BookingStatus::Selesai->value] + $byStatus[BookingStatus::Diambil->value],
            'cancelled' => $byStatus[BookingStatus::Dibatalkan->value],
            'by_status' => $byStatus,
            'by_service' => $byService,
            'slots' => [
                'total' => (int) $slots->total,
                'capacity_units' => $capacity,
                'used_units' => $used,
                'utilization_percent' => $capacity > 0 ? round($used / $capacity * 100, 1) : 0.0,
            ],
        ];
    }
}
