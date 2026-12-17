<?php

use App\Http\Controllers\PharmacyDashboardController;
use Illuminate\Support\Facades\Route;

Route::get('/pharmacy', [PharmacyDashboardController::class, 'index'])
    ->name('pharmacy.index');

Route::get('/pharmacy/data', [PharmacyDashboardController::class, 'data'])
    ->name('pharmacy.data');

Route::get('/pharmacy/export', [PharmacyDashboardController::class, 'export'])
    ->name('pharmacy.export');
