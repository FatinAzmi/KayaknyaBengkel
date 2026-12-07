<?php

namespace App\Modules\Vehicle\Services;

use App\Models\User;
use App\Modules\Vehicle\Models\Vehicle;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;

class VehicleService
{
    /**
     * Pencarian selalu dibatasi pada milik pengguna yang login (OWASP API1)
     * dan hanya kendaraan aktif (kendaraan nonaktif tidak dihapus, hanya disembunyikan).
     */
    public function paginateForOwner(User $owner, int $perPage): LengthAwarePaginator
    {
        return Vehicle::query()
            ->where('user_id', $owner->id)
            ->where('is_active', true)
            ->latest('id')
            ->paginate($perPage);
    }

    /** @param  array{plate_number: string, type: string, brand_model: string, year: int, current_km: int}  $data */
    public function create(User $owner, array $data): Vehicle
    {
        // user_id diambil dari pengguna yang login lewat relasi, bukan dari request.
        return $owner->vehicles()->create($data);
    }

    /** @param  array{plate_number: string, type: string, brand_model: string, year: int, current_km: int}  $data */
    public function update(Vehicle $vehicle, array $data): Vehicle
    {
        $vehicle->update($data);

        return $vehicle;
    }
}
