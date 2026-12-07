<?php

namespace App\Providers;

use App\Core\Console\LoadTestCommand;
use App\Modules\Booking\Console\BookingWorkerCommand;
use App\Modules\Booking\Console\CancelNoShowBookings;
use App\Modules\Booking\Console\ConcurrencyTestCommand;
use App\Modules\Booking\Events\BookingStatusChanged;
use App\Modules\Booking\Models\Booking;
use App\Modules\Booking\Policies\BookingPolicy;
use App\Modules\Notification\Console\SendServiceReminders;
use App\Modules\Notification\Contracts\PushSender;
use App\Modules\Notification\Listeners\SendBookingNotification;
use App\Modules\Notification\Services\FirebasePushSender;
use App\Modules\Notification\Services\LogPushSender;
use App\Modules\Vehicle\Models\Vehicle;
use App\Modules\Vehicle\Policies\VehiclePolicy;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Kreait\Firebase\Contract\Messaging;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        // Satu-satunya tempat memilih mekanisme push. Mengganti FCM: buat kelas PushSender baru, ganti di sini.
        $this->app->bind(PushSender::class, fn ($app) => config('kayaknya.fcm.enabled')
            ? new FirebasePushSender($app->make(Messaging::class))
            : new LogPushSender());
    }

    public function boot(): void
    {
        // Policy kepemilikan data (OWASP API1). Akses ditolak secara default bila tidak ada aturan.
        Gate::policy(Vehicle::class, VehiclePolicy::class);
        Gate::policy(Booking::class, BookingPolicy::class);

        // Modul tidak berada di app/Listeners, jadi listener dan perintah didaftarkan eksplisit.
        Event::listen(BookingStatusChanged::class, SendBookingNotification::class);

        if ($this->app->runningInConsole()) {
            $this->commands([
                CancelNoShowBookings::class,
                SendServiceReminders::class,
                // Alat uji (bukan bagian layanan produksi): konkurensi booking dan beban 100 pengguna.
                ConcurrencyTestCommand::class,
                BookingWorkerCommand::class,
                LoadTestCommand::class,
            ]);
        }

        // Rate limit umum: 60 request per menit per pengguna, atau per IP bila belum login.
        // Limiter berjalan sebelum middleware auth, jadi pengguna dibaca langsung dari guard sanctum.
        RateLimiter::for('api', function (Request $request) {
            return Limit::perMinute(60)->by($request->user('sanctum')?->id ?: $request->ip());
        });

        // Rate limit login: 5 percobaan per menit per IP, dan 5 per menit per akun yang dituju
        // (menahan tebak password dari banyak IP ke satu akun).
        RateLimiter::for('login', function (Request $request) {
            $limits = [Limit::perMinute(5)->by('ip:'.$request->ip())];

            $login = $request->input('login');
            if (is_string($login) && trim($login) !== '') {
                $limits[] = Limit::perMinute(5)->by('login:'.mb_strtolower(trim($login)));
            }

            return $limits;
        });
    }
}
