<?php

namespace Tests\Unit\Policies;

use App\Models\User;
use App\Modules\Vehicle\Models\Vehicle;
use App\Modules\Vehicle\Policies\VehiclePolicy;
use Tests\TestCase;

class VehiclePolicyTest extends TestCase
{
    private VehiclePolicy $policy;

    protected function setUp(): void
    {
        parent::setUp();
        $this->policy = new VehiclePolicy();
    }

    private function vehicle(int $ownerId, bool $active = true): Vehicle
    {
        $vehicle = new Vehicle();
        $vehicle->user_id = $ownerId;
        $vehicle->is_active = $active;

        return $vehicle;
    }

    public function test_pelanggan_hanya_mengakses_kendaraan_miliknya(): void
    {
        $pemilik = User::factory()->make(['id' => 1]);
        $lain = User::factory()->make(['id' => 2]);
        $vehicle = $this->vehicle(1);

        $this->assertTrue($this->policy->view($pemilik, $vehicle));
        $this->assertTrue($this->policy->update($pemilik, $vehicle));
        $this->assertTrue($this->policy->viewHistory($pemilik, $vehicle));

        $this->assertFalse($this->policy->view($lain, $vehicle));
        $this->assertFalse($this->policy->update($lain, $vehicle));
        $this->assertFalse($this->policy->viewHistory($lain, $vehicle));
    }

    public function test_admin_hanya_boleh_melihat(): void
    {
        $admin = User::factory()->admin()->make(['id' => 9]);
        $vehicle = $this->vehicle(1);

        $this->assertTrue($this->policy->view($admin, $vehicle));
        $this->assertTrue($this->policy->viewHistory($admin, $vehicle));
        $this->assertFalse($this->policy->update($admin, $vehicle));
        $this->assertFalse($this->policy->create($admin));
    }

    public function test_mekanik_tidak_punya_akses(): void
    {
        $mekanik = User::factory()->mekanik()->make(['id' => 5]);
        $vehicle = $this->vehicle(1);

        $this->assertFalse($this->policy->view($mekanik, $vehicle));
        $this->assertFalse($this->policy->update($mekanik, $vehicle));
        $this->assertFalse($this->policy->viewHistory($mekanik, $vehicle));
        $this->assertFalse($this->policy->create($mekanik));
    }

    public function test_kendaraan_nonaktif_tidak_bisa_diubah(): void
    {
        $pemilik = User::factory()->make(['id' => 1]);

        $this->assertFalse($this->policy->update($pemilik, $this->vehicle(1, active: false)));
        $this->assertTrue($this->policy->view($pemilik, $this->vehicle(1, active: false)));
    }

    public function test_hanya_pelanggan_yang_boleh_menambah_kendaraan(): void
    {
        $this->assertTrue($this->policy->create(User::factory()->make(['id' => 1])));
    }
}
