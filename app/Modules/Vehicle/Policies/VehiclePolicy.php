<?php

namespace App\Modules\Vehicle\Policies;

use App\Models\User;
use App\Modules\Vehicle\Models\Vehicle;

/**
 * Tabel 14 (RBAC) dan Bagian 8.2: pelanggan hanya mengakses kendaraan miliknya,
 * admin hanya boleh melihat, mekanik tidak punya akses. Selain itu ditolak.
 */
class VehiclePolicy
{
    public function create(User $user): bool
    {
        return $user->isPelanggan();
    }

    public function view(User $user, Vehicle $vehicle): bool
    {
        return $user->isAdmin()
            || ($user->isPelanggan() && $this->owns($user, $vehicle));
    }

    public function update(User $user, Vehicle $vehicle): bool
    {
        return $user->isPelanggan()
            && $this->owns($user, $vehicle)
            && (bool) $vehicle->is_active;
    }

    /** Riwayat servis kendaraan (E16). */
    public function viewHistory(User $user, Vehicle $vehicle): bool
    {
        return $this->view($user, $vehicle);
    }

    private function owns(User $user, Vehicle $vehicle): bool
    {
        return (int) $vehicle->user_id === (int) $user->id;
    }
}
