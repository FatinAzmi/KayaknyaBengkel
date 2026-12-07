<?php

namespace App\Modules\Booking\Services;

use App\Modules\Booking\Enums\BookingStatus;
use App\Modules\Booking\Models\Booking;
use Illuminate\Database\Eloquent\Builder;

/** Pembatalan otomatis booking yang tidak dihadiri (Tabel 15, pelaku Sistem). */
class NoShowService
{
    public const REASON = 'Tidak hadir melewati batas waktu';

    private const BATCH = 500;

    public function __construct(private readonly BookingService $bookings)
    {
    }

    /** @return int jumlah booking yang dibatalkan */
    public function cancelOverdue(): int
    {
        $cutoff = now()->subMinutes((int) config('kayaknya.no_show_grace_minutes'));

        $ids = Booking::query()
            ->join('slots', 'slots.id', '=', 'bookings.slot_id')
            ->where('bookings.status', BookingStatus::Dibooking->value)
            ->where(function (Builder $q) use ($cutoff) {
                $q->where('slots.slot_date', '<', $cutoff->toDateString())
                    ->orWhere(fn (Builder $q) => $q
                        ->where('slots.slot_date', $cutoff->toDateString())
                        ->where('slots.start_time', '<=', $cutoff->format('H:i:s')));
            })
            ->orderBy('bookings.id')
            ->limit(self::BATCH)
            ->pluck('bookings.id');

        $count = 0;
        foreach ($ids as $id) {
            $booking = Booking::query()->find($id);
            if ($booking !== null && $this->bookings->cancelAsSystem($booking, self::REASON) !== null) {
                $count++;
            }
        }

        return $count;
    }
}
