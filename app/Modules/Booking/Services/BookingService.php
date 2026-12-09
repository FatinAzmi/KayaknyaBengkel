<?php

namespace App\Modules\Booking\Services;

use App\Core\Enums\ErrorCode;
use App\Core\Exceptions\ApiException;
use App\Models\User;
use App\Modules\Booking\Enums\BookingStatus;
use App\Modules\Booking\Events\BookingStatusChanged;
use App\Modules\Booking\Models\Booking;
use App\Modules\Booking\Models\BookingStatusLog;
use App\Modules\Catalog\Models\ServiceType;
use App\Modules\Slot\Models\Slot;
use App\Modules\Vehicle\Models\Vehicle;
use Carbon\Carbon;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class BookingService
{
    /** Percobaan ulang bila dua booking pada tanggal yang sama memperoleh nomor urut kode yang sama. */
    /**
     * Kode booking UNIQUE per tanggal, tetapi kunci baris hanya per slot, sehingga pemesan pada slot berbeda di hari yang sama
     * bisa bentrok pada nomor urut. Setiap putaran bentrok pasti meloloskan sedikitnya satu pemesan, jadi percobaan
     * yang cukup banyak dengan jeda acak menjamin semuanya akhirnya berhasil (terbukti lewat uji:konkurensi skenario E).
     */
    private const CODE_ATTEMPTS = 40;

    private const RELATIONS = ['vehicle', 'serviceType', 'slot', 'mechanic', 'customer'];

    /**
     * E11. Seluruh proses berjalan dalam satu transaksi (Gambar 6):
     * kunci pelanggan, kunci slot, cek kendaraan, cek kuota, kurangi kuota, simpan booking dan log.
     *
     * @param  array{vehicle_id: int, service_id: int, slot_id: int, customer_note?: ?string}  $data
     *
     * @throws ApiException 409 bila slot penuh atau batas booking aktif tercapai
     */
    public function create(User $customer, array $data): Booking
    {
        for ($attempt = 1; ; $attempt++) {
            try {
                $booking = DB::transaction(fn () => $this->createOnce($customer, $data));
                break;
            } catch (UniqueConstraintViolationException $e) {
                // Hanya kode booking yang UNIQUE pada proses ini; transaksi baru melihat nomor urut terbaru.
                if ($attempt >= self::CODE_ATTEMPTS) {
                    throw $e;
                }
                usleep(random_int(2_000, 30_000));
            }
        }

        BookingStatusChanged::dispatch($booking, null, $customer);

        return $booking;
    }

    private function createOnce(User $customer, array $data): Booking
    {
        // Mengunci baris pelanggan membuat permintaan paralel dari pelanggan yang sama diproses
        // berurutan, sehingga batas booking aktif tidak bisa dilewati.
        User::query()->lockForUpdate()->findOrFail($customer->id);

        $max = (int) config('kayaknya.max_active_bookings');
        $active = Booking::query()
            ->where('user_id', $customer->id)
            ->whereIn('status', BookingStatus::values(BookingStatus::active()))
            ->count();

        if ($active >= $max) {
            throw ApiException::conflict(
                "Anda sudah memiliki {$max} booking aktif. Selesaikan atau batalkan salah satunya terlebih dahulu.",
                ErrorCode::BookingLimitReached,
            );
        }

        // Kunci baris slot: dua pelanggan yang memesan kuota terakhir diproses bergantian.
        $slot = Slot::query()->lockForUpdate()->findOrFail($data['slot_id']);
        $service = ServiceType::query()->findOrFail($data['service_id']);

        $ownsVehicle = Vehicle::query()
            ->whereKey($data['vehicle_id'])
            ->where('user_id', $customer->id)
            ->where('is_active', true)
            ->exists();

        if (! $ownsVehicle) {
            throw ValidationException::withMessages(['vehicle_id' => ['Kendaraan tidak ditemukan.']]);
        }

        if ($this->slotStart($slot)->lessThanOrEqualTo(now())) {
            throw ValidationException::withMessages(['slot_id' => ['Slot sudah lewat, silakan pilih slot lain.']]);
        }

        if ($slot->capacity_units < $slot->used_units + $service->slot_units) {
            throw ApiException::slotFull();
        }

        $booking = new Booking([
            'code' => $this->nextCode($slot),
            'user_id' => $customer->id,
            'vehicle_id' => $data['vehicle_id'],
            'service_type_id' => $service->id,
            'slot_id' => $slot->id,
            'customer_note' => $data['customer_note'] ?? null,
        ]);
        $booking->status = BookingStatus::Dibooking;
        $booking->save();

        $slot->increment('used_units', $service->slot_units);

        $this->log($booking, BookingStatus::Dibooking, $customer);

        return $booking->load(self::RELATIONS);
    }

    /**
     * E14. Hanya booking berstatus Dibooking yang dapat dibatalkan. Pelanggan terikat batas waktu
     * (lebih dari 2 jam sebelum jadwal), admin tidak. Kuota slot dikembalikan.
     *
     * @throws ApiException 409 bila status bukan Dibooking atau batas waktu pembatalan terlewati
     */
    public function cancel(Booking $booking, User $actor, ?string $reason = null): Booking
    {
        $cancelled = $this->performCancel($booking, $actor, $reason);
        BookingStatusChanged::dispatch($cancelled, BookingStatus::Dibooking, $actor);

        return $cancelled;
    }

    /**
     * Pembatalan oleh Sistem (scheduler, booking tidak hadir). Tanpa batas waktu 2 jam dan tanpa pelaku;
     * log tercatat dengan changed_by NULL. Mengembalikan null bila booking sudah tidak berstatus Dibooking.
     */
    public function cancelAsSystem(Booking $booking, string $reason): ?Booking
    {
        try {
            $cancelled = $this->performCancel($booking, null, $reason);
        } catch (ApiException) {
            return null;
        }

        BookingStatusChanged::dispatch($cancelled, BookingStatus::Dibooking, null);

        return $cancelled;
    }

    private function performCancel(Booking $booking, ?User $actor, ?string $reason): Booking
    {
        return DB::transaction(function () use ($booking, $actor, $reason) {
            // Urutan kunci: booking, lalu slot. Pembatalan ganda diproses bergantian.
            $locked = Booking::query()->lockForUpdate()->findOrFail($booking->id);

            if ($locked->status !== BookingStatus::Dibooking) {
                throw ApiException::conflict(
                    'Booking hanya dapat dibatalkan saat masih berstatus Dibooking.',
                    ErrorCode::InvalidStatusTransition,
                    ['from' => $locked->status->value, 'to' => BookingStatus::Dibatalkan->value],
                );
            }

            $slot = Slot::query()->lockForUpdate()->findOrFail($locked->slot_id);

            $hours = (int) config('kayaknya.cancel_min_hours');
            if ($actor?->isPelanggan() && $this->slotStart($slot)->lessThanOrEqualTo(now()->addHours($hours))) {
                throw ApiException::conflict(
                    "Pembatalan hanya dapat dilakukan lebih dari {$hours} jam sebelum jadwal.",
                    ErrorCode::CancelWindowPassed,
                );
            }

            $units = ServiceType::query()->findOrFail($locked->service_type_id)->slot_units;
            $slot->decrement('used_units', $units);

            $locked->status = BookingStatus::Dibatalkan;
            $locked->cancel_reason = $reason;
            $locked->save();

            $this->log($locked, BookingStatus::Dibatalkan, $actor, $reason);

            return $locked->load(self::RELATIONS);
        });
    }

    /** E12: booking milik pelanggan yang login, terbaru lebih dulu. */
    public function paginateMine(User $customer, ?string $status, int $perPage): LengthAwarePaginator
    {
        return Booking::query()
            ->where('user_id', $customer->id)
            ->when($status, fn (Builder $q) => $q->where('status', $status))
            ->with(self::RELATIONS)
            ->latest('id')
            ->paginate($perPage);
    }

    /**
     * E13: booking pada SATU tanggal slot, terurut jam slot. Admin dan mekanik melihat semua status
     * pada tanggal itu (mekanik tanpa nomor HP pelanggan). Tanggal lain tidak pernah ikut.
     */
    public function paginateByDate(User $viewer, string $date, ?string $status, int $perPage): LengthAwarePaginator
    {
        return Booking::query()
            ->select('bookings.*')
            ->join('slots', 'slots.id', '=', 'bookings.slot_id')
            ->where('slots.slot_date', $date)
            ->when($status, fn (Builder $q) => $q->where('bookings.status', $status))
            ->with(self::RELATIONS)
            ->orderBy('slots.start_time')
            ->orderBy('bookings.id')
            ->paginate($perPage);
    }

    /**
     * Jumlah booking per status pada satu tanggal (semua status, tanpa filter), untuk tab pada menu Booking.
     *
     * @return array<string, int> setiap status hadir, nol bila tidak ada
     */
    public function statusCountsForDate(string $date): array
    {
        $counts = array_fill_keys(BookingStatus::values(BookingStatus::cases()), 0);

        $rows = DB::table('bookings')
            ->join('slots', 'slots.id', '=', 'bookings.slot_id')
            ->where('slots.slot_date', $date)
            ->selectRaw('bookings.status as status, COUNT(*) as total')
            ->groupBy('bookings.status')
            ->get();

        foreach ($rows as $row) {
            $counts[$row->status] = (int) $row->total;
        }

        return $counts;
    }

    /** Kode BK-YYYYMMDD-NNN: tanggal slot dan nomor urut booking pada tanggal tersebut. */
    private function nextCode(Slot $slot): string
    {
        $prefix = 'BK-'.Carbon::parse($slot->slot_date)->format('Ymd').'-';

        // Booking yang dibatalkan tetap dihitung agar kode tidak pernah dipakai ulang.
        $sequence = Booking::query()->where('code', 'like', $prefix.'%')->count() + 1;

        return $prefix.str_pad((string) $sequence, 3, '0', STR_PAD_LEFT);
    }

    private function slotStart(Slot $slot): Carbon
    {
        return Carbon::parse($slot->slot_date.' '.$slot->start_time);
    }

    /** Jejak audit perubahan status (booking_status_logs). */
    private function log(Booking $booking, BookingStatus $status, ?User $actor, ?string $note = null): void
    {
        BookingStatusLog::create([
            'booking_id' => $booking->id,
            'status' => $status,
            'changed_by' => $actor?->id,
            'note' => $note,
        ]);
    }
}
