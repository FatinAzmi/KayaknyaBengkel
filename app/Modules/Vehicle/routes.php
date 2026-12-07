<?php

use App\Modules\Vehicle\Http\Controllers\VehicleController;
use App\Modules\Vehicle\Http\Controllers\VehicleHistoryController;
use Illuminate\Support\Facades\Route;

// Modul Vehicle: E04 sampai E06 (khusus pelanggan) dan E16 riwayat servis (pelanggan pemilik dan admin).
Route::middleware('auth:sanctum')
    ->prefix('vehicles')
    ->name('vehicles.')
    ->group(function () {
        Route::middleware('role:pelanggan')->group(function () {
            Route::get('/', [VehicleController::class, 'index'])->name('index');
            Route::post('/', [VehicleController::class, 'store'])->name('store');
            Route::put('{vehicle}', [VehicleController::class, 'update'])->whereNumber('vehicle')->name('update');
        });

        Route::get('{vehicle}/history', [VehicleHistoryController::class, 'index'])
            ->middleware('role:pelanggan,admin')
            ->whereNumber('vehicle')
            ->name('history');
    });
