<?php

namespace App\Modules\Booking\Services;

use App\Core\Enums\ErrorCode;
use App\Core\Exceptions\ApiException;
use App\Models\User;
use App\Modules\Booking\Enums\BookingStatus;
use App\Modules\Booking\Events\BookingStatusChanged;
use App\Modules\Booking\Models\Booking;
use App\Modules\Booking\Models\BookingStatusLog;
use App\Modules\Booking\Models\ServiceHistory;
use Illuminate\Support\Facades\DB;

/**
 * E15. Mesin transisi status sesuai Tabel 15. Satu transaksi: kunci booking, validasi transisi dan
 * pelaku, ubah status, catat log, dan (saat Selesai) bentuk riwayat servis dan pengingat berikutnya.
 */
class BookingStatusService
{
    private const RELATIONS = ['vehicle', 'serviceType', 'slot', 'mechanic', 'customer', 'serviceHistory'];

    public function __construct(private readonly BookingService $bookings)
    {
    }

    /**
     * @param  array{status: string, note?: ?string, odometer_km?: ?int, mechanic_id?: ?int}  $data
     *
     * @throws ApiException 409 transisi di luar Tabel 15, 403 pelaku tidak berhak untuk transisi ini
     */
    public function transition(Booking $booking, User $actor, array $data): Booking
    {
        $target = BookingStatus::from($data['status']);
        $note = $data['note'] ?? null;

        // Pembatalan punya aturan sendiri (kuota slot dikembalikan, batas waktu), dipakai bersama E14.
        // Peran dicek dulu terhadap Tabel 15 di bawah, jadi mekanik tidak bisa membatalkan lewat jalur ini.
        if ($target === BookingStatus::Dibatalkan) {
            $this->assertAllowed($booking, $target, $actor);

            // Event BookingStatusChanged dipancarkan oleh BookingService::cancel.
            return $this->bookings->cancel($booking, $actor, $note);
        }

        $result = DB::transaction(function () use ($booking, $actor, $target, $data, $note) {
            // Dua permintaan paralel pada booking yang sama diproses bergantian.
            $locked = Booking::query()->lockForUpdate()->findOrFail($booking->id);
            $from = $locked->status;

            $this->assertAllowed($locked, $target, $actor);

            if (config('kayaknya.accept_only_on_slot_date') && $from === BookingStatus::Dibooking && $target === BookingStatus::Diterima) {
                $locked->loadMissing('slot');
                if ($locked->slot->slot_date !== today()->toDateString()) {
                    throw ApiException::conflict(
                        'Booking hanya dapat diterima pada hari jadwal booking.',
                        ErrorCode::InvalidStatusTransition,
                        ['from' => $from->value, 'to' => $target->value, 'slot_date' => $locked->slot->slot_date],
                    );
                }
            }

            // Mekanik yang menangani pertama kali otomatis menjadi penanggung jawab; admin boleh menugaskan.
            if ($actor->isMekanik() && $locked->mechanic_id === null) {
                $locked->mechanic_id = $actor->id;
            }
            if ($actor->isAdmin() && ! empty($data['mechanic_id'])) {
                $locked->mechanic_id = (int) $data['mechanic_id'];
            }
            if (array_key_exists('odometer_km', $data) && $data['odometer_km'] !== null) {
                $locked->odometer_km = (int) $data['odometer_km'];
            }

            $locked->status = $target;
            $locked->save();

            BookingStatusLog::create([
                'booking_id' => $locked->id,
                'status' => $target,
                'changed_by' => $actor->id,
                'note' => $note,
            ]);

            if ($target === BookingStatus::Selesai) {
                $this->createServiceHistory($locked, $note);
            }

            return [$locked->load(self::RELATIONS), $from];
        });

        [$updated, $from] = $result;
        BookingStatusChanged::dispatch($updated, $from, $actor);

        return $updated;
    }

    /** 409 bila transisi tidak ada di Tabel 15, 403 bila ada tetapi pelaku tidak berhak. */
    private function assertAllowed(Booking $booking, BookingStatus $target, User $actor): void
    {
        $from = $booking->status;

        if (! $from->canTransitionTo($target)) {
            throw ApiException::invalidStatusTransition($from->value, $target->value);
        }

        if (! in_array($actor->role, $from->rolesFor($target), true)) {
            throw ApiException::forbidden('Peran Anda tidak diizinkan melakukan perubahan status ini');
        }
    }

    /** Dasar E16 (riwayat kendaraan) dan pengingat servis berkala (KF-11). */
    private function createServiceHistory(Booking $booking, ?string $note): void
    {
        $booking->loadMissing(['serviceType', 'vehicle']);
        $service = $booking->serviceType;
        $vehicle = $booking->vehicle;
        $today = today();

        $odometer = $booking->odometer_km;
        $baseKm = $odometer ?? $vehicle->current_km;

        ServiceHistory::create([
            'booking_id' => $booking->id,
            'vehicle_id' => $vehicle->id,
            'service_type_id' => $service->id,
            'service_date' => $today->toDateString(),
            'odometer_km' => $odometer,
            'notes' => $note,
            'next_due_date' => $service->interval_days ? $today->copy()->addDays($service->interval_days)->toDateString() : null,
            'next_due_km' => $service->interval_km ? $baseKm + $service->interval_km : null,
        ]);

        // Kilometer kendaraan hanya naik, tidak pernah turun karena salah ketik.
        if ($odometer !== null && $odometer > $vehicle->current_km) {
            $vehicle->forceFill(['current_km' => $odometer])->save();
        }
    }
}
