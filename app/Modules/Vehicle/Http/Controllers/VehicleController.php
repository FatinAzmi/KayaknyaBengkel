<?php

namespace App\Modules\Vehicle\Http\Controllers;

use App\Core\Http\ApiController;
use App\Modules\Vehicle\Http\Requests\SaveVehicleRequest;
use App\Modules\Vehicle\Http\Resources\VehicleResource;
use App\Modules\Vehicle\Models\Vehicle;
use App\Modules\Vehicle\Services\VehicleService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class VehicleController extends ApiController
{
    public function __construct(private readonly VehicleService $vehicles)
    {
    }

    /** E04: daftar kendaraan milik pengguna. */
    public function index(Request $request): JsonResponse
    {
        return $this->paginated(
            $this->vehicles->paginateForOwner($request->user(), $this->perPage($request)),
            VehicleResource::class,
        );
    }

    /** E05: tambah kendaraan. Otorisasi ada di SaveVehicleRequest. */
    public function store(SaveVehicleRequest $request): JsonResponse
    {
        $vehicle = $this->vehicles->create($request->user(), $request->validated());

        return $this->created((new VehicleResource($vehicle))->resolve(), 'Kendaraan berhasil ditambahkan');
    }

    /** E06: ubah data kendaraan. Otorisasi (pemilik dan aktif) ada di SaveVehicleRequest. */
    public function update(SaveVehicleRequest $request, Vehicle $vehicle): JsonResponse
    {
        $vehicle = $this->vehicles->update($vehicle, $request->validated());

        return $this->success((new VehicleResource($vehicle))->resolve(), 'Kendaraan berhasil diperbarui');
    }
}
