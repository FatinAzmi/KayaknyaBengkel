<?php

namespace Tests\Feature\Notification;

use App\Models\User;
use App\Modules\Booking\Enums\BookingStatus;
use App\Modules\Booking\Models\Booking;
use App\Modules\Catalog\Models\ServiceType;
use App\Modules\Notification\Contracts\PushSender;
use App\Modules\Notification\Models\DeviceToken;
use App\Modules\Notification\Models\UserNotification;
use App\Modules\Slot\Models\Slot;
use App\Modules\Vehicle\Models\Vehicle;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class BookingNotificationTest extends TestCase
{
    use RefreshDatabase;

    private FakePushSender $push;

    protected function setUp(): void
    {
        parent::setUp();
        $this->push = new FakePushSender();
        $this->app->instance(PushSender::class, $this->push);
    }

    private int $urut = 0;

    private function slotBesok(): Slot
    {
        $start = Carbon::createFromTime(6, 0)->addMinutes(30 * $this->urut++);

        return Slot::factory()->create([
            'slot_date' => today()->addDay()->toDateString(),
            'start_time' => $start->format('H:i:s'),
            'end_time' => $start->copy()->addMinutes(30)->format('H:i:s'),
            'capacity_units' => 4,
            'used_units' => 1,
        ]);
    }

    private function booking(BookingStatus $status, ?User $customer = null): Booking
    {
        $customer ??= User::factory()->create();

        return Booking::factory()->create([
            'user_id' => $customer->id,
            'vehicle_id' => Vehicle::factory()->create(['user_id' => $customer->id, 'plate_number' => 'B 1234 XYZ'])->id,
            'service_type_id' => ServiceType::factory()->create()->id,
            'slot_id' => $this->slotBesok()->id,
            'status' => $status,
        ]);
    }

    private function daftarkanPerangkat(User $user, string $token = 'token-perangkat-satu'): void
    {
        DeviceToken::create(['user_id' => $user->id, 'token' => $token, 'platform' => 'android']);
    }

    public function test_membuat_booking_mencatat_notifikasi_dan_mengirim_push(): void
    {
        $user = User::factory()->create();
        $this->daftarkanPerangkat($user);
        Sanctum::actingAs($user);
        $slot = $this->slotBesok();

        $res = $this->postJson('/api/v1/bookings', [
            'vehicle_id' => Vehicle::factory()->create(['user_id' => $user->id])->id,
            'service_id' => ServiceType::factory()->create()->id,
            'slot_id' => $slot->id,
        ])->assertCreated();

        $n = UserNotification::where('user_id', $user->id)->firstOrFail();
        $this->assertSame('booking_status', $n->type);
        $this->assertSame('Booking berhasil dibuat', $n->title);
        $this->assertSame($res->json('data.id'), $n->booking_id);
        $this->assertNotNull($n->sent_at);
        $this->assertCount(1, $this->push->sent);
        $this->assertSame(['token-perangkat-satu'], $this->push->sent[0]['tokens']);
        $this->assertSame($n->id, $this->push->sent[0]['data']['notification_id']);
    }

    public function test_perubahan_status_memberi_notifikasi_ke_pelanggan_bukan_ke_admin(): void
    {
        $customer = User::factory()->create();
        $this->daftarkanPerangkat($customer);
        $booking = $this->booking(BookingStatus::Dikerjakan, $customer);
        $admin = User::factory()->admin()->create();
        Sanctum::actingAs($admin);

        $this->patchJson("/api/v1/bookings/{$booking->id}/status", ['status' => 'selesai'])->assertOk();

        $this->assertSame(1, UserNotification::count());
        $n = UserNotification::firstOrFail();
        $this->assertSame($customer->id, $n->user_id);
        $this->assertSame($booking->id, $n->booking_id);
        $this->assertSame('Servis selesai', $n->title);
        $this->assertStringContainsString('B 1234 XYZ', $n->body);
        $this->assertSame('booking_status', $this->push->sent[0]['data']['type']);
    }

    public function test_setiap_status_punya_judul_yang_sesuai(): void
    {
        $admin = User::factory()->admin()->create();
        Sanctum::actingAs($admin);
        $booking = $this->booking(BookingStatus::Diterima);

        foreach ([
            'diperiksa' => 'Kendaraan sedang diperiksa',
            'menunggu_persetujuan' => 'Menunggu persetujuan Anda',
            'dikerjakan' => 'Kendaraan sedang dikerjakan',
            'selesai' => 'Servis selesai',
            'diambil' => 'Kendaraan sudah diambil',
        ] as $status => $judul) {
            $this->patchJson("/api/v1/bookings/{$booking->id}/status", ['status' => $status, 'note' => 'Tambah rem'])->assertOk();
            $this->assertSame($judul, UserNotification::latest('id')->first()->title);
        }
    }

    public function test_tanpa_perangkat_notifikasi_tetap_tercatat_tetapi_tidak_dikirim(): void
    {
        $booking = $this->booking(BookingStatus::Diterima);
        Sanctum::actingAs(User::factory()->mekanik()->create());

        $this->patchJson("/api/v1/bookings/{$booking->id}/status", ['status' => 'diperiksa'])->assertOk();

        $n = UserNotification::firstOrFail();
        $this->assertNull($n->sent_at);
        $this->assertSame([], $this->push->sent);
    }

    public function test_token_yang_ditolak_layanan_push_dihapus(): void
    {
        $customer = User::factory()->create();
        $this->daftarkanPerangkat($customer, 'token-masih-hidup');
        $this->daftarkanPerangkat($customer, 'token-sudah-mati');
        $this->push->invalid = ['token-sudah-mati'];
        $booking = $this->booking(BookingStatus::Diterima, $customer);
        Sanctum::actingAs(User::factory()->admin()->create());

        $this->patchJson("/api/v1/bookings/{$booking->id}/status", ['status' => 'diperiksa'])->assertOk();

        $this->assertDatabaseHas('device_tokens', ['token' => 'token-masih-hidup']);
        $this->assertDatabaseMissing('device_tokens', ['token' => 'token-sudah-mati']);
    }

    public function test_kegagalan_fcm_tidak_membatalkan_perubahan_status(): void
    {
        $customer = User::factory()->create();
        $this->daftarkanPerangkat($customer);
        $this->push->throw = new \RuntimeException('FCM tidak dapat dijangkau');
        $booking = $this->booking(BookingStatus::Diterima, $customer);
        Sanctum::actingAs(User::factory()->admin()->create());

        $this->patchJson("/api/v1/bookings/{$booking->id}/status", ['status' => 'diperiksa'])
            ->assertOk()
            ->assertJsonPath('data.status', 'diperiksa');

        $this->assertSame(BookingStatus::Diperiksa, $booking->fresh()->status);
        $n = UserNotification::firstOrFail();
        $this->assertNull($n->sent_at);
    }

    public function test_transisi_ditolak_tidak_membuat_notifikasi(): void
    {
        $booking = $this->booking(BookingStatus::Dibooking);
        Sanctum::actingAs(User::factory()->admin()->create());

        $this->patchJson("/api/v1/bookings/{$booking->id}/status", ['status' => 'selesai'])->assertStatus(409);

        $this->assertSame(0, UserNotification::count());
    }

    public function test_pembatalan_oleh_pelanggan_mencatat_tepat_satu_notifikasi(): void
    {
        $customer = User::factory()->create();
        $booking = $this->booking(BookingStatus::Dibooking, $customer);
        Sanctum::actingAs($customer);

        $this->patchJson("/api/v1/bookings/{$booking->id}/cancel")->assertOk();

        $this->assertSame(1, UserNotification::count());
        $n = UserNotification::firstOrFail();
        $this->assertSame('Booking dibatalkan', $n->title);
        $this->assertStringContainsString('berhasil dibatalkan', $n->body);
    }

    public function test_pembatalan_admin_lewat_e15_tidak_menggandakan_notifikasi(): void
    {
        $booking = $this->booking(BookingStatus::Dibooking);
        Sanctum::actingAs(User::factory()->admin()->create());

        $this->patchJson("/api/v1/bookings/{$booking->id}/status", ['status' => 'dibatalkan', 'note' => 'Bengkel tutup'])->assertOk();

        $this->assertSame(1, UserNotification::count());
        $this->assertStringContainsString('dibatalkan oleh bengkel', UserNotification::first()->body);
    }
}
