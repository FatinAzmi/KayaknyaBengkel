<?php

namespace Tests\Feature\Booking;

use App\Models\User;
use App\Modules\Booking\Enums\BookingStatus;
use App\Modules\Booking\Models\Booking;
use App\Modules\Catalog\Models\ServiceType;
use App\Modules\Slot\Models\Slot;
use App\Modules\Vehicle\Models\Vehicle;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class BookingApiTest extends TestCase
{
    use RefreshDatabase;

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    // ---- pembantu ----

    private int $urut = 0;

    /** Slot pada tanggal yang selalu berbeda, supaya UNIQUE (slot_date, start_time) tidak bentrok. */
    private function slotBaru(): Slot
    {
        return $this->slot(today()->addDays(30 + $this->urut++)->toDateString());
    }

    private function besok(): string
    {
        return today()->addDay()->toDateString();
    }

    private function slot(?string $date = null, string $start = '08:00', int $capacity = 4, int $used = 0): Slot
    {
        return Slot::factory()->create([
            'slot_date' => $date ?? $this->besok(),
            'start_time' => $start.':00',
            'end_time' => Carbon::createFromFormat('H:i', $start)->addHours(2)->format('H:i:s'),
            'capacity_units' => $capacity,
            'used_units' => $used,
        ]);
    }

    private function pelanggan(): User
    {
        $user = User::factory()->create();
        Sanctum::actingAs($user);

        return $user;
    }

    private function login(string $peran): User
    {
        $user = $peran === 'admin' ? User::factory()->admin()->create() : User::factory()->mekanik()->create();
        Sanctum::actingAs($user);

        return $user;
    }

    private function payload(User $user, ?Slot $slot = null, ?ServiceType $service = null, array $override = []): array
    {
        return array_merge([
            'vehicle_id' => Vehicle::factory()->create(['user_id' => $user->id])->id,
            'service_id' => ($service ?? ServiceType::factory()->create())->id,
            'slot_id' => ($slot ?? $this->slotBaru())->id,
            'customer_note' => 'Motor bunyi kasar saat start',
        ], $override);
    }

    /** Membuat booking langsung lewat factory (tanpa mengubah kuota slot). */
    private function booking(User $user, BookingStatus $status = BookingStatus::Dibooking, ?Slot $slot = null, ?ServiceType $service = null): Booking
    {
        return Booking::factory()->create([
            'user_id' => $user->id,
            'vehicle_id' => Vehicle::factory()->create(['user_id' => $user->id])->id,
            'service_type_id' => ($service ?? ServiceType::factory()->create())->id,
            'slot_id' => ($slot ?? $this->slotBaru())->id,
            'status' => $status,
        ]);
    }

    // ---- E11 buat booking ----

    public function test_pelanggan_membuat_booking_dan_kuota_slot_berkurang(): void
    {
        $user = $this->pelanggan();
        $slot = $this->slot(start: '10:00', capacity: 4, used: 1);
        $service = ServiceType::factory()->create(['slot_units' => 2, 'name' => 'Ganti Oli']);
        $payload = $this->payload($user, $slot, $service);

        $kode = 'BK-'.today()->addDay()->format('Ymd').'-001';

        $this->postJson('/api/v1/bookings', $payload)
            ->assertCreated()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.code', $kode)
            ->assertJsonPath('data.status', 'dibooking')
            ->assertJsonPath('data.status_label', 'Dibooking')
            ->assertJsonPath('data.service.name', 'Ganti Oli')
            ->assertJsonPath('data.slot.start_time', '10:00:00')
            ->assertJsonPath('data.customer_note', 'Motor bunyi kasar saat start')
            ->assertJsonStructure(['data' => [
                'id', 'code', 'status', 'vehicle' => ['id', 'plate_number', 'brand_model'],
                'service' => ['id', 'name'], 'slot' => ['id', 'slot_date', 'start_time', 'end_time'],
            ]])
            ->assertJsonMissingPath('data.customer');

        $this->assertDatabaseHas('bookings', ['code' => $kode, 'user_id' => $user->id, 'status' => 'dibooking']);
        $this->assertDatabaseHas('slots', ['id' => $slot->id, 'used_units' => 3]);
        $this->assertDatabaseHas('booking_status_logs', [
            'booking_id' => Booking::firstWhere('code', $kode)->id,
            'status' => 'dibooking',
            'changed_by' => $user->id,
        ]);
    }

    public function test_kode_booking_berurutan_per_tanggal_slot(): void
    {
        $a = $this->pelanggan();
        $slotPagi = $this->slot(start: '08:00');
        $slotSiang = $this->slot(start: '13:00');
        $ymd = today()->addDay()->format('Ymd');

        $this->postJson('/api/v1/bookings', $this->payload($a, $slotPagi))
            ->assertCreated()->assertJsonPath('data.code', "BK-{$ymd}-001");

        $b = $this->pelanggan();
        $this->postJson('/api/v1/bookings', $this->payload($b, $slotSiang))
            ->assertCreated()->assertJsonPath('data.code', "BK-{$ymd}-002");

        // Tanggal slot lain memulai nomor urut dari awal.
        $lusa = today()->addDays(2);
        $this->postJson('/api/v1/bookings', $this->payload($b, $this->slot($lusa->toDateString())))
            ->assertCreated()->assertJsonPath('data.code', 'BK-'.$lusa->format('Ymd').'-001');
    }

    public function test_slot_penuh_menghasilkan_409_tanpa_membuat_booking(): void
    {
        $user = $this->pelanggan();
        $slot = $this->slot(capacity: 4, used: 4);

        $this->postJson('/api/v1/bookings', $this->payload($user, $slot))
            ->assertStatus(409)
            ->assertJsonPath('success', false)
            ->assertJsonPath('error.code', 'SLOT_FULL')
            ->assertJsonPath('error.message', 'Slot sudah penuh, silakan pilih slot lain');

        $this->assertDatabaseCount('bookings', 0);
        $this->assertDatabaseHas('slots', ['id' => $slot->id, 'used_units' => 4]);
    }

    public function test_pemesan_kedua_pada_kuota_terakhir_menerima_409(): void
    {
        $slot = $this->slot(capacity: 2, used: 0);
        $service = ServiceType::factory()->create(['slot_units' => 2]);

        $pertama = $this->pelanggan();
        $this->postJson('/api/v1/bookings', $this->payload($pertama, $slot, $service))->assertCreated();

        $kedua = $this->pelanggan();
        $this->postJson('/api/v1/bookings', $this->payload($kedua, $slot, $service))
            ->assertStatus(409)
            ->assertJsonPath('error.code', 'SLOT_FULL');

        $this->assertDatabaseCount('bookings', 1);
        $this->assertDatabaseHas('slots', ['id' => $slot->id, 'used_units' => 2]);
    }

    public function test_servis_yang_butuh_unit_lebih_besar_dari_sisa_kuota_ditolak(): void
    {
        $user = $this->pelanggan();
        $slot = $this->slot(capacity: 4, used: 3); // sisa 1
        $service = ServiceType::factory()->create(['slot_units' => 2]);

        $this->postJson('/api/v1/bookings', $this->payload($user, $slot, $service))
            ->assertStatus(409)
            ->assertJsonPath('error.code', 'SLOT_FULL');
    }

    public function test_maksimum_tiga_booking_aktif_per_pelanggan(): void
    {
        $user = $this->pelanggan();
        foreach ([BookingStatus::Dibooking, BookingStatus::Diterima, BookingStatus::Dikerjakan] as $status) {
            $this->booking($user, $status);
        }

        $this->postJson('/api/v1/bookings', $this->payload($user))
            ->assertStatus(409)
            ->assertJsonPath('error.code', 'BOOKING_LIMIT_REACHED');

        $this->assertDatabaseCount('bookings', 3);
    }

    public function test_booking_selesai_diambil_dan_dibatalkan_tidak_dihitung_aktif(): void
    {
        $user = $this->pelanggan();
        foreach ([BookingStatus::Selesai, BookingStatus::Diambil, BookingStatus::Dibatalkan] as $status) {
            $this->booking($user, $status);
        }

        $this->postJson('/api/v1/bookings', $this->payload($user))->assertCreated();
    }

    public function test_kendaraan_milik_orang_lain_atau_nonaktif_dijawab_tidak_ditemukan(): void
    {
        $user = $this->pelanggan();
        $milikLain = Vehicle::factory()->create();
        $nonaktif = Vehicle::factory()->inactive()->create(['user_id' => $user->id]);

        foreach ([$milikLain, $nonaktif] as $vehicle) {
            $this->postJson('/api/v1/bookings', $this->payload($user, null, null, ['vehicle_id' => $vehicle->id]))
                ->assertUnprocessable()
                ->assertJsonPath('error.code', 'VALIDATION_FAILED')
                ->assertJsonPath('error.details.vehicle_id.0', 'Kendaraan tidak ditemukan.');
        }

        $this->assertDatabaseCount('bookings', 0);
    }

    public function test_buat_booking_data_kosong_atau_tidak_valid_menghasilkan_422(): void
    {
        $user = $this->pelanggan();

        $this->postJson('/api/v1/bookings', [])
            ->assertUnprocessable()
            ->assertJsonStructure(['error' => ['details' => ['vehicle_id', 'service_id', 'slot_id']]]);

        $nonaktif = ServiceType::factory()->inactive()->create();
        $this->postJson('/api/v1/bookings', $this->payload($user, null, $nonaktif, ['slot_id' => 99999]))
            ->assertUnprocessable()
            ->assertJsonStructure(['error' => ['details' => ['service_id', 'slot_id']]]);

        $this->postJson('/api/v1/bookings', $this->payload($user, null, null, ['customer_note' => str_repeat('a', 501)]))
            ->assertUnprocessable()
            ->assertJsonStructure(['error' => ['details' => ['customer_note']]]);
    }

    public function test_slot_yang_jamnya_sudah_lewat_ditolak(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-12-10 10:30:00'));
        $user = $this->pelanggan();
        $lewat = $this->slot('2026-12-10', '08:00');
        $depan = $this->slot('2026-12-10', '13:00');

        $this->postJson('/api/v1/bookings', $this->payload($user, $lewat))
            ->assertUnprocessable()
            ->assertJsonStructure(['error' => ['details' => ['slot_id']]]);

        $this->assertDatabaseHas('slots', ['id' => $lewat->id, 'used_units' => 0]);

        $this->postJson('/api/v1/bookings', $this->payload($user, $depan))->assertCreated();
    }

    public function test_status_mekanik_pemilik_dan_kode_tidak_bisa_diisi_dari_request(): void
    {
        $user = $this->pelanggan();
        $lain = User::factory()->create();
        $mekanik = User::factory()->mekanik()->create();

        $this->postJson('/api/v1/bookings', $this->payload($user, null, null, [
            'status' => 'selesai',
            'mechanic_id' => $mekanik->id,
            'user_id' => $lain->id,
            'code' => 'BK-PALSU',
            'cancel_reason' => 'x',
        ]))->assertCreated()
            ->assertJsonPath('data.status', 'dibooking')
            ->assertJsonPath('data.mechanic', null);

        $booking = Booking::first();
        $this->assertSame($user->id, $booking->user_id);
        $this->assertNull($booking->mechanic_id);
        $this->assertNull($booking->cancel_reason);
        $this->assertNotSame('BK-PALSU', $booking->code);
    }

    public function test_hanya_pelanggan_yang_boleh_membuat_booking(): void
    {
        $this->postJson('/api/v1/bookings', [])->assertUnauthorized();

        foreach (['admin', 'mekanik'] as $peran) {
            $this->login($peran);
            $this->postJson('/api/v1/bookings', [])->assertForbidden();
        }

        $this->assertDatabaseCount('bookings', 0);
    }

    // ---- E12 booking saya ----

    public function test_booking_saya_hanya_milik_sendiri_terbaru_dulu(): void
    {
        $saya = $this->pelanggan();
        $pertama = $this->booking($saya, BookingStatus::Selesai);
        $kedua = $this->booking($saya, BookingStatus::Dibooking);
        $this->booking(User::factory()->create()); // milik orang lain

        $this->getJson('/api/v1/bookings/me')
            ->assertOk()
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('meta.total', 2)
            ->assertJsonPath('data.0.id', $kedua->id)
            ->assertJsonPath('data.1.id', $pertama->id)
            ->assertJsonStructure(['data' => [['id', 'code', 'status', 'vehicle', 'service', 'slot']]])
            ->assertJsonMissingPath('data.0.customer');

        $this->getJson('/api/v1/bookings/me?status=selesai')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $pertama->id);
    }

    public function test_booking_saya_menolak_status_tidak_dikenal(): void
    {
        $this->pelanggan();

        $this->getJson('/api/v1/bookings/me?status=entah')
            ->assertUnprocessable()
            ->assertJsonStructure(['error' => ['details' => ['status']]]);
    }

    public function test_booking_saya_hanya_untuk_pelanggan(): void
    {
        $this->getJson('/api/v1/bookings/me')->assertUnauthorized();

        foreach (['admin', 'mekanik'] as $peran) {
            $this->login($peran);
            $this->getJson('/api/v1/bookings/me')->assertForbidden();
        }
    }

    // ---- E13 daftar booking per tanggal ----

    public function test_admin_melihat_booking_per_tanggal_terurut_jam_dengan_data_pelanggan(): void
    {
        $siang = $this->slot(start: '13:00');
        $pagi = $this->slot(start: '08:00');
        $lain = $this->slot(today()->addDays(3)->toDateString(), '08:00');

        $budi = User::factory()->create(['name' => 'Budi', 'phone' => '081234567890']);
        $b1 = $this->booking($budi, BookingStatus::Dibooking, $siang);
        $b2 = $this->booking(User::factory()->create(), BookingStatus::Selesai, $pagi);
        $this->booking(User::factory()->create(), BookingStatus::Dibooking, $lain);

        $this->login('admin');

        $this->getJson('/api/v1/bookings?date='.$this->besok())
            ->assertOk()
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('meta.total', 2)
            ->assertJsonPath('data.0.id', $b2->id)
            ->assertJsonPath('data.1.id', $b1->id)
            ->assertJsonPath('data.1.customer.name', 'Budi')
            ->assertJsonPath('data.1.customer.phone', '081234567890');

        $this->getJson('/api/v1/bookings?date='.$this->besok().'&status=dibooking')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $b1->id);
    }

    public function test_mekanik_melihat_semua_status_pada_tanggal_itu_tanpa_nomor_hp(): void
    {
        $slot = $this->slot();
        $pelanggan = User::factory()->create(['name' => 'Sari']);
        $dibooking = $this->booking($pelanggan, BookingStatus::Dibooking, $slot);
        $diterima = $this->booking($pelanggan, BookingStatus::Diterima, $slot);
        $dikerjakan = $this->booking($pelanggan, BookingStatus::Dikerjakan, $slot);
        $selesai = $this->booking($pelanggan, BookingStatus::Selesai, $slot);

        $this->login('mekanik');

        $response = $this->getJson('/api/v1/bookings?date='.$this->besok())
            ->assertOk()
            ->assertJsonCount(4, 'data')
            ->assertJsonPath('data.0.id', $dibooking->id)
            ->assertJsonPath('data.1.id', $diterima->id)
            ->assertJsonPath('data.2.id', $dikerjakan->id)
            ->assertJsonPath('data.3.id', $selesai->id)
            ->assertJsonPath('data.0.customer.name', 'Sari')
            ->assertJsonMissingPath('data.0.customer.phone');
    }

    public function test_daftar_booking_per_tanggal_wajib_tanggal_dan_hanya_untuk_staf(): void
    {
        $this->getJson('/api/v1/bookings?date='.$this->besok())->assertUnauthorized();

        $this->pelanggan();
        $this->getJson('/api/v1/bookings?date='.$this->besok())->assertForbidden();

        $this->login('admin');
        $this->getJson('/api/v1/bookings')
            ->assertUnprocessable()
            ->assertJsonStructure(['error' => ['details' => ['date']]]);
    }

    // ---- E14 pembatalan ----

    public function test_pelanggan_membatalkan_booking_dan_kuota_dikembalikan(): void
    {
        $user = $this->pelanggan();
        $slot = $this->slot(capacity: 4, used: 2);
        $service = ServiceType::factory()->create(['slot_units' => 2]);
        $booking = $this->booking($user, BookingStatus::Dibooking, $slot, $service);

        $this->patchJson("/api/v1/bookings/{$booking->id}/cancel", ['cancel_reason' => 'Ada keperluan lain'])
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.status', 'dibatalkan')
            ->assertJsonPath('data.cancel_reason', 'Ada keperluan lain');

        $this->assertDatabaseHas('bookings', ['id' => $booking->id, 'status' => 'dibatalkan']);
        $this->assertDatabaseHas('slots', ['id' => $slot->id, 'used_units' => 0]);
        $this->assertDatabaseHas('booking_status_logs', [
            'booking_id' => $booking->id,
            'status' => 'dibatalkan',
            'changed_by' => $user->id,
            'note' => 'Ada keperluan lain',
        ]);
    }

    public function test_pelanggan_tidak_bisa_membatalkan_dalam_dua_jam_sebelum_jadwal(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-12-10 08:00:00'));
        $user = $this->pelanggan();

        // Tepat 2 jam: belum "lebih dari 2 jam", ditolak.
        $tepat = $this->slot('2026-12-10', '10:00', used: 1);
        $b1 = $this->booking($user, BookingStatus::Dibooking, $tepat);
        // 1,5 jam lagi.
        $dekat = $this->slot('2026-12-10', '09:30', used: 1);
        $b2 = $this->booking($user, BookingStatus::Dibooking, $dekat);

        foreach ([$b1, $b2] as $booking) {
            $this->patchJson("/api/v1/bookings/{$booking->id}/cancel")
                ->assertStatus(409)
                ->assertJsonPath('error.code', 'CANCEL_WINDOW_PASSED');

            $this->assertDatabaseHas('bookings', ['id' => $booking->id, 'status' => 'dibooking']);
        }

        $this->assertDatabaseHas('slots', ['id' => $tepat->id, 'used_units' => 1]);

        // 2,5 jam lagi: boleh.
        $aman = $this->slot('2026-12-10', '10:30', used: 1);
        $b3 = $this->booking($user, BookingStatus::Dibooking, $aman);
        $this->patchJson("/api/v1/bookings/{$b3->id}/cancel")->assertOk();
    }

    public function test_admin_boleh_membatalkan_walau_dalam_dua_jam(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-12-10 09:00:00'));
        $pemilik = User::factory()->create();
        $slot = $this->slot('2026-12-10', '10:00', used: 1);
        $booking = $this->booking($pemilik, BookingStatus::Dibooking, $slot);
        $admin = $this->login('admin');

        $this->patchJson("/api/v1/bookings/{$booking->id}/cancel", ['cancel_reason' => 'Pelanggan tidak datang'])
            ->assertOk()
            ->assertJsonPath('data.status', 'dibatalkan');

        $this->assertDatabaseHas('booking_status_logs', [
            'booking_id' => $booking->id,
            'status' => 'dibatalkan',
            'changed_by' => $admin->id,
        ]);
        $this->assertDatabaseHas('slots', ['id' => $slot->id, 'used_units' => 0]);
    }

    public function test_hanya_booking_berstatus_dibooking_yang_bisa_dibatalkan(): void
    {
        $user = $this->pelanggan();
        $slot = $this->slot(used: 1);

        foreach ([BookingStatus::Diterima, BookingStatus::Dikerjakan, BookingStatus::Selesai, BookingStatus::Dibatalkan] as $status) {
            $booking = $this->booking($user, $status, $slot);

            $this->patchJson("/api/v1/bookings/{$booking->id}/cancel")
                ->assertStatus(409)
                ->assertJsonPath('error.code', 'INVALID_STATUS_TRANSITION');

            $this->assertDatabaseHas('bookings', ['id' => $booking->id, 'status' => $status->value]);
        }

        $this->assertDatabaseHas('slots', ['id' => $slot->id, 'used_units' => 1]);
    }

    public function test_pembatalan_ganda_tidak_mengembalikan_kuota_dua_kali(): void
    {
        $user = $this->pelanggan();
        $slot = $this->slot(capacity: 4, used: 3);
        $booking = $this->booking($user, BookingStatus::Dibooking, $slot);

        $this->patchJson("/api/v1/bookings/{$booking->id}/cancel")->assertOk();
        $this->patchJson("/api/v1/bookings/{$booking->id}/cancel")->assertStatus(409);

        $this->assertDatabaseHas('slots', ['id' => $slot->id, 'used_units' => 2]);
    }

    public function test_pembatalan_booking_orang_lain_ditolak_403(): void
    {
        $this->pelanggan();
        $milikLain = $this->booking(User::factory()->create(), BookingStatus::Dibooking, $this->slot(used: 1));

        $this->patchJson("/api/v1/bookings/{$milikLain->id}/cancel")
            ->assertForbidden()
            ->assertJsonPath('error.code', 'FORBIDDEN');

        $this->assertDatabaseHas('bookings', ['id' => $milikLain->id, 'status' => 'dibooking']);
    }

    public function test_pembatalan_tanpa_hak_akses_atau_tidak_ada(): void
    {
        $booking = $this->booking(User::factory()->create());

        $this->patchJson("/api/v1/bookings/{$booking->id}/cancel")->assertUnauthorized();

        $this->login('mekanik');
        $this->patchJson("/api/v1/bookings/{$booking->id}/cancel")->assertForbidden();

        $this->login('admin');
        $this->patchJson('/api/v1/bookings/99999/cancel')
            ->assertNotFound()
            ->assertJsonPath('error.code', 'NOT_FOUND');
        $this->patchJson('/api/v1/bookings/abc/cancel')->assertNotFound();
    }

    public function test_alasan_pembatalan_dibatasi_255_karakter(): void
    {
        $user = $this->pelanggan();
        $booking = $this->booking($user);

        $this->patchJson("/api/v1/bookings/{$booking->id}/cancel", ['cancel_reason' => str_repeat('a', 256)])
            ->assertUnprocessable()
            ->assertJsonStructure(['error' => ['details' => ['cancel_reason']]]);
    }
}
