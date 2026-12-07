<?php

namespace App\Modules\Slot\Services;

use App\Models\User;
use App\Modules\Catalog\Models\ServiceType;
use App\Modules\Slot\Models\Slot;
use Carbon\Carbon;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class SlotService
{
    /**
     * E08. Dengan service_id: hanya slot yang masih muat untuk servis itu (sisa kuota >= kebutuhan unit).
     * Tanpa service_id: pelanggan melihat slot yang masih punya sisa kuota; admin melihat semua slot
     * pada tanggal itu (termasuk penuh dan yang sudah lewat) untuk keperluan pengelolaan.
     * Pelanggan tidak melihat slot yang jam mulainya sudah lewat.
     */
    public function listFor(User $viewer, string $date, ?int $serviceId, int $perPage): LengthAwarePaginator
    {
        $day = Carbon::createFromFormat('Y-m-d', $date)->startOfDay();

        $query = Slot::query()
            ->where('slot_date', $day->toDateString())
            ->orderBy('start_time');

        // Ditulis tanpa pengurangan agar tidak underflow pada kolom UNSIGNED.
        if ($serviceId !== null) {
            $units = ServiceType::query()->findOrFail($serviceId)->slot_units;
            $query->whereRaw('capacity_units >= used_units + ?', [$units]);
        } elseif (! $viewer->isAdmin()) {
            $query->whereRaw('capacity_units >= used_units + 1');
        }

        if (! $viewer->isAdmin()) {
            if ($day->lt(today())) {
                $query->whereRaw('1 = 0');
            } elseif ($day->isSameDay(today())) {
                $query->where('start_time', '>', now()->format('H:i:s'));
            }
        }

        return $query->paginate($perPage);
    }

    /** @param  array{slot_date: string, start_time: string, end_time: string, capacity_units: int}  $data  jam sudah HH:MM:SS */
    public function create(array $data): Slot
    {
        $slot = new Slot([
            'slot_date' => $data['slot_date'],
            'start_time' => $data['start_time'],
            'end_time' => $data['end_time'],
            'capacity_units' => $data['capacity_units'],
        ]);
        $slot->used_units = 0;

        try {
            $slot->save();
        } catch (UniqueConstraintViolationException) {
            // Dua admin membuat slot yang sama bersamaan: UNIQUE di basis data yang menengahi.
            throw ValidationException::withMessages([
                'start_time' => ['Slot pada tanggal dan jam tersebut sudah ada.'],
            ]);
        }

        return $slot;
    }

    /**
     * Baris slot dikunci selama pemeriksaan agar kapasitas tidak turun di bawah kuota
     * terpakai ketika ada booking yang sedang masuk.
     */
    public function updateCapacity(Slot $slot, int $capacity): Slot
    {
        return DB::transaction(function () use ($slot, $capacity) {
            $locked = Slot::query()->lockForUpdate()->findOrFail($slot->id);

            if ($capacity < $locked->used_units) {
                throw ValidationException::withMessages([
                    'capacity_units' => [
                        "Kapasitas tidak boleh kurang dari kuota yang sudah terpakai ({$locked->used_units} unit).",
                    ],
                ]);
            }

            $locked->capacity_units = $capacity;
            $locked->save();

            return $locked;
        });
    }
}
