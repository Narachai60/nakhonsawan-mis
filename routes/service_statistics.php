<?php

use App\Http\Controllers\ServiceStatisticsController;
use Illuminate\Support\Facades\Route;

Route::get('/service-statistics', [ServiceStatisticsController::class, 'index'])->name('service-statistics.index');
Route::get('/service-statistics/data', [ServiceStatisticsController::class, 'data'])
    ->middleware('throttle:mis-json')
    ->name('service-statistics.data');
Route::get('/service-statistics/export', [ServiceStatisticsController::class, 'export'])
    ->middleware('throttle:mis-export')
    ->name('service-statistics.export');
