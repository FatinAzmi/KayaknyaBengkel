<?php

namespace Tests\Feature\Slot;

use App\Models\User;
use App\Modules\Catalog\Models\ServiceType;
use App\Modules\Slot\Models\Slot;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class SlotFrontendFormatTest extends TestCase
{
    use RefreshDatabase;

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

    public function test_jam_di_respons_berformat_hh_mm_ss(): void
    {
        $this->slot($this->besok(), '08:00');
        Sanctum::actingAs(User::factory()->create());

        $this->getJson('/api/v1/slots?date='.$this->besok())
            ->assertOk()
            ->assertJsonPath('data.0.start_time', '08:00:00')
            ->assertJsonPath('data.0.end_time', '10:00:00');
    }

    public function test_service_id_opsional_untuk_pelanggan_hanya_slot_yang_masih_punya_sisa(): void
    {
        $this->slot($this->besok(), '08:00', capacity: 4, used: 4); // penuh
        $this->slot($this->besok(), '10:00', capacity: 4, used: 3);
        $this->slot($this->besok(), '13:00', capacity: 0, used: 0); // kapasitas nol
        Sanctum::actingAs(User::factory()->create());

        $this->getJson('/api/v1/slots?date='.$this->besok())
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.start_time', '10:00:00')
            ->assertJsonMissingPath('data.0.capacity_units');
    }

    public function test_admin_tanpa_service_id_melihat_semua_slot_tanggal_itu_dengan_kapasitas(): void
    {
        $this->slot($this->besok(), '08:00', capacity: 4, used: 4);
        $this->slot($this->besok(), '10:00', capacity: 0, used: 0);
        $this->slot(today()->addDays(2)->toDateString(), '08:00');
        Sanctum::actingAs(User::factory()->admin()->create());

        $this->getJson('/api/v1/slots?date='.$this->besok())
            ->assertOk()
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('data.0.capacity_units', 4)
            ->assertJsonPath('data.0.used_units', 4)
            ->assertJsonPath('data.0.remaining_units', 0)
            ->assertJsonStructure(['data' => [['id', 'slot_date', 'start_time', 'end_time', 'remaining_units', 'capacity_units', 'used_units']]]);
    }

    public function test_admin_melihat_slot_yang_sudah_lewat_pelanggan_tidak(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-12-10 15:00:00', 'Asia/Jakarta'));
        $this->slot('2026-12-10', '08:00');

        Sanctum::actingAs(User::factory()->admin()->create());
        $this->getJson('/api/v1/slots?date=2026-12-10')->assertOk()->assertJsonCount(1, 'data');

        Sanctum::actingAs(User::factory()->create());
        $this->getJson('/api/v1/slots?date=2026-12-10')->assertOk()->assertJsonCount(0, 'data');

        Carbon::setTestNow();
    }

    public function test_service_id_tetap_menyaring_bila_diberikan_dan_tidak_valid_ditolak(): void
    {
        $this->slot($this->besok(), '08:00', capacity: 4, used: 3);
        $dua = ServiceType::factory()->create(['slot_units' => 2]);
        Sanctum::actingAs(User::factory()->admin()->create());

        $this->getJson("/api/v1/slots?date={$this->besok()}&service_id={$dua->id}")->assertOk()->assertJsonCount(0, 'data');
        $this->getJson("/api/v1/slots?date={$this->besok()}&service_id=99999")->assertStatus(422);
    }

    public function test_admin_membuat_slot_dengan_jam_hh_mm_ss(): void
    {
        Sanctum::actingAs(User::factory()->admin()->create());

        $this->postJson('/api/v1/slots', [
            'slot_date' => $this->besok(),
            'start_time' => '09:00:00',
            'end_time' => '11:00:00',
            'capacity_units' => 3,
        ])->assertCreated()
            ->assertJsonPath('data.start_time', '09:00:00')
            ->assertJsonPath('data.end_time', '11:00:00');

        $this->assertDatabaseHas('slots', ['slot_date' => $this->besok(), 'start_time' => '09:00:00', 'end_time' => '11:00:00']);
    }

    public function test_bentuk_hh_mm_dan_hh_mm_ss_dianggap_jam_yang_sama(): void
    {
        $this->slot($this->besok(), '09:00');
        Sanctum::actingAs(User::factory()->admin()->create());

        foreach (['09:00', '09:00:00'] as $jam) {
            $this->postJson('/api/v1/slots', [
                'slot_date' => $this->besok(), 'start_time' => $jam, 'end_time' => '11:00', 'capacity_units' => 3,
            ])->assertStatus(422)->assertJsonStructure(['errors' => ['start_time']]);
        }

        $this->assertDatabaseCount('slots', 1);
    }

    public function test_jam_tidak_valid_ditolak(): void
    {
        Sanctum::actingAs(User::factory()->admin()->create());

        foreach (['25:00', '9:00', '09:00:30', '09.00', 'pagi'] as $jam) {
            $this->postJson('/api/v1/slots', [
                'slot_date' => $this->besok(), 'start_time' => $jam, 'end_time' => '23:00', 'capacity_units' => 3,
            ])->assertStatus(422)->assertJsonStructure(['errors' => ['start_time']]);
        }

        $this->assertDatabaseCount('slots', 0);
    }
}
