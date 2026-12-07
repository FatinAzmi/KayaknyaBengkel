<?php

namespace Tests\Feature\Slot;

use App\Models\User;
use App\Modules\Catalog\Models\ServiceType;
use App\Modules\Slot\Models\Slot;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class SlotApiTest extends TestCase
{
    use RefreshDatabase;

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function besok(): string
    {
        return today()->addDay()->toDateString();
    }

    private function slot(string $date, string $start, int $capacity = 4, int $used = 0): Slot
    {
        return Slot::factory()->create([
            'slot_date' => $date,
            'start_time' => $start.':00',
            'end_time' => Carbon::createFromFormat('H:i', $start)->addHours(2)->format('H:i:s'),
            'capacity_units' => $capacity,
            'used_units' => $used,
        ]);
    }

    private function login(string $peran = 'pelanggan'): User
    {
        $user = match ($peran) {
            'admin' => User::factory()->admin()->create(),
            'mekanik' => User::factory()->mekanik()->create(),
            default => User::factory()->create(),
        };
        Sanctum::actingAs($user);

        return $user;
    }

    private function createPayload(array $override = []): array
    {
        return array_merge([
            'slot_date' => $this->besok(),
            'start_time' => '08:00',
            'end_time' => '10:00',
            'capacity_units' => 4,
        ], $override);
    }

    // ---- E08 daftar slot tersedia ----

    public function test_pelanggan_hanya_melihat_slot_yang_masih_muat_untuk_servis_itu(): void
    {
        $besok = $this->besok();
        $this->slot($besok, '10:00', capacity: 4, used: 3); // sisa 1
        $this->slot($besok, '08:00', capacity: 4, used: 0); // sisa 4
        $this->slot($besok, '13:00', capacity: 4, used: 4); // penuh
        $this->slot(today()->addDays(2)->toDateString(), '08:00'); // tanggal lain

        $servis1 = ServiceType::factory()->create(['slot_units' => 1]);
        $servis2 = ServiceType::factory()->create(['slot_units' => 2]);
        $this->login();

        $this->getJson("/api/v1/slots?date={$besok}&service_id={$servis1->id}")
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('data.0.start_time', '08:00:00')
            ->assertJsonPath('data.0.end_time', '10:00:00')
            ->assertJsonPath('data.0.remaining_units', 4)
            ->assertJsonPath('data.1.start_time', '10:00:00')
            ->assertJsonPath('data.1.remaining_units', 1)
            ->assertJsonStructure([
                'data' => [['id', 'slot_date', 'start_time', 'end_time', 'remaining_units']],
                'meta' => ['current_page', 'per_page', 'total', 'last_page'],
            ])
            ->assertJsonMissingPath('data.0.capacity_units')
            ->assertJsonMissingPath('data.0.used_units');

        // Servis yang butuh 2 unit: slot dengan sisa 1 tidak ditampilkan.
        $this->getJson("/api/v1/slots?date={$besok}&service_id={$servis2->id}")
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.start_time', '08:00:00');
    }

    public function test_admin_melihat_kapasitas_dan_kuota_terpakai(): void
    {
        $besok = $this->besok();
        $this->slot($besok, '08:00', capacity: 5, used: 2);
        $servis = ServiceType::factory()->create();
        $this->login('admin');

        $this->getJson("/api/v1/slots?date={$besok}&service_id={$servis->id}")
            ->assertOk()
            ->assertJsonPath('data.0.capacity_units', 5)
            ->assertJsonPath('data.0.used_units', 2)
            ->assertJsonPath('data.0.remaining_units', 3);
    }

    public function test_slot_yang_jam_mulainya_sudah_lewat_tidak_ditampilkan(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-12-10 10:30:00'));
        $this->slot('2026-12-10', '08:00');
        $this->slot('2026-12-10', '10:00');
        $this->slot('2026-12-10', '13:00');
        $this->slot('2026-12-09', '13:00');
        $servis = ServiceType::factory()->create();
        $this->login();

        $this->getJson("/api/v1/slots?date=2026-12-10&service_id={$servis->id}")
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.start_time', '13:00:00');

        // Tanggal kemarin: tidak ada slot yang bisa dipesan.
        $this->getJson("/api/v1/slots?date=2026-12-09&service_id={$servis->id}")
            ->assertOk()
            ->assertJsonCount(0, 'data');
    }

    public function test_daftar_slot_menolak_parameter_tidak_valid(): void
    {
        $nonaktif = ServiceType::factory()->inactive()->create();
        $this->login();

        // service_id kini opsional; hanya tanggal yang wajib.
        $this->getJson('/api/v1/slots')
            ->assertUnprocessable()
            ->assertJsonPath('error.code', 'VALIDATION_FAILED')
            ->assertJsonStructure(['error' => ['details' => ['date']]])
            ->assertJsonMissingPath('error.details.service_id');

        $this->getJson("/api/v1/slots?date=12-11-2026&service_id={$nonaktif->id}")
            ->assertUnprocessable()
            ->assertJsonStructure(['error' => ['details' => ['date', 'service_id']]]);

        $this->getJson('/api/v1/slots?date=2026-02-30&service_id=1')
            ->assertUnprocessable()
            ->assertJsonStructure(['error' => ['details' => ['date']]]);
    }

    public function test_daftar_slot_tanpa_login_401_dan_mekanik_403(): void
    {
        $this->getJson('/api/v1/slots?date='.$this->besok().'&service_id=1')
            ->assertUnauthorized()
            ->assertJsonPath('error.code', 'UNAUTHENTICATED');

        $this->login('mekanik');

        $this->getJson('/api/v1/slots?date='.$this->besok().'&service_id=1')
            ->assertForbidden()
            ->assertJsonPath('error.code', 'FORBIDDEN');
    }

    // ---- E09 buat slot ----

    public function test_admin_membuat_slot(): void
    {
        $this->login('admin');

        $this->postJson('/api/v1/slots', $this->createPayload())
            ->assertCreated()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.start_time', '08:00:00')
            ->assertJsonPath('data.end_time', '10:00:00')
            ->assertJsonPath('data.capacity_units', 4)
            ->assertJsonPath('data.used_units', 0)
            ->assertJsonPath('data.remaining_units', 4);

        $this->assertDatabaseHas('slots', [
            'slot_date' => $this->besok(),
            'start_time' => '08:00:00',
            'end_time' => '10:00:00',
            'capacity_units' => 4,
            'used_units' => 0,
        ]);
    }

    public function test_kuota_terpakai_tidak_bisa_diisi_dari_request(): void
    {
        $this->login('admin');

        $this->postJson('/api/v1/slots', $this->createPayload(['used_units' => 3]))->assertCreated();

        $this->assertDatabaseHas('slots', ['start_time' => '08:00:00', 'used_units' => 0]);
    }

    public function test_pelanggan_dan_mekanik_ditolak_membuat_slot(): void
    {
        foreach (['pelanggan', 'mekanik'] as $peran) {
            $this->login($peran);
            $this->postJson('/api/v1/slots', $this->createPayload())->assertForbidden();
        }

        $this->assertDatabaseCount('slots', 0);
    }

    public function test_buat_slot_tanpa_login_menghasilkan_401(): void
    {
        $this->postJson('/api/v1/slots', $this->createPayload())->assertUnauthorized();
    }

    public function test_buat_slot_data_kosong_menghasilkan_422(): void
    {
        $this->login('admin');

        $this->postJson('/api/v1/slots', [])
            ->assertUnprocessable()
            ->assertJsonStructure(['error' => ['details' => ['slot_date', 'start_time', 'end_time', 'capacity_units']]]);
    }

    public function test_buat_slot_menolak_data_tidak_valid(): void
    {
        $this->login('admin');

        $this->postJson('/api/v1/slots', $this->createPayload(['end_time' => '07:00']))
            ->assertUnprocessable()
            ->assertJsonStructure(['error' => ['details' => ['end_time']]]);

        $this->postJson('/api/v1/slots', $this->createPayload(['slot_date' => today()->subDay()->toDateString()]))
            ->assertUnprocessable()
            ->assertJsonStructure(['error' => ['details' => ['slot_date']]]);

        $this->postJson('/api/v1/slots', $this->createPayload(['capacity_units' => 0]))
            ->assertUnprocessable()
            ->assertJsonStructure(['error' => ['details' => ['capacity_units']]]);

        $this->postJson('/api/v1/slots', $this->createPayload(['start_time' => '8 pagi']))
            ->assertUnprocessable()
            ->assertJsonStructure(['error' => ['details' => ['start_time']]]);

        $this->assertDatabaseCount('slots', 0);
    }

    public function test_slot_pada_tanggal_dan_jam_yang_sama_ditolak(): void
    {
        $this->slot($this->besok(), '08:00');
        $this->login('admin');

        $this->postJson('/api/v1/slots', $this->createPayload())
            ->assertUnprocessable()
            ->assertJsonStructure(['error' => ['details' => ['start_time']]]);

        $this->assertDatabaseCount('slots', 1);
    }

    // ---- E10 ubah kapasitas ----

    public function test_admin_mengubah_kapasitas_slot(): void
    {
        $slot = $this->slot($this->besok(), '08:00', capacity: 4, used: 1);
        $this->login('admin');

        $this->patchJson("/api/v1/slots/{$slot->id}", ['capacity_units' => 6])
            ->assertOk()
            ->assertJsonPath('data.capacity_units', 6)
            ->assertJsonPath('data.used_units', 1)
            ->assertJsonPath('data.remaining_units', 5);
    }

    public function test_kapasitas_tidak_boleh_kurang_dari_kuota_terpakai(): void
    {
        $slot = $this->slot($this->besok(), '08:00', capacity: 4, used: 3);
        $this->login('admin');

        $this->patchJson("/api/v1/slots/{$slot->id}", ['capacity_units' => 2])
            ->assertUnprocessable()
            ->assertJsonPath('error.code', 'VALIDATION_FAILED')
            ->assertJsonStructure(['error' => ['details' => ['capacity_units']]]);

        $this->assertDatabaseHas('slots', ['id' => $slot->id, 'capacity_units' => 4]);

        // Sama dengan kuota terpakai masih boleh (slot menjadi penuh).
        $this->patchJson("/api/v1/slots/{$slot->id}", ['capacity_units' => 3])
            ->assertOk()
            ->assertJsonPath('data.remaining_units', 0);
    }

    public function test_slot_yang_kapasitasnya_nol_tidak_lagi_ditampilkan_ke_pelanggan(): void
    {
        $slot = $this->slot($this->besok(), '08:00', capacity: 4, used: 0);
        $servis = ServiceType::factory()->create(['slot_units' => 1]);

        $this->login('admin');
        $this->patchJson("/api/v1/slots/{$slot->id}", ['capacity_units' => 0])
            ->assertOk()
            ->assertJsonPath('data.remaining_units', 0);

        $this->login();
        $this->getJson('/api/v1/slots?date='.$this->besok()."&service_id={$servis->id}")
            ->assertOk()
            ->assertJsonCount(0, 'data');
    }

    public function test_ubah_slot_hanya_menerima_kapasitas(): void
    {
        $slot = $this->slot($this->besok(), '08:00', capacity: 4, used: 1);
        $this->login('admin');

        $this->patchJson("/api/v1/slots/{$slot->id}", [
            'capacity_units' => 5,
            'used_units' => 0,
            'slot_date' => today()->addDays(9)->toDateString(),
            'start_time' => '15:00',
        ])->assertOk();

        $this->assertDatabaseHas('slots', [
            'id' => $slot->id,
            'capacity_units' => 5,
            'used_units' => 1,
            'slot_date' => $this->besok(),
            'start_time' => '08:00:00',
        ]);
    }

    public function test_ubah_slot_oleh_non_admin_dan_tanpa_login_ditolak(): void
    {
        $slot = $this->slot($this->besok(), '08:00');

        $this->patchJson("/api/v1/slots/{$slot->id}", ['capacity_units' => 9])->assertUnauthorized();

        foreach (['pelanggan', 'mekanik'] as $peran) {
            $this->login($peran);
            $this->patchJson("/api/v1/slots/{$slot->id}", ['capacity_units' => 9])->assertForbidden();
        }

        $this->assertDatabaseHas('slots', ['id' => $slot->id, 'capacity_units' => 4]);
    }

    public function test_ubah_slot_tidak_ada_menghasilkan_404(): void
    {
        $this->login('admin');

        $this->patchJson('/api/v1/slots/99999', ['capacity_units' => 4])
            ->assertNotFound()
            ->assertJsonPath('error.code', 'NOT_FOUND');

        $this->patchJson('/api/v1/slots/abc', ['capacity_units' => 4])->assertNotFound();
    }

    public function test_ubah_slot_data_tidak_valid_menghasilkan_422(): void
    {
        $slot = $this->slot($this->besok(), '08:00');
        $this->login('admin');

        $this->patchJson("/api/v1/slots/{$slot->id}", [])
            ->assertUnprocessable()
            ->assertJsonStructure(['error' => ['details' => ['capacity_units']]]);

        $this->patchJson("/api/v1/slots/{$slot->id}", ['capacity_units' => -1])
            ->assertUnprocessable();
    }
}
