<?php

namespace App\Modules\Notification\Services;

use App\Modules\Booking\Models\ServiceHistory;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Support\Facades\DB;

/** KF-11: pengingat servis berkala berdasarkan tanggal atau kilometer. */
class ServiceReminderService
{
    private const BATCH = 500;

    public function __construct(private readonly NotificationService $notifications)
    {
    }

    /** @return int jumlah pengingat yang dikirim */
    public function sendDue(): int
    {
        $dateLimit = today()->addDays((int) config('kayaknya.reminder_days_before'))->toDateString();
        $kmMargin = (int) config('kayaknya.reminder_km_before');

        $histories = ServiceHistory::query()
            ->select('service_histories.*')
            ->join('vehicles', 'vehicles.id', '=', 'service_histories.vehicle_id')
            ->where('vehicles.is_active', true)
            ->whereNull('service_histories.reminder_sent_at')
            ->where(function ($q) use ($dateLimit, $kmMargin) {
                $q->where('service_histories.next_due_date', '<=', $dateLimit)
                    // Tanpa pengurangan: kolom kilometer unsigned dapat error bila hasilnya negatif.
                    ->orWhereRaw('service_histories.next_due_km is not null and vehicles.current_km + ? >= service_histories.next_due_km', [$kmMargin]);
            })
            // Hanya riwayat terbaru per kendaraan dan jenis servis; yang lama sudah digantikan.
            ->whereNotExists(function (QueryBuilder $q) {
                $q->select(DB::raw(1))
                    ->from('service_histories as newer')
                    ->whereColumn('newer.vehicle_id', 'service_histories.vehicle_id')
                    ->whereColumn('newer.service_type_id', 'service_histories.service_type_id')
                    ->whereColumn('newer.id', '>', 'service_histories.id');
            })
            ->orderBy('service_histories.id')
            ->limit(self::BATCH)
            ->get();

        $sent = 0;
        foreach ($histories as $history) {
            // Klaim atomik: dua proses scheduler yang tumpang tindih tidak mengirim ganda.
            $claimed = ServiceHistory::query()
                ->whereKey($history->id)
                ->whereNull('reminder_sent_at')
                ->update(['reminder_sent_at' => now()]);

            if ($claimed === 1) {
                $this->notifications->notifyServiceReminder($history);
                $sent++;
            }
        }

        return $sent;
    }
}
