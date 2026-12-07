<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

/*
| Tugas terjadwal KayaknyaBengkel. Produksi: jalankan "php artisan schedule:work" (lokal)
| atau cron "* * * * * php artisan schedule:run" (server).
*/

// Booking Dibooking yang tidak dihadiri melewati batas waktu dibatalkan oleh Sistem dan kuota dikembalikan.
Schedule::command('bookings:cancel-no-show')->everyFiveMinutes()->withoutOverlapping();

// Pengingat servis berkala berdasarkan tanggal atau kilometer (KF-11).
Schedule::command('reminders:send-service')->dailyAt('08:00')->withoutOverlapping();

// Token login kedaluwarsa dibersihkan agar tabel personal_access_tokens tidak membengkak.
Schedule::command('sanctum:prune-expired --hours=24')->daily();
