<?php

use App\Modules\Slot\Http\Controllers\SlotController;
use Illuminate\Support\Facades\Route;

// Modul Slot: E08 (pelanggan, admin), E09 dan E10 (admin).
Route::middleware('auth:sanctum')
    ->prefix('slots')
    ->name('slots.')
    ->group(function () {
        Route::get('/', [SlotController::class, 'index'])->middleware('role:pelanggan,admin')->name('index');
        Route::post('/', [SlotController::class, 'store'])->middleware('role:admin')->name('store');
        Route::patch('{slot}', [SlotController::class, 'update'])
            ->middleware('role:admin')
            ->whereNumber('slot')
            ->name('update');
    });
