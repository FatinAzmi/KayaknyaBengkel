<?php

namespace Tests\Feature\Booking;

use App\Models\User;
use App\Modules\Booking\Enums\BookingStatus;
use App\Modules\Booking\Events\BookingStatusChanged;
use App\Modules\Booking\Models\Booking;
use App\Modules\Booking\Models\BookingStatusLog;
use App\Modules\Booking\Models\ServiceHistory;
use App\Modules\Catalog\Models\ServiceType;
use App\Modules\Slot\Models\Slot;
use App\Modules\Vehicle\Models\Vehicle;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class BookingStatusApiTest extends TestCase
{
    use RefreshDatabase;

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private int $urut = 0;

    private function slotHariIni(): Slot
    {
        $start = Carbon::createFromTime(6, 0)->addMinutes(30 * $this->urut++);

        return Slot::factory()->create([
            'slot_date' => today()->toDateString(),
            'start_time' => $start->format('H:i:s'),
            'end_time' => $start->copy()->addMinutes(30)->format('H:i:s'),
            'capacity_units' => 4,
            'used_units' => 1,
        ]);
    }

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

    private function booking(BookingStatus $status, ?Slot $slot = null, array $service = [], array $vehicle = [], array $extra = []): Booking
    {
        $customer = User::factory()->create();

        return Booking::factory()->create(array_merge([
            'user_id' => $customer->id,
            'vehicle_id' => Vehicle::factory()->create(array_merge(['user_id' => $customer->id], $vehicle))->id,
            'service_type_id' => ServiceType::factory()->create($service)->id,
            'slot_id' => ($slot ?? $this->slotHariIni())->id,
            'status' => $status,
        ], $extra));
    }

    private function sebagai(string $peran): User
    {
        $user = match ($peran) {
            'admin' => User::factory()->admin()->create(),
            'mekanik' => User::factory()->mekanik()->create(),
            default => User::factory()->create(),
        };
        Sanctum::actingAs($user);

        return $user;
    }

    private function ubah(Booking $booking, array $body): \Illuminate\Testing\TestResponse
    {
        return $this->patchJson("/api/v1/bookings/{$booking->id}/status", $body);
    }

    // ---- alur lengkap ----

    public function test_alur_lengkap_dari_dibooking_sampai_diambil_dan_terekam_di_log(): void
    {
        $booking = $this->booking(BookingStatus::Dibooking);
        $admin = $this->sebagai('admin');
        $mekanik = User::factory()->mekanik()->create();

        $this->ubah($booking, ['status' => 'diterima'])->assertOk()->assertJsonPath('data.status', 'diterima');

        Sanctum::actingAs($mekanik);
        $this->ubah($booking, ['status' => 'diperiksa'])->assertOk()
            ->assertJsonPath('data.mechanic.id', $mekanik->id);
        $this->ubah($booking, ['status' => 'menunggu_persetujuan', 'note' => 'Rantai perlu diganti'])->assertOk();
        $this->ubah($booking, ['status' => 'dikerjakan'])->assertOk();
        $this->ubah($booking, ['status' => 'selesai', 'odometer_km' => 12500])->assertOk()
            ->assertJsonPath('data.status', 'selesai');

        Sanctum::actingAs($admin);
        $this->ubah($booking, ['status' => 'diambil'])->assertOk()->assertJsonPath('data.status', 'diambil');

        $this->assertSame(
            ['diterima', 'diperiksa', 'menunggu_persetujuan', 'dikerjakan', 'selesai', 'diambil'],
            BookingStatusLog::where('booking_id', $booking->id)->orderBy('id')->get()
                ->map(fn ($l) => $l->status->value)->all(),
        );
        $this->assertSame($admin->id, BookingStatusLog::where('booking_id', $booking->id)->latest('id')->first()->changed_by);
    }

    // ---- transisi tidak valid: 409 ----

    public function test_melompati_status_ditolak_409(): void
    {
        $this->sebagai('admin');

        foreach ([
            [BookingStatus::Dibooking, 'dikerjakan'],
            [BookingStatus::Dibooking, 'selesai'],
            [BookingStatus::Diterima, 'dikerjakan'],
            [BookingStatus::Diterima, 'selesai'],
            [BookingStatus::Diperiksa, 'selesai'],
            [BookingStatus::Dikerjakan, 'diambil'],
        ] as [$dari, $ke]) {
            $booking = $this->booking($dari);
            $this->ubah($booking, ['status' => $ke])
                ->assertStatus(409)
                ->assertJsonPath('error.code', 'INVALID_STATUS_TRANSITION')
                ->assertJsonPath('error.details.from', $dari->value)
                ->assertJsonPath('error.details.to', $ke);
            $this->assertSame($dari, $booking->fresh()->status);
        }
    }

    public function test_mundur_dan_status_yang_sama_ditolak_409(): void
    {
        $this->sebagai('admin');

        $this->ubah($this->booking(BookingStatus::Dikerjakan), ['status' => 'diperiksa'])->assertStatus(409);
        $this->ubah($this->booking(BookingStatus::Diterima), ['status' => 'diterima'])->assertStatus(409);
        $this->ubah($this->booking(BookingStatus::Selesai), ['status' => 'dikerjakan'])->assertStatus(409);
    }

    public function test_status_akhir_tidak_bisa_diubah_lagi(): void
    {
        $this->sebagai('admin');

        foreach ([BookingStatus::Diambil, BookingStatus::Dibatalkan] as $akhir) {
            foreach (['diterima', 'diperiksa', 'dikerjakan', 'selesai', 'diambil', 'dibatalkan'] as $ke) {
                $this->ubah($this->booking($akhir), ['status' => $ke])->assertStatus(409);
            }
        }
    }

    public function test_admin_dapat_menerima_booking_pada_tanggal_mana_pun_secara_bawaan(): void
    {
        $this->sebagai('admin');
        $besok = $this->booking(BookingStatus::Dibooking, $this->slotBesok());

        $this->ubah($besok, ['status' => 'diterima'])->assertOk()->assertJsonPath('data.status', 'diterima');
        $this->assertSame(BookingStatus::Diterima, $besok->fresh()->status);
    }

    public function test_diterima_hanya_pada_hari_booking_bila_aturan_ketat_dinyalakan(): void
    {
        config(['kayaknya.accept_only_on_slot_date' => true]);
        $this->sebagai('admin');
        $besok = $this->booking(BookingStatus::Dibooking, $this->slotBesok());

        $this->ubah($besok, ['status' => 'diterima'])
            ->assertStatus(409)
            ->assertJsonPath('error.code', 'INVALID_STATUS_TRANSITION');
        $this->assertSame(BookingStatus::Dibooking, $besok->fresh()->status);

        $this->ubah($this->booking(BookingStatus::Dibooking), ['status' => 'diterima'])->assertOk();
    }

    // ---- peran ----

    public function test_mekanik_tidak_bisa_menerima_booking_atau_menyerahkan_kendaraan(): void
    {
        $this->sebagai('mekanik');

        // Dibooking dan Selesai di luar status kerja mekanik: policy menolak sebelum validasi.
        $this->ubah($this->booking(BookingStatus::Dibooking), ['status' => 'diterima'])->assertForbidden();
        $this->ubah($this->booking(BookingStatus::Selesai), ['status' => 'diambil'])->assertForbidden();
    }

    public function test_mekanik_tidak_bisa_membatalkan_booking_yang_sedang_dikerjakan(): void
    {
        $this->sebagai('mekanik');
        $booking = $this->booking(BookingStatus::Diterima);

        // Dibatalkan tidak ada dari Diterima: 409 (bukan lewat celah peran).
        $this->ubah($booking, ['status' => 'dibatalkan'])->assertStatus(409);
        $this->assertSame(BookingStatus::Diterima, $booking->fresh()->status);
    }

    public function test_pelanggan_ditolak_403_dan_tanpa_login_401(): void
    {
        $booking = $this->booking(BookingStatus::Dibooking);

        $this->patchJson("/api/v1/bookings/{$booking->id}/status", ['status' => 'diterima'])->assertUnauthorized();

        $pemilik = $booking->customer;
        Sanctum::actingAs($pemilik);
        $this->ubah($booking, ['status' => 'diterima'])->assertForbidden();
        $this->assertSame(BookingStatus::Dibooking, $booking->fresh()->status);
    }

    public function test_booking_tidak_ada_404(): void
    {
        $this->sebagai('admin');

        $this->patchJson('/api/v1/bookings/99999/status', ['status' => 'diterima'])->assertNotFound();
    }

    // ---- validasi ----

    public function test_validasi_input(): void
    {
        $this->sebagai('admin');
        $booking = $this->booking(BookingStatus::Diperiksa);

        $this->ubah($booking, [])->assertStatus(422)->assertJsonValidationErrors(['status'], 'error.details');
        $this->ubah($booking, ['status' => 'ngawur'])->assertStatus(422);
        $this->ubah($booking, ['status' => 'dikerjakan', 'odometer_km' => -1])->assertStatus(422);
        $this->ubah($booking, ['status' => 'dikerjakan', 'odometer_km' => 'abc'])->assertStatus(422);
        $this->ubah($booking, ['status' => 'dikerjakan', 'mechanic_id' => User::factory()->create()->id])->assertStatus(422);
        $this->ubah($booking, ['status' => 'dikerjakan', 'note' => str_repeat('a', 501)])->assertStatus(422);
        $this->assertSame(BookingStatus::Diperiksa, $booking->fresh()->status);
    }

    public function test_menunggu_persetujuan_wajib_catatan(): void
    {
        $this->sebagai('mekanik');
        $booking = $this->booking(BookingStatus::Diperiksa);

        $this->ubah($booking, ['status' => 'menunggu_persetujuan'])->assertStatus(422);
        $this->ubah($booking, ['status' => 'menunggu_persetujuan', 'note' => ''])->assertStatus(422);
        $this->ubah($booking, ['status' => 'menunggu_persetujuan', 'note' => 'Kampas rem habis'])->assertOk();

        $this->assertSame('Kampas rem habis', BookingStatusLog::where('booking_id', $booking->id)->latest('id')->first()->note);
    }

    public function test_mass_assignment_kolom_lain_diabaikan(): void
    {
        $this->sebagai('admin');
        $booking = $this->booking(BookingStatus::Diperiksa);
        $lain = User::factory()->create();

        $this->ubah($booking, ['status' => 'dikerjakan', 'user_id' => $lain->id, 'code' => 'HACK'])->assertOk();

        $fresh = $booking->fresh();
        $this->assertSame($booking->user_id, $fresh->user_id);
        $this->assertSame($booking->code, $fresh->code);
    }

    // ---- penugasan mekanik & odometer ----

    public function test_mekanik_pertama_menjadi_penanggung_jawab_dan_tidak_tertimpa(): void
    {
        $booking = $this->booking(BookingStatus::Diterima);
        $pertama = $this->sebagai('mekanik');
        $this->ubah($booking, ['status' => 'diperiksa'])->assertOk();

        $kedua = $this->sebagai('mekanik');
        $this->ubah($booking, ['status' => 'dikerjakan'])->assertOk()
            ->assertJsonPath('data.mechanic.id', $pertama->id);
        $this->assertNotSame($pertama->id, $kedua->id);
    }

    public function test_admin_dapat_menugaskan_mekanik_tetapi_mekanik_tidak_dapat_mengalihkan(): void
    {
        $booking = $this->booking(BookingStatus::Diterima);
        $mekanik = User::factory()->mekanik()->create();
        $this->sebagai('admin');

        $this->ubah($booking, ['status' => 'diperiksa', 'mechanic_id' => $mekanik->id])->assertOk()
            ->assertJsonPath('data.mechanic.id', $mekanik->id);

        $lain = User::factory()->mekanik()->create();
        Sanctum::actingAs($lain);
        $this->ubah($booking, ['status' => 'dikerjakan', 'mechanic_id' => $lain->id])->assertOk()
            ->assertJsonPath('data.mechanic.id', $mekanik->id);
    }

    // ---- riwayat servis saat Selesai ----

    public function test_selesai_membentuk_riwayat_servis_dan_pengingat(): void
    {
        $this->sebagai('mekanik');
        $booking = $this->booking(
            BookingStatus::Dikerjakan,
            service: ['interval_days' => 90, 'interval_km' => 5000],
            vehicle: ['current_km' => 12000],
        );

        $this->ubah($booking, ['status' => 'selesai', 'odometer_km' => 12400, 'note' => 'Oli dan filter diganti'])
            ->assertOk()
            ->assertJsonPath('data.service_history.next_due_km', 17400)
            ->assertJsonPath('data.service_history.next_due_date', today()->addDays(90)->toDateString());

        $h = ServiceHistory::where('booking_id', $booking->id)->firstOrFail();
        $this->assertSame(today()->toDateString(), $h->service_date);
        $this->assertSame(12400, $h->odometer_km);
        $this->assertSame('Oli dan filter diganti', $h->notes);
        $this->assertSame($booking->vehicle_id, $h->vehicle_id);
        $this->assertSame($booking->service_type_id, $h->service_type_id);
        $this->assertNull($h->reminder_sent_at);
        $this->assertSame(12400, $booking->vehicle->fresh()->current_km);
    }

    public function test_riwayat_tanpa_odometer_memakai_km_kendaraan_dan_tanpa_interval_tanpa_pengingat(): void
    {
        $this->sebagai('admin');

        $a = $this->booking(BookingStatus::Dikerjakan, service: ['interval_days' => 30, 'interval_km' => 2000], vehicle: ['current_km' => 8000]);
        $this->ubah($a, ['status' => 'selesai'])->assertOk();
        $ha = ServiceHistory::where('booking_id', $a->id)->firstOrFail();
        $this->assertNull($ha->odometer_km);
        $this->assertSame(10000, $ha->next_due_km);
        $this->assertSame(8000, $a->vehicle->fresh()->current_km);

        $b = $this->booking(BookingStatus::Dikerjakan, service: ['interval_days' => null, 'interval_km' => null]);
        $this->ubah($b, ['status' => 'selesai'])->assertOk();
        $hb = ServiceHistory::where('booking_id', $b->id)->firstOrFail();
        $this->assertNull($hb->next_due_date);
        $this->assertNull($hb->next_due_km);
    }

    public function test_kilometer_kendaraan_tidak_pernah_turun(): void
    {
        $this->sebagai('admin');
        $booking = $this->booking(BookingStatus::Dikerjakan, vehicle: ['current_km' => 20000]);

        $this->ubah($booking, ['status' => 'selesai', 'odometer_km' => 15000])->assertOk();

        $this->assertSame(20000, $booking->vehicle->fresh()->current_km);
    }

    public function test_riwayat_hanya_dibuat_saat_selesai(): void
    {
        $this->sebagai('admin');
        $booking = $this->booking(BookingStatus::Diperiksa);

        $this->ubah($booking, ['status' => 'dikerjakan'])->assertOk();

        $this->assertSame(0, ServiceHistory::count());
    }

    // ---- pembatalan lewat E15 ----

    public function test_admin_membatalkan_lewat_e15_mengembalikan_kuota_dan_mencatat_alasan(): void
    {
        $this->sebagai('admin');
        $slot = $this->slotBesok();
        $booking = $this->booking(BookingStatus::Dibooking, $slot);

        $this->ubah($booking, ['status' => 'dibatalkan', 'note' => 'Bengkel tutup'])->assertOk()
            ->assertJsonPath('data.status', 'dibatalkan')
            ->assertJsonPath('data.cancel_reason', 'Bengkel tutup');

        $this->assertSame(0, $slot->fresh()->used_units);
    }

    public function test_pembatalan_lewat_e15_dari_status_kerja_ditolak(): void
    {
        $this->sebagai('admin');
        $slot = $this->slotHariIni();
        $booking = $this->booking(BookingStatus::Diterima, $slot);

        $this->ubah($booking, ['status' => 'dibatalkan'])->assertStatus(409);
        $this->assertSame(1, $slot->fresh()->used_units);
    }

    // ---- event ----

    public function test_event_dipancarkan_setelah_perubahan_status(): void
    {
        Event::fake([BookingStatusChanged::class]);
        $admin = $this->sebagai('admin');
        $booking = $this->booking(BookingStatus::Dibooking);

        $this->ubah($booking, ['status' => 'diterima'])->assertOk();

        Event::assertDispatched(BookingStatusChanged::class, fn ($e) => $e->booking->id === $booking->id
            && $e->from === BookingStatus::Dibooking
            && $e->booking->status === BookingStatus::Diterima
            && $e->actor->id === $admin->id);
    }

    public function test_event_tidak_dipancarkan_saat_transisi_ditolak(): void
    {
        Event::fake([BookingStatusChanged::class]);
        $this->sebagai('admin');

        $this->ubah($this->booking(BookingStatus::Dibooking), ['status' => 'selesai'])->assertStatus(409);

        Event::assertNotDispatched(BookingStatusChanged::class);
    }

    // ---- hasil terlihat di endpoint lain ----

    public function test_pelanggan_melihat_status_terbaru_dan_riwayat_di_e12_tanpa_data_pelanggan_lain(): void
    {
        $booking = $this->booking(BookingStatus::Dikerjakan);
        $this->sebagai('mekanik');
        $this->ubah($booking, ['status' => 'selesai'])->assertOk();

        Sanctum::actingAs($booking->customer);
        $this->getJson('/api/v1/bookings/me')->assertOk()
            ->assertJsonPath('data.0.status', 'selesai')
            ->assertJsonMissingPath('data.0.customer');
    }

    public function test_mekanik_tetap_melihat_booking_selesai_pada_tanggalnya_di_e13(): void
    {
        $booking = $this->booking(BookingStatus::Dikerjakan);
        $mekanik = $this->sebagai('mekanik');
        $this->ubah($booking, ['status' => 'selesai'])->assertOk();

        $this->getJson('/api/v1/bookings?date='.today()->toDateString())->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.status', 'selesai');
        $this->assertNotNull($mekanik);
    }
}
