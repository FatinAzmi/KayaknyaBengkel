<?php

namespace App\Modules\Vehicle\Http\Controllers;

use App\Core\Http\ApiController;
use App\Modules\Booking\Models\ServiceHistory;
use App\Modules\Vehicle\Http\Requests\VehicleHistoryRequest;
use App\Modules\Vehicle\Http\Resources\ServiceHistoryResource;
use App\Modules\Vehicle\Models\Vehicle;
use Illuminate\Http\JsonResponse;

class VehicleHistoryController extends ApiController
{
    /** E16: riwayat servis satu kendaraan, terbaru lebih dulu (pelanggan pemilik dan admin). */
    public function index(VehicleHistoryRequest $request, Vehicle $vehicle): JsonResponse
    {
        $paginator = ServiceHistory::query()
            ->where('vehicle_id', $vehicle->id)
            ->with(['serviceType:id,name', 'booking:id,code'])
            ->orderByDesc('service_date')
            ->orderByDesc('id')
            ->paginate($this->perPage($request));

        return $this->paginated($paginator, ServiceHistoryResource::class);
    }
}
