<?php

namespace App\Modules\Catalog\Http\Controllers;

use App\Core\Http\ApiController;
use App\Modules\Catalog\Http\Requests\SaveServiceTypeRequest;
use App\Modules\Catalog\Http\Resources\ServiceTypeResource;
use App\Modules\Catalog\Models\ServiceType;
use App\Modules\Catalog\Services\CatalogService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class CatalogController extends ApiController
{
    public function __construct(private readonly CatalogService $catalog)
    {
    }

    /** E07: katalog jenis servis beserta estimasi durasi dan kebutuhan unit kuota. */
    public function index(Request $request): JsonResponse
    {
        return $this->paginated(
            $this->catalog->paginateFor($request->user(), $this->perPage($request, default: 50)),
            ServiceTypeResource::class,
        );
    }

    /** Admin menambah jenis servis. */
    public function store(SaveServiceTypeRequest $request): JsonResponse
    {
        $service = $this->catalog->create($request->validated());

        return $this->created((new ServiceTypeResource($service))->resolve(), 'Jenis servis berhasil dibuat');
    }

    /** Admin mengubah jenis servis, termasuk menonaktifkannya lewat is_active. */
    public function update(SaveServiceTypeRequest $request, ServiceType $service): JsonResponse
    {
        $service = $this->catalog->update($service, $request->validated());

        return $this->success((new ServiceTypeResource($service))->resolve(), 'Jenis servis berhasil diperbarui');
    }
}
