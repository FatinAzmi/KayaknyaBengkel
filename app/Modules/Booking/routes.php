<?php

use App\Modules\Booking\Http\Controllers\BookingController;
use Illuminate\Support\Facades\Route;

// Modul Booking: E11 sampai E15.
Route::middleware('auth:sanctum')
    ->prefix('bookings')
    ->name('bookings.')
    ->group(function () {
        Route::post('/', [BookingController::class, 'store'])->middleware('role:pelanggan')->name('store');
        Route::get('me', [BookingController::class, 'mine'])->middleware('role:pelanggan')->name('mine');
        Route::get('/', [BookingController::class, 'index'])->middleware('role:admin,mekanik')->name('index');
        Route::get('{booking}', [BookingController::class, 'show'])
            ->middleware('role:pelanggan,admin,mekanik')
            ->whereNumber('booking')
            ->name('show');
        Route::patch('{booking}/cancel', [BookingController::class, 'cancel'])
            ->middleware('role:pelanggan,admin')
            ->whereNumber('booking')
            ->name('cancel');
        Route::patch('{booking}/status', [BookingController::class, 'updateStatus'])
            ->middleware('role:admin,mekanik')
            ->whereNumber('booking')
            ->name('status');
    });
