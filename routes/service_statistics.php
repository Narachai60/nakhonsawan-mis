<?php

use App\Http\Controllers\ServiceStatisticsController;
use Illuminate\Support\Facades\Route;

Route::get('/service-statistics', [ServiceStatisticsController::class, 'index'])->name('service-statistics.index');
Route::get('/service-statistics/data', [ServiceStatisticsController::class, 'data'])->name('service-statistics.data');
Route::get('/service-statistics/export', [ServiceStatisticsController::class, 'export'])->name('service-statistics.export');
