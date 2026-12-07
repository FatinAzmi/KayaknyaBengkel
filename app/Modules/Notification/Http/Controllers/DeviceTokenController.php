<?php

namespace App\Modules\Notification\Http\Controllers;

use App\Core\Http\ApiController;
use App\Modules\Notification\Http\Requests\StoreDeviceTokenRequest;
use App\Modules\Notification\Services\DeviceTokenService;
use Illuminate\Http\JsonResponse;

class DeviceTokenController extends ApiController
{
    public function __construct(private readonly DeviceTokenService $devices)
    {
    }

    /** E18: simpan token FCM perangkat pelanggan. */
    public function store(StoreDeviceTokenRequest $request): JsonResponse
    {
        $device = $this->devices->register($request->user(), $request->validated('token'), $request->validated('platform'));

        return $this->created(['id' => $device->id, 'platform' => $device->platform], 'Perangkat berhasil didaftarkan');
    }
}
