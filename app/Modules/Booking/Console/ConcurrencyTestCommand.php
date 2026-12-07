<?php

namespace App\Modules\Booking\Console;

use App\Models\User;
use App\Modules\Booking\Models\Booking;
use App\Modules\Booking\Services\BookingService;
use App\Modules\Catalog\Models\ServiceType;
use App\Modules\Slot\Models\Slot;
use App\Modules\Vehicle\Models\Vehicle;
use Carbon\Carbon;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Symfony\Component\Process\Process;

/**
 * KNF-04: uji booking bersamaan. Menjalankan banyak proses PHP terpisah yang menabrak basis data MySQL
 * pada saat yang hampir sama, lalu memeriksa bahwa tidak ada booking ganda, kuota tidak bocor, dan
 * kode booking tetap unik. Data uji dibuat sendiri dan dihapus kembali di akhir.
 *
 * Wajib MySQL/MariaDB: SQLite tidak memiliki kunci baris (lockForUpdate), sehingga hasilnya tidak bermakna.
 */
class ConcurrencyTestCommand extends Command
{
    protected $signature = 'uji:konkurensi {--workers=20 : jumlah proses bersamaan pada skenario A dan B}';

    protected $description = 'Uji konkurensi booking (KNF-04) terhadap basis data MySQL/MariaDB';

    /** @var array{users: list<int>, vehicles: list<int>, slots: list<int>, services: list<int>} */
    private array $made = ['users' => [], 'vehicles' => [], 'slots' => [], 'services' => []];

    private int $seq = 0;

    public function handle(BookingService $bookings): int
    {
        if (app()->isProduction()) {
            $this->error('Perintah ini tidak boleh dijalankan di produksi.');

            return self::FAILURE;
        }

        if (! in_array(DB::getDriverName(), ['mysql', 'mariadb'], true)) {
            $this->error('Uji konkurensi butuh MySQL/MariaDB (driver sekarang: '.DB::getDriverName().').');

            return self::FAILURE;
        }

        $workers = max(2, (int) $this->option('workers'));
        $this->info("Basis data: ".DB::getDatabaseName().", pekerja per skenario: {$workers}");
        $this->line('Data uji dibuat lalu dihapus otomatis. Proses bisa memakan satu sampai dua menit.');

        $rows = [];

        try {
            $rows[] = $this->skenarioSlotTerakhir($workers);
            $rows[] = $this->skenarioUnitCampur($workers);
            $rows[] = $this->skenarioBatasTigaBooking();
            $rows[] = $this->skenarioPembatalanGanda($bookings);
            $rows[] = $this->skenarioKodeUnik();
        } finally {
            $this->cleanup();
        }

        $this->newLine();
        $this->table(['Skenario', 'Hasil', 'Keterangan'], array_map(
            fn (array $r) => [$r['nama'], $r['lolos'] ? 'LOLOS' : 'GAGAL', $r['catatan']],
            $rows,
        ));

        $gagal = count(array_filter($rows, fn (array $r) => ! $r['lolos']));
        $this->{$gagal === 0 ? 'info' : 'error'}($gagal === 0 ? 'Semua skenario lolos.' : "{$gagal} skenario gagal.");

        return $gagal === 0 ? self::SUCCESS : self::FAILURE;
    }

    // ---- skenario ----

    /** A: N pelanggan berbeda memesan slot berkapasitas 3 serentak. Tepat 3 berhasil, sisanya SLOT_FULL. */
    private function skenarioSlotTerakhir(int $workers): array
    {
        $capacity = 3;
        $slot = $this->slot('06:00', $capacity);
        $service = $this->service(1);
        $jobs = [];
        for ($i = 0; $i < $workers; $i++) {
            $user = $this->customer();
            $jobs[] = ['book', $user->id, $this->vehicle($user)->id, $service->id, $slot->id];
        }

        $res = $this->jalankan($jobs);
        $ok = count(array_filter($res, fn ($r) => $r['ok']));
        $galatLain = $this->galatSelain($res, ['SLOT_FULL']);
        $used = (int) Slot::query()->whereKey($slot->id)->value('used_units');
        $tercatat = Booking::query()->where('slot_id', $slot->id)->count();

        return $this->hasil(
            "A. {$workers} pelanggan berebut slot berkapasitas {$capacity}",
            $ok === $capacity && $used === $capacity && $tercatat === $capacity && $galatLain === [],
            "berhasil={$ok} (harus {$capacity}), used_units={$used}, booking tercatat={$tercatat}".$this->tambahan($galatLain),
        );
    }

    /** B: servis 1 unit dan 2 unit bercampur pada slot berkapasitas 5. used_units harus sama dengan jumlah yang berhasil. */
    private function skenarioUnitCampur(int $workers): array
    {
        $slot = $this->slot('07:00', 5);
        $s1 = $this->service(1);
        $s2 = $this->service(2);
        $jobs = [];
        $unitPerJob = [];
        for ($i = 0; $i < $workers; $i++) {
            $user = $this->customer();
            $service = $i % 2 === 0 ? $s2 : $s1;
            $jobs[] = ['book', $user->id, $this->vehicle($user)->id, $service->id, $slot->id];
            $unitPerJob[] = $service->slot_units;
        }

        $res = $this->jalankan($jobs);
        $unitBerhasil = 0;
        foreach ($res as $i => $r) {
            if ($r['ok']) {
                $unitBerhasil += $unitPerJob[$i];
            }
        }
        $used = (int) Slot::query()->whereKey($slot->id)->value('used_units');
        $galatLain = $this->galatSelain($res, ['SLOT_FULL']);

        return $this->hasil(
            "B. Servis 1 dan 2 unit bercampur, kapasitas 5, {$workers} pemesan",
            $used === $unitBerhasil && $used <= 5 && $used >= 4 && $galatLain === [],
            "used_units={$used}, jumlah unit yang berhasil={$unitBerhasil}, kapasitas=5".$this->tambahan($galatLain),
        );
    }

    /** C: satu pelanggan memesan 8 slot berbeda serentak. Batas 3 booking aktif harus tertahan. */
    private function skenarioBatasTigaBooking(): array
    {
        $user = $this->customer();
        $vehicle = $this->vehicle($user);
        $service = $this->service(1);
        $slots = [];
        $jobs = [];
        for ($i = 0; $i < 8; $i++) {
            $slot = $this->slot(sprintf('%02d:00', 8 + $i), 4);
            $slots[] = $slot->id;
            $jobs[] = ['book', $user->id, $vehicle->id, $service->id, $slot->id];
        }

        $res = $this->jalankan($jobs);
        $ok = count(array_filter($res, fn ($r) => $r['ok']));
        $galatLain = $this->galatSelain($res, ['BOOKING_LIMIT_REACHED']);
        $max = (int) config('kayaknya.max_active_bookings');
        $aktif = Booking::query()->where('user_id', $user->id)->count();

        return $this->hasil(
            'C. Satu pelanggan memesan 8 slot serentak (batas '.$max.' booking aktif)',
            $ok === $max && $aktif === $max && $galatLain === [],
            "berhasil={$ok} (harus {$max}), booking tercatat={$aktif}".$this->tambahan($galatLain),
        );
    }

    /** D: satu booking dibatalkan 8 proses serentak. Hanya satu yang berhasil dan kuota kembali tepat sekali. */
    private function skenarioPembatalanGanda(BookingService $bookings): array
    {
        $slot = $this->slot('16:00', 4);
        $service = $this->service(2);
        $user = $this->customer();
        $booking = $bookings->create($user, [
            'vehicle_id' => $this->vehicle($user)->id,
            'service_id' => $service->id,
            'slot_id' => $slot->id,
        ]);
        $admin = $this->admin();

        $jobs = [];
        for ($i = 0; $i < 8; $i++) {
            $jobs[] = ['cancel', $admin->id, null, null, null, $booking->id];
        }

        $res = $this->jalankan($jobs);
        $ok = count(array_filter($res, fn ($r) => $r['ok']));
        $galatLain = $this->galatSelain($res, ['INVALID_STATUS_TRANSITION']);
        $used = (int) Slot::query()->whereKey($slot->id)->value('used_units');

        return $this->hasil(
            'D. Satu booking dibatalkan 8 proses serentak',
            $ok === 1 && $used === 0 && $galatLain === [],
            "pembatalan berhasil={$ok} (harus 1), used_units={$used} (harus 0)".$this->tambahan($galatLain),
        );
    }

    /** E: 15 pelanggan memesan 15 slot pada tanggal yang sama serentak. Semua kode booking harus unik. */
    private function skenarioKodeUnik(): array
    {
        $service = $this->service(1);
        $jobs = [];
        for ($i = 0; $i < 15; $i++) {
            $user = $this->customer();
            $slot = $this->slot(Carbon::createFromTime(9, 0)->addMinutes(30 * $i)->format('H:i'), 4, '2099-01-01');
            $jobs[] = ['book', $user->id, $this->vehicle($user)->id, $service->id, $slot->id];
        }

        $res = $this->jalankan($jobs);
        $kode = array_values(array_filter(array_map(fn ($r) => $r['code'] ?? null, $res)));
        $ok = count($kode);
        $unik = count(array_unique($kode));
        $galat = $this->galatSelain($res, []);

        return $this->hasil(
            'E. 15 pemesan serentak pada tanggal yang sama (kode booking unik)',
            $ok === 15 && $unik === 15 && $galat === [],
            "berhasil={$ok}/15, kode unik={$unik}".$this->tambahan($galat),
        );
    }

    // ---- menjalankan proses paralel ----

    /**
     * @param  list<array{0: string, 1: int, 2?: ?int, 3?: ?int, 4?: ?int, 5?: ?int}>  $jobs
     * @return list<array<string, mixed>> hasil sesuai urutan $jobs
     */
    private function jalankan(array $jobs): array
    {
        // Memberi waktu semua proses selesai melakukan bootstrap Laravel sebelum aba-aba mulai bersama.
        $at = microtime(true) + 4 + count($jobs) * 0.15;

        $procs = [];
        foreach ($jobs as $i => $job) {
            $args = [PHP_BINARY, base_path('artisan'), 'uji:worker', $job[0], "--user={$job[1]}", "--at={$at}"];
            foreach (['vehicle' => 2, 'service' => 3, 'slot' => 4, 'booking' => 5] as $name => $pos) {
                if (! empty($job[$pos])) {
                    $args[] = "--{$name}={$job[$pos]}";
                }
            }
            $procs[$i] = new Process($args, base_path(), null, null, 180);
            $procs[$i]->start();
        }

        $out = [];
        foreach ($procs as $i => $proc) {
            $proc->wait();
            $line = collect(explode("\n", $proc->getOutput()))->first(fn ($l) => str_starts_with(trim($l), 'RESULT:'));
            $out[$i] = $line !== null
                ? (json_decode(substr(trim($line), 7), true) ?? ['ok' => false, 'error' => 'OUTPUT_RUSAK'])
                : ['ok' => false, 'error' => 'PROSES_GAGAL', 'detail' => trim($proc->getErrorOutput() ?: $proc->getOutput())];
        }

        return $out;
    }

    /** @return list<string> galat yang tidak diharapkan */
    private function galatSelain(array $results, array $diharapkan): array
    {
        $lain = [];
        foreach ($results as $r) {
            if (! $r['ok'] && ! in_array($r['error'] ?? '?', $diharapkan, true)) {
                $lain[] = ($r['error'] ?? '?').(isset($r['detail']) ? ' ('.(is_string($r['detail']) ? mb_substr($r['detail'], 0, 120) : json_encode($r['detail'])).')' : '');
            }
        }

        return array_values(array_unique($lain));
    }

    private function tambahan(array $galatLain): string
    {
        return $galatLain === [] ? '' : '; galat tak terduga: '.implode(' | ', $galatLain);
    }

    private function hasil(string $nama, bool $lolos, string $catatan): array
    {
        return ['nama' => $nama, 'lolos' => $lolos, 'catatan' => $catatan];
    }

    // ---- data uji ----

    private function customer(): User
    {
        $user = User::factory()->create(['name' => 'UJI KONKURENSI', 'phone' => '0899'.str_pad((string) random_int(0, 99999999), 8, '0', STR_PAD_LEFT), 'email' => null]);
        $this->made['users'][] = $user->id;

        return $user;
    }

    private function admin(): User
    {
        $user = User::factory()->admin()->create(['name' => 'UJI KONKURENSI ADMIN', 'phone' => '0898'.str_pad((string) random_int(0, 99999999), 8, '0', STR_PAD_LEFT), 'email' => null]);
        $this->made['users'][] = $user->id;

        return $user;
    }

    private function vehicle(User $user): Vehicle
    {
        $vehicle = Vehicle::factory()->create(['user_id' => $user->id, 'plate_number' => 'UJI '.random_int(1000, 9999).' '.chr(65 + $this->seq++ % 26).chr(65 + intdiv($this->seq, 26) % 26)]);
        $this->made['vehicles'][] = $vehicle->id;

        return $vehicle;
    }

    private function service(int $units): ServiceType
    {
        $service = ServiceType::factory()->create(['name' => 'UJI-KONKURENSI-'.uniqid(), 'slot_units' => $units]);
        $this->made['services'][] = $service->id;

        return $service;
    }

    private function slot(string $start, int $capacity, ?string $date = null): Slot
    {
        static $hari = 0;
        // Tanggal jauh di depan dan unik per slot agar tidak mengenai data pengembangan; skenario E memakai tanggal tetap.
        $tanggal = $date ?? Carbon::parse('2098-01-01')->addDays($hari++)->toDateString();

        $slot = new Slot([
            'slot_date' => $tanggal,
            'start_time' => $start.':00',
            'end_time' => Carbon::createFromFormat('H:i', $start)->addMinutes(30)->format('H:i:s'),
            'capacity_units' => $capacity,
        ]);
        $slot->used_units = 0;
        $slot->save();
        $this->made['slots'][] = $slot->id;

        return $slot;
    }

    private function cleanup(): void
    {
        $this->line('Membersihkan data uji ...');
        $bookingIds = Booking::query()->whereIn('user_id', $this->made['users'])->pluck('id');

        DB::transaction(function () use ($bookingIds) {
            DB::table('booking_status_logs')->whereIn('booking_id', $bookingIds)->delete();
            DB::table('service_histories')->whereIn('booking_id', $bookingIds)->delete();
            DB::table('notifications')->whereIn('user_id', $this->made['users'])->delete();
            DB::table('bookings')->whereIn('id', $bookingIds)->delete();
            DB::table('vehicles')->whereIn('id', $this->made['vehicles'])->delete();
            DB::table('users')->whereIn('id', $this->made['users'])->delete();
            DB::table('slots')->whereIn('id', $this->made['slots'])->delete();
            DB::table('service_types')->whereIn('id', $this->made['services'])->delete();
        });
    }
}
