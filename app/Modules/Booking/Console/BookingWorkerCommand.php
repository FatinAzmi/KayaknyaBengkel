<?php

namespace App\Modules\Booking\Console;

use App\Core\Exceptions\ApiException;
use App\Models\User;
use App\Modules\Booking\Models\Booking;
use App\Modules\Booking\Services\BookingService;
use Illuminate\Console\Command;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * Pekerja untuk uji konkurensi (dipanggil oleh uji:konkurensi, bukan untuk dipakai langsung).
 * Menunggu sampai waktu mulai bersama (--at, detik Unix) lalu menjalankan satu aksi booking,
 * sehingga banyak proses menabrak basis data pada saat yang hampir sama.
 */
class BookingWorkerCommand extends Command
{
    protected $signature = 'uji:worker {aksi : book atau cancel}
        {--user= : id pengguna pelaku}
        {--vehicle= : id kendaraan}
        {--service= : id jenis servis}
        {--slot= : id slot}
        {--booking= : id booking (untuk cancel)}
        {--at= : waktu mulai bersama (detik Unix desimal)}';

    protected $description = 'Pekerja uji konkurensi booking (internal)';

    protected $hidden = true;

    public function handle(BookingService $bookings): int
    {
        $at = (float) $this->option('at');
        while ($at > 0 && microtime(true) < $at) {
            usleep(200);
        }

        try {
            $actor = User::query()->findOrFail((int) $this->option('user'));

            $result = match ($this->argument('aksi')) {
                'book' => ['ok' => true, 'code' => $bookings->create($actor, [
                    'vehicle_id' => (int) $this->option('vehicle'),
                    'service_id' => (int) $this->option('service'),
                    'slot_id' => (int) $this->option('slot'),
                    'customer_note' => null,
                ])->code],
                'cancel' => ['ok' => true, 'status' => $bookings->cancel(
                    Booking::query()->findOrFail((int) $this->option('booking')),
                    $actor,
                    'uji konkurensi',
                )->status->value],
                default => ['ok' => false, 'error' => 'AKSI_TIDAK_DIKENAL'],
            };
        } catch (ApiException $e) {
            $result = ['ok' => false, 'error' => $e->errorCode->value];
        } catch (ValidationException $e) {
            $result = ['ok' => false, 'error' => 'VALIDATION_FAILED', 'detail' => $e->errors()];
        } catch (Throwable $e) {
            $result = ['ok' => false, 'error' => 'EXCEPTION', 'detail' => $e::class.': '.$e->getMessage()];
        }

        $this->line('RESULT:'.json_encode($result));

        return self::SUCCESS;
    }
}
