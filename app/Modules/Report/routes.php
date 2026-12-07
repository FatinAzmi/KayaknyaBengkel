<?php

use App\Modules\Report\Http\Controllers\ReportController;
use Illuminate\Support\Facades\Route;

// Modul Report: E17 (admin).
Route::middleware(['auth:sanctum', 'role:admin'])->prefix('reports')->name('reports.')->group(function () {
    Route::get('daily', [ReportController::class, 'daily'])->name('daily');
});
