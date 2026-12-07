<?php

namespace Tests\Feature\Notification;

use App\Models\User;
use App\Modules\Booking\Models\Booking;
use App\Modules\Booking\Models\ServiceHistory;
use App\Modules\Catalog\Models\ServiceType;
use App\Modules\Notification\Contracts\PushSender;
use App\Modules\Notification\Models\DeviceToken;
use App\Modules\Notification\Models\UserNotification;
use App\Modules\Slot\Models\Slot;
use App\Modules\Vehicle\Models\Vehicle;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ServiceReminderCommandTest extends TestCase
{
    use RefreshDatabase;

    private FakePushSender $push;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow(Carbon::parse('2026-12-10 08:00:00', 'Asia/Jakarta'));
        $this->push = new FakePushSender();
        $this->app->instance(PushSender::class, $this->push);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private int $urut = 0;

    private function riwayat(array $history = [], array $vehicle = [], ?Vehicle $existing = null, ?ServiceType $service = null): ServiceHistory
    {
        $customer = $existing?->owner ?? User::factory()->create();
        $vehicle = $existing ?? Vehicle::factory()->create(array_merge(['user_id' => $customer->id, 'current_km' => 10000], $vehicle));
        $service ??= ServiceType::factory()->create();

        $start = Carbon::createFromTime(6, 0)->addMinutes(30 * $this->urut++);
        $slot = Slot::factory()->create([
            'slot_date' => '2026-11-01',
            'start_time' => $start->format('H:i:s'),
            'end_time' => $start->copy()->addMinutes(30)->format('H:i:s'),
        ]);
        $booking = Booking::factory()->create([
            'user_id' => $customer->id,
            'vehicle_id' => $vehicle->id,
            'service_type_id' => $service->id,
            'slot_id' => $slot->id,
            'status' => 'selesai',
        ]);

        return ServiceHistory::create(array_merge([
            'booking_id' => $booking->id,
            'vehicle_id' => $vehicle->id,
            'service_type_id' => $service->id,
            'service_date' => '2026-11-01',
            'odometer_km' => 9000,
            'next_due_date' => '2027-03-01',
            'next_due_km' => 20000,
        ], $history));
    }

    private function jalankan(): void
    {
        $this->artisan('reminders:send-service')->assertSuccessful();
    }

    public function test_pengingat_berdasarkan_tanggal_jatuh_tempo_dalam_7_hari(): void
    {
        $dekat = $this->riwayat(['next_due_date' => '2026-12-15']);
        $jauh = $this->riwayat(['next_due_date' => '2027-02-01']);

        $this->jalankan();

        $this->assertNotNull($dekat->fresh()->reminder_sent_at);
        $this->assertNull($jauh->fresh()->reminder_sent_at);

        $n = UserNotification::firstOrFail();
        $this->assertSame('service_reminder', $n->type);
        $this->assertSame('Pengingat servis', $n->title);
        $this->assertSame($dekat->vehicle->user_id, $n->user_id);
        $this->assertStringContainsString('15 Desember 2026', $n->body);
        $this->assertStringContainsString($dekat->vehicle->plate_number, $n->body);
    }

    public function test_yang_sudah_lewat_jatuh_tempo_juga_diingatkan(): void
    {
        $telat = $this->riwayat(['next_due_date' => '2026-11-20']);

        $this->jalankan();

        $this->assertNotNull($telat->fresh()->reminder_sent_at);
    }

    public function test_pengingat_berdasarkan_kilometer(): void
    {
        // Batas 500 km: 19600 + 500 >= 20000.
        $dekat = $this->riwayat(['next_due_date' => '2027-06-01', 'next_due_km' => 20000], ['current_km' => 19600]);
        $jauh = $this->riwayat(['next_due_date' => '2027-06-01', 'next_due_km' => 20000], ['current_km' => 15000]);

        $this->jalankan();

        $this->assertNotNull($dekat->fresh()->reminder_sent_at);
        $this->assertNull($jauh->fresh()->reminder_sent_at);
        $this->assertStringContainsString('mendekati batas servis', UserNotification::firstOrFail()->body);
    }

    public function test_tanpa_interval_tidak_ada_pengingat(): void
    {
        $this->riwayat(['next_due_date' => null, 'next_due_km' => null]);

        $this->jalankan();

        $this->assertSame(0, UserNotification::count());
    }

    public function test_tidak_dikirim_dua_kali(): void
    {
        $r = $this->riwayat(['next_due_date' => '2026-12-12']);

        $this->jalankan();
        $this->jalankan();

        $this->assertSame(1, UserNotification::where('user_id', $r->vehicle->user_id)->count());
    }

    public function test_hanya_riwayat_terbaru_per_kendaraan_dan_jenis_servis(): void
    {
        $lama = $this->riwayat(['next_due_date' => '2026-12-01']);
        $service = $lama->serviceType;
        $baru = $this->riwayat(['service_date' => '2026-12-05', 'next_due_date' => '2027-03-05', 'next_due_km' => 30000], existing: $lama->vehicle, service: $service);

        $this->jalankan();

        // Riwayat lama sudah digantikan servis terbaru yang jatuh temponya masih jauh.
        $this->assertNull($lama->fresh()->reminder_sent_at);
        $this->assertNull($baru->fresh()->reminder_sent_at);
        $this->assertSame(0, UserNotification::count());
    }

    public function test_kendaraan_nonaktif_tidak_diingatkan(): void
    {
        $this->riwayat(['next_due_date' => '2026-12-12'], ['is_active' => false]);

        $this->jalankan();

        $this->assertSame(0, UserNotification::count());
    }

    public function test_pengingat_dikirim_sebagai_push_ke_perangkat_pemilik(): void
    {
        $r = $this->riwayat(['next_due_date' => '2026-12-12']);
        DeviceToken::create(['user_id' => $r->vehicle->user_id, 'token' => 'token-pemilik-kendaraan', 'platform' => 'android']);

        $this->jalankan();

        $this->assertCount(1, $this->push->sent);
        $this->assertSame(['token-pemilik-kendaraan'], $this->push->sent[0]['tokens']);
        $this->assertSame('service_reminder', $this->push->sent[0]['data']['type']);
        $this->assertNotNull(UserNotification::firstOrFail()->sent_at);
    }
}
