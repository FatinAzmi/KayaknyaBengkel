<?php

use App\Modules\Notification\Http\Controllers\DeviceTokenController;
use App\Modules\Notification\Http\Controllers\NotificationController;
use Illuminate\Support\Facades\Route;

// Modul Notification: E18 (token perangkat) dan kotak masuk notifikasi pelanggan.
// Pengiriman notifikasi digerakkan oleh event dan scheduler.
Route::middleware(['auth:sanctum', 'role:pelanggan'])->group(function () {
    Route::post('device-tokens', [DeviceTokenController::class, 'store'])->name('device-tokens.store');

    Route::get('notifications', [NotificationController::class, 'index'])->name('notifications.index');
    Route::patch('notifications/{notification}/read', [NotificationController::class, 'read'])
        ->whereNumber('notification')
        ->name('notifications.read');
});
