<?php

namespace App\Core\Console;

use App\Models\User;
use App\Modules\Catalog\Models\ServiceType;
use App\Modules\Slot\Models\Slot;
use Carbon\Carbon;
use Illuminate\Console\Command;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Pool;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;

/**
 * KNF-01: daftar slot (E08) tampil dalam 2 detik atau kurang untuk 100 pengguna.
 * Membuat N pelanggan uji (masing-masing dengan token sendiri agar tidak saling menghabiskan batas
 * 60 permintaan per menit), menembak E08 serentak, lalu melaporkan persentil waktu respons.
 *
 * Server harus sudah berjalan. Catatan: "php artisan serve" memproses satu permintaan pada satu waktu,
 * sehingga hasilnya mengukur antrean server pengembangan. Untuk angka yang bermakna, jalankan lewat
 * Laravel Herd (nginx + php-fpm) atau server dengan beberapa pekerja.
 */
class LoadTestCommand extends Command
{
    protected $signature = 'uji:beban
        {--url=http://127.0.0.1:8000/api/v1 : alamat dasar API}
        {--users=100 : jumlah pengguna serentak}
        {--rounds=3 : jumlah putaran}
        {--limit=2000 : batas persentil ke-95 dalam milidetik}';

    protected $description = 'Uji beban E08 untuk 100 pengguna serentak (KNF-01)';

    public function handle(): int
    {
        if (app()->isProduction()) {
            $this->error('Perintah ini tidak boleh dijalankan di produksi.');

            return self::FAILURE;
        }

        $url = rtrim((string) $this->option('url'), '/');
        $users = max(1, (int) $this->option('users'));
        $rounds = max(1, (int) $this->option('rounds'));
        $limitMs = (int) $this->option('limit');

        try {
            Http::timeout(5)->acceptJson()->get($url.'/ping')->throw();
        } catch (\Throwable $e) {
            $this->error("Server tidak dapat dijangkau di {$url}. Jalankan dulu: php artisan serve");

            return self::FAILURE;
        }

        $service = ServiceType::query()->where('is_active', true)->orderBy('id')->first();
        if ($service === null) {
            $this->error('Belum ada jenis servis aktif. Jalankan: php artisan db:seed');

            return self::FAILURE;
        }

        $date = today()->addDay()->toDateString();
        $createdSlots = $this->ensureSlots($date);
        $made = [];

        try {
            $this->info("Menyiapkan {$users} pelanggan uji ...");
            $tokens = [];
            for ($i = 0; $i < $users; $i++) {
                $user = User::factory()->create([
                    'name' => 'UJI BEBAN '.$i,
                    'phone' => '0897'.str_pad((string) random_int(0, 99999999), 8, '0', STR_PAD_LEFT),
                    'email' => null,
                ]);
                $made[] = $user->id;
                $tokens[] = $user->createToken('uji-beban', ['*'], now()->addHour())->plainTextToken;
            }

            $query = ['date' => $date, 'service_id' => $service->id];

            // Pemanasan agar kompilasi awal dan koneksi basis data tidak dihitung.
            Http::withToken($tokens[0])->acceptJson()->get($url.'/slots', $query);

            $latencies = [];
            $status = [];
            $failures = 0;

            for ($round = 1; $round <= $rounds; $round++) {
                $this->line("Putaran {$round}/{$rounds}: {$users} permintaan serentak ...");
                $started = microtime(true);

                $responses = Http::pool(function (Pool $pool) use ($tokens, $url, $query) {
                    foreach ($tokens as $i => $token) {
                        $pool->as("u{$i}")->withToken($token)->acceptJson()->timeout(30)->get($url.'/slots', $query);
                    }
                });

                $wall = (microtime(true) - $started) * 1000;

                foreach ($responses as $response) {
                    if (! $response instanceof Response) {
                        $failures++;
                        $status['gagal koneksi'] = ($status['gagal koneksi'] ?? 0) + 1;

                        continue;
                    }
                    $status[$response->status()] = ($status[$response->status()] ?? 0) + 1;
                    $total = $response->handlerStats()['total_time'] ?? null;
                    $latencies[] = $total !== null ? $total * 1000 : $wall;
                }
            }

            return $this->laporkan($latencies, $status, $failures, $users * $rounds, $limitMs);
        } finally {
            $this->line('Membersihkan data uji ...');
            DB::table('personal_access_tokens')->where('tokenable_type', User::class)->whereIn('tokenable_id', $made)->delete();
            DB::table('users')->whereIn('id', $made)->delete();
            if ($createdSlots !== []) {
                DB::table('slots')->whereIn('id', $createdSlots)->delete();
            }
        }
    }

    /** Pastikan ada slot pada tanggal uji; yang dibuat di sini dihapus lagi di akhir. */
    private function ensureSlots(string $date): array
    {
        if (Slot::query()->where('slot_date', $date)->exists()) {
            return [];
        }

        $ids = [];
        foreach ([8, 10, 13, 15] as $hour) {
            $slot = new Slot([
                'slot_date' => $date,
                'start_time' => sprintf('%02d:00:00', $hour),
                'end_time' => Carbon::createFromTime($hour, 0)->addHours(2)->format('H:i:s'),
                'capacity_units' => 4,
            ]);
            $slot->used_units = 0;
            $slot->save();
            $ids[] = $slot->id;
        }

        return $ids;
    }

    private function laporkan(array $latencies, array $status, int $failures, int $sent, int $limitMs): int
    {
        sort($latencies);
        $n = count($latencies);
        $pct = fn (float $p) => $n === 0 ? 0.0 : $latencies[(int) min($n - 1, max(0, ceil($p / 100 * $n) - 1))];
        $p95 = $pct(95);
        $ok200 = $status[200] ?? 0;

        $this->newLine();
        $this->table(['Ukuran', 'Nilai'], [
            ['Permintaan dikirim', $sent],
            ['Status', collect($status)->map(fn ($v, $k) => "{$k}: {$v}")->implode(', ') ?: '-'],
            ['Rata-rata (ms)', $n ? round(array_sum($latencies) / $n, 1) : '-'],
            ['Median / p50 (ms)', round($pct(50), 1)],
            ['p95 (ms)', round($p95, 1)],
            ['p99 (ms)', round($pct(99), 1)],
            ['Terlama (ms)', $n ? round(max($latencies), 1) : '-'],
        ]);

        $lolos = $failures === 0 && $ok200 === $sent && $p95 <= $limitMs;
        $this->{$lolos ? 'info' : 'error'}($lolos
            ? "LOLOS: semua {$sent} permintaan 200 dan p95 {$p95} ms <= {$limitMs} ms (KNF-01)."
            : "GAGAL: perlu semua permintaan 200 dan p95 <= {$limitMs} ms.");
        if (! $lolos && ($status[429] ?? 0) > 0) {
            $this->warn('Ada respons 429: batas laju terlampaui, periksa apakah ada proses lain yang memakai alamat yang sama.');
        }
        $this->line('Catatan: "php artisan serve" memproses satu permintaan sekali waktu; gunakan Herd atau server multi-pekerja untuk angka yang realistis.');

        return $lolos ? self::SUCCESS : self::FAILURE;
    }
}
