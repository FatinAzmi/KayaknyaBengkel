<?php

namespace Tests\Feature\Vehicle;

use App\Models\User;
use App\Modules\Vehicle\Models\Vehicle;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class VehicleApiTest extends TestCase
{
    use RefreshDatabase;

    private function payload(array $override = []): array
    {
        return array_merge([
            'plate_number' => 'B 1234 XYZ',
            'type' => 'motor',
            'brand_model' => 'Honda Beat',
            'year' => 2021,
            'current_km' => 15000,
        ], $override);
    }

    private function pelanggan(): User
    {
        $user = User::factory()->create();
        Sanctum::actingAs($user);

        return $user;
    }

    // ---- E04 daftar kendaraan ----

    public function test_daftar_hanya_memuat_kendaraan_aktif_milik_sendiri(): void
    {
        $saya = $this->pelanggan();
        Vehicle::factory()->count(2)->create(['user_id' => $saya->id]);
        Vehicle::factory()->inactive()->create(['user_id' => $saya->id]);
        Vehicle::factory()->create(); // milik pelanggan lain

        $this->getJson('/api/v1/vehicles')
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('meta.total', 2)
            ->assertJsonStructure([
                'data' => [['id', 'plate_number', 'type', 'brand_model', 'year', 'current_km']],
                'meta' => ['current_page', 'per_page', 'total', 'last_page'],
            ])
            ->assertJsonMissingPath('data.0.user_id')
            ->assertJsonMissingPath('data.0.is_active');
    }

    public function test_per_page_dibatasi_maksimum_100(): void
    {
        $this->pelanggan();

        $this->getJson('/api/v1/vehicles?per_page=1000')
            ->assertOk()
            ->assertJsonPath('meta.per_page', 100);
    }

    public function test_daftar_tanpa_login_menghasilkan_401(): void
    {
        $this->getJson('/api/v1/vehicles')
            ->assertUnauthorized()
            ->assertJsonPath('error.code', 'UNAUTHENTICATED');
    }

    public function test_admin_dan_mekanik_ditolak_di_endpoint_kendaraan(): void
    {
        foreach ([User::factory()->admin()->create(), User::factory()->mekanik()->create()] as $user) {
            Sanctum::actingAs($user);

            $this->getJson('/api/v1/vehicles')->assertForbidden();
            $this->postJson('/api/v1/vehicles', $this->payload())->assertForbidden();
        }

        $this->assertDatabaseCount('vehicles', 0);
    }

    // ---- E05 tambah kendaraan ----

    public function test_tambah_kendaraan_berhasil_dan_nomor_polisi_diseragamkan(): void
    {
        $saya = $this->pelanggan();

        $this->postJson('/api/v1/vehicles', $this->payload(['plate_number' => 'b1234xyz']))
            ->assertCreated()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.plate_number', 'B 1234 XYZ')
            ->assertJsonPath('data.type', 'motor');

        $this->assertDatabaseHas('vehicles', [
            'user_id' => $saya->id,
            'plate_number' => 'B 1234 XYZ',
            'is_active' => true,
        ]);
    }

    public function test_pemilik_dan_status_aktif_tidak_bisa_diisi_dari_request(): void
    {
        $saya = $this->pelanggan();
        $lain = User::factory()->create();

        $this->postJson('/api/v1/vehicles', $this->payload(['user_id' => $lain->id, 'is_active' => false]))
            ->assertCreated();

        $this->assertDatabaseHas('vehicles', [
            'plate_number' => 'B 1234 XYZ',
            'user_id' => $saya->id,
            'is_active' => true,
        ]);
    }

    public function test_tambah_kendaraan_data_kosong_menghasilkan_422(): void
    {
        $this->pelanggan();

        $this->postJson('/api/v1/vehicles', [])
            ->assertUnprocessable()
            ->assertJsonPath('error.code', 'VALIDATION_FAILED')
            ->assertJsonStructure(['error' => ['details' => [
                'plate_number', 'type', 'brand_model', 'year', 'current_km',
            ]]]);
    }

    public function test_tambah_kendaraan_menolak_data_tidak_valid(): void
    {
        $this->pelanggan();

        $this->postJson('/api/v1/vehicles', $this->payload([
            'plate_number' => '1234 B',
            'type' => 'pesawat',
            'year' => 1900,
            'current_km' => -5,
        ]))
            ->assertUnprocessable()
            ->assertJsonStructure(['error' => ['details' => ['plate_number', 'type', 'year', 'current_km']]]);
    }

    public function test_nomor_polisi_ganda_ditolak_walau_penulisan_berbeda(): void
    {
        $this->pelanggan();
        Vehicle::factory()->create(['plate_number' => 'B 1234 XYZ']);

        $this->postJson('/api/v1/vehicles', $this->payload(['plate_number' => 'b-1234-xyz']))
            ->assertUnprocessable()
            ->assertJsonStructure(['error' => ['details' => ['plate_number']]]);
    }

    // ---- E06 ubah kendaraan ----

    public function test_ubah_kendaraan_milik_sendiri_berhasil(): void
    {
        $saya = $this->pelanggan();
        $vehicle = Vehicle::factory()->create(['user_id' => $saya->id, 'plate_number' => 'B 1234 XYZ']);

        // Nomor polisi yang sama dengan miliknya sendiri tidak dianggap duplikat.
        $this->putJson("/api/v1/vehicles/{$vehicle->id}", $this->payload(['current_km' => 20000, 'brand_model' => 'Yamaha NMAX']))
            ->assertOk()
            ->assertJsonPath('data.current_km', 20000)
            ->assertJsonPath('data.brand_model', 'Yamaha NMAX');

        $this->assertDatabaseHas('vehicles', ['id' => $vehicle->id, 'current_km' => 20000, 'user_id' => $saya->id]);
    }

    public function test_ubah_kendaraan_tidak_bisa_memindahkan_pemilik(): void
    {
        $saya = $this->pelanggan();
        $lain = User::factory()->create();
        $vehicle = Vehicle::factory()->create(['user_id' => $saya->id]);

        $this->putJson("/api/v1/vehicles/{$vehicle->id}", $this->payload(['user_id' => $lain->id]))->assertOk();

        $this->assertDatabaseHas('vehicles', ['id' => $vehicle->id, 'user_id' => $saya->id]);
    }

    public function test_ubah_kendaraan_milik_orang_lain_menghasilkan_403_tanpa_mengubah_data(): void
    {
        $this->pelanggan();
        $milikLain = Vehicle::factory()->create(['brand_model' => 'Asli']);

        $this->putJson("/api/v1/vehicles/{$milikLain->id}", $this->payload(['brand_model' => 'Diubah']))
            ->assertForbidden()
            ->assertJsonPath('error.code', 'FORBIDDEN');

        $this->assertDatabaseHas('vehicles', ['id' => $milikLain->id, 'brand_model' => 'Asli']);
    }

    public function test_pemilik_lain_tidak_mendapat_pesan_validasi_sebelum_otorisasi(): void
    {
        $this->pelanggan();
        $milikLain = Vehicle::factory()->create();

        // Data tidak valid, tetapi otorisasi lebih dulu: harus 403, bukan 422.
        $this->putJson("/api/v1/vehicles/{$milikLain->id}", [])->assertForbidden();
    }

    public function test_ubah_kendaraan_nonaktif_ditolak(): void
    {
        $saya = $this->pelanggan();
        $vehicle = Vehicle::factory()->inactive()->create(['user_id' => $saya->id]);

        $this->putJson("/api/v1/vehicles/{$vehicle->id}", $this->payload())->assertForbidden();
    }

    public function test_ubah_kendaraan_tidak_ada_menghasilkan_404(): void
    {
        $this->pelanggan();

        $this->putJson('/api/v1/vehicles/99999', $this->payload())
            ->assertNotFound()
            ->assertJsonPath('error.code', 'NOT_FOUND');

        $this->putJson('/api/v1/vehicles/abc', $this->payload())->assertNotFound();
    }

    public function test_ubah_kendaraan_menolak_nomor_polisi_milik_kendaraan_lain(): void
    {
        $saya = $this->pelanggan();
        Vehicle::factory()->create(['plate_number' => 'D 5678 AB']);
        $vehicle = Vehicle::factory()->create(['user_id' => $saya->id]);

        $this->putJson("/api/v1/vehicles/{$vehicle->id}", $this->payload(['plate_number' => 'D 5678 AB']))
            ->assertUnprocessable()
            ->assertJsonStructure(['error' => ['details' => ['plate_number']]]);
    }
}
