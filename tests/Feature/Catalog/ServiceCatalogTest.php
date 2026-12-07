<?php

namespace Tests\Feature\Catalog;

use App\Models\User;
use App\Modules\Catalog\Models\ServiceType;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class ServiceCatalogTest extends TestCase
{
    use RefreshDatabase;

    public function test_katalog_hanya_memuat_jenis_servis_aktif_terurut_nama(): void
    {
        ServiceType::factory()->create(['name' => 'Tune Up']);
        ServiceType::factory()->create(['name' => 'Ganti Oli', 'slot_units' => 1, 'duration_minutes' => 30]);
        ServiceType::factory()->inactive()->create(['name' => 'Servis Lama']);

        Sanctum::actingAs(User::factory()->create());

        $this->getJson('/api/v1/services')
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('data.0.name', 'Ganti Oli')
            ->assertJsonPath('data.0.duration_minutes', 30)
            ->assertJsonPath('data.1.name', 'Tune Up')
            ->assertJsonStructure([
                'data' => [['id', 'name', 'slot_units', 'duration_minutes', 'interval_days', 'interval_km']],
                'meta' => ['current_page', 'per_page', 'total', 'last_page'],
            ])
            ->assertJsonMissingPath('data.0.is_active');
    }

    public function test_semua_peran_yang_login_boleh_melihat_katalog(): void
    {
        ServiceType::factory()->create();

        foreach ([User::factory()->create(), User::factory()->mekanik()->create(), User::factory()->admin()->create()] as $user) {
            Sanctum::actingAs($user);

            $this->getJson('/api/v1/services')->assertOk()->assertJsonCount(1, 'data');
        }
    }

    public function test_katalog_tanpa_login_menghasilkan_401(): void
    {
        $this->getJson('/api/v1/services')
            ->assertUnauthorized()
            ->assertJsonPath('error.code', 'UNAUTHENTICATED');
    }

    public function test_per_page_dibatasi_maksimum_100(): void
    {
        Sanctum::actingAs(User::factory()->create());

        $this->getJson('/api/v1/services?per_page=1000')->assertJsonPath('meta.per_page', 100);
    }
}
