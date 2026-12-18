<?php

use App\Http\Controllers\PharmacyDashboardController;
use Illuminate\Support\Facades\Route;

Route::get('/pharmacy', [PharmacyDashboardController::class, 'index'])
    ->name('pharmacy.index');

Route::get('/pharmacy/data', [PharmacyDashboardController::class, 'data'])
    ->middleware('throttle:mis-json')
    ->name('pharmacy.data');

Route::get('/pharmacy/export', [PharmacyDashboardController::class, 'export'])
    ->middleware('throttle:mis-export')
    ->name('pharmacy.export');
