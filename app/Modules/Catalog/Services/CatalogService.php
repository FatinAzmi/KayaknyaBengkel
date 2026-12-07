<?php

namespace App\Modules\Catalog\Services;

use App\Core\Enums\ErrorCode;
use App\Core\Exceptions\ApiException;
use App\Models\User;
use App\Modules\Booking\Enums\BookingStatus;
use App\Modules\Booking\Models\Booking;
use App\Modules\Catalog\Models\ServiceType;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;

class CatalogService
{
    /** Admin melihat semua jenis servis (termasuk nonaktif); peran lain hanya yang aktif. */
    public function paginateFor(User $viewer, int $perPage): LengthAwarePaginator
    {
        return ServiceType::query()
            ->when(! $viewer->isAdmin(), fn ($q) => $q->where('is_active', true))
            ->orderBy('name')
            ->orderBy('id')
            ->paginate($perPage);
    }

    /** @param  array<string, mixed>  $data */
    public function create(array $data): ServiceType
    {
        $service = new ServiceType($data);
        $service->is_active = $data['is_active'] ?? true;
        $service->save();

        return $service;
    }

    /**
     * Kebutuhan unit dibaca ulang saat pembatalan untuk mengembalikan kuota, sehingga tidak boleh
     * berubah selama masih ada booking aktif untuk jenis servis ini (kuota slot bisa tidak seimbang).
     *
     * @param  array<string, mixed>  $data
     *
     * @throws ApiException 409 bila slot_units diubah saat ada booking aktif
     */
    public function update(ServiceType $service, array $data): ServiceType
    {
        return DB::transaction(function () use ($service, $data) {
            $locked = ServiceType::query()->lockForUpdate()->findOrFail($service->id);

            if ((int) $data['slot_units'] !== (int) $locked->slot_units) {
                $inUse = Booking::query()
                    ->where('service_type_id', $locked->id)
                    ->whereIn('status', BookingStatus::values(BookingStatus::active()))
                    ->exists();

                if ($inUse) {
                    throw ApiException::conflict(
                        'Kebutuhan unit slot tidak dapat diubah selama masih ada booking aktif untuk jenis servis ini.',
                        ErrorCode::Conflict,
                    );
                }
            }

            $locked->fill($data)->save();

            return $locked;
        });
    }
}
