<?php

namespace App\Modules\Slot\Http\Controllers;

use App\Core\Http\ApiController;
use App\Modules\Slot\Http\Requests\ListSlotsRequest;
use App\Modules\Slot\Http\Requests\StoreSlotRequest;
use App\Modules\Slot\Http\Requests\UpdateSlotRequest;
use App\Modules\Slot\Http\Resources\SlotResource;
use App\Modules\Slot\Models\Slot;
use App\Modules\Slot\Services\SlotService;
use Illuminate\Http\JsonResponse;

class SlotController extends ApiController
{
    public function __construct(private readonly SlotService $slots)
    {
    }

    /** E08: slot per tanggal, opsional per jenis servis (pelanggan dan admin). */
    public function index(ListSlotsRequest $request): JsonResponse
    {
        $serviceId = $request->validated('service_id');

        $paginator = $this->slots->listFor(
            $request->user(),
            $request->validated('date'),
            $serviceId === null ? null : (int) $serviceId,
            $this->perPage($request, default: 50),
        );

        return $this->paginated($paginator, SlotResource::class);
    }

    /** E09: admin membuat slot dan kapasitasnya. */
    public function store(StoreSlotRequest $request): JsonResponse
    {
        $slot = $this->slots->create($request->validated());

        return $this->created((new SlotResource($slot))->resolve(), 'Slot berhasil dibuat');
    }

    /** E10: admin mengubah kapasitas slot. */
    public function update(UpdateSlotRequest $request, Slot $slot): JsonResponse
    {
        $slot = $this->slots->updateCapacity($slot, (int) $request->validated('capacity_units'));

        return $this->success((new SlotResource($slot))->resolve(), 'Kapasitas slot berhasil diperbarui');
    }
}
