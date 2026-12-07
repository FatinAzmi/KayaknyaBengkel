<?php

use App\Modules\Catalog\Http\Controllers\CatalogController;
use Illuminate\Support\Facades\Route;

// Modul Catalog: E07 (semua peran yang sudah login), kelola katalog (admin).
Route::middleware('auth:sanctum')->prefix('services')->name('services.')->group(function () {
    Route::get('/', [CatalogController::class, 'index'])->name('index');
    Route::post('/', [CatalogController::class, 'store'])->middleware('role:admin')->name('store');
    Route::put('{service}', [CatalogController::class, 'update'])
        ->middleware('role:admin')
        ->whereNumber('service')
        ->name('update');
});
