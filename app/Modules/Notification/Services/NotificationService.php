<?php

namespace App\Modules\Notification\Services;

use App\Models\User;
use App\Modules\Booking\Enums\BookingStatus;
use App\Modules\Booking\Models\Booking;
use App\Modules\Booking\Models\ServiceHistory;
use App\Modules\Notification\Jobs\SendPushNotification;
use App\Modules\Notification\Models\UserNotification;
use Carbon\Carbon;

/**
 * Mencatat notifikasi (tabel notifications) lalu menyerahkan pengiriman push ke antrean.
 * Pencatatan lebih dulu agar riwayat tetap ada walaupun FCM gagal.
 */
class NotificationService
{
    public const TYPE_BOOKING_STATUS = 'booking_status';

    public const TYPE_SERVICE_REMINDER = 'service_reminder';

    /** KF-09: pelanggan menerima notifikasi pada setiap perubahan status booking miliknya. */
    public function notifyBookingStatus(Booking $booking, ?User $actor): UserNotification
    {
        $booking->loadMissing(['vehicle', 'serviceType', 'slot']);
        [$title, $body] = $this->bookingMessage($booking, $actor);

        return $this->record($booking->user_id, $booking->id, self::TYPE_BOOKING_STATUS, $title, $body);
    }

    /** KF-11: pengingat servis berkala. */
    public function notifyServiceReminder(ServiceHistory $history): UserNotification
    {
        $history->loadMissing(['vehicle', 'serviceType']);
        $service = $history->serviceType->name;
        $plate = $history->vehicle->plate_number;

        // Pemicu tanggal didahulukan; bila yang memicu kilometer, pesan menyebut batas kilometernya.
        $limit = today()->addDays((int) config('kayaknya.reminder_days_before'))->toDateString();
        $dueByDate = $history->next_due_date !== null && $history->next_due_date <= $limit;

        $body = $dueByDate
            ? "Segera lakukan {$service} untuk kendaraan {$plate}. Jadwal servis berikutnya: {$this->tanggal($history->next_due_date)}."
            : "Kilometer kendaraan {$plate} sudah mendekati batas servis berikutnya ({$service}) pada {$history->next_due_km} km.";

        return $this->record(
            (int) $history->vehicle->user_id,
            $history->booking_id,
            self::TYPE_SERVICE_REMINDER,
            'Pengingat servis',
            $body,
        );
    }

    private function record(int $userId, ?int $bookingId, string $type, string $title, string $body): UserNotification
    {
        $notification = UserNotification::create([
            'user_id' => $userId,
            'booking_id' => $bookingId,
            'type' => $type,
            'title' => $title,
            'body' => $body,
        ]);

        SendPushNotification::dispatch($notification->id);

        return $notification;
    }

    /** @return array{0: string, 1: string} */
    private function bookingMessage(Booking $booking, ?User $actor): array
    {
        $code = $booking->code;
        $plate = $booking->vehicle->plate_number;

        return match ($booking->status) {
            BookingStatus::Dibooking => [
                'Booking berhasil dibuat',
                "Booking {$code} untuk {$booking->serviceType->name} pada {$this->tanggal($booking->slot->slot_date)} pukul "
                    .substr((string) $booking->slot->start_time, 0, 5).' telah tercatat.',
            ],
            BookingStatus::Diterima => ['Kendaraan diterima', "Kendaraan {$plate} telah diterima bengkel (booking {$code})."],
            BookingStatus::Diperiksa => ['Kendaraan sedang diperiksa', "Mekanik sedang memeriksa kendaraan {$plate} (booking {$code})."],
            BookingStatus::MenungguPersetujuan => [
                'Menunggu persetujuan Anda',
                "Ada tambahan pekerjaan pada kendaraan {$plate}. Admin akan menghubungi Anda untuk konfirmasi (booking {$code}).",
            ],
            BookingStatus::Dikerjakan => ['Kendaraan sedang dikerjakan', "Kendaraan {$plate} sedang dikerjakan (booking {$code})."],
            BookingStatus::Selesai => ['Servis selesai', "Servis kendaraan {$plate} telah selesai. Silakan ambil kendaraan Anda (booking {$code})."],
            BookingStatus::Diambil => ['Kendaraan sudah diambil', "Kendaraan {$plate} telah diserahkan. Terima kasih (booking {$code})."],
            BookingStatus::Dibatalkan => [
                'Booking dibatalkan',
                match (true) {
                    $actor === null => "Booking {$code} dibatalkan otomatis karena Anda tidak hadir melewati batas waktu.",
                    $actor->isAdmin() => "Booking {$code} dibatalkan oleh bengkel.",
                    default => "Booking {$code} berhasil dibatalkan.",
                },
            ],
        };
    }

    private function tanggal(string $date): string
    {
        return Carbon::parse($date)->locale('id')->translatedFormat('j F Y');
    }
}
