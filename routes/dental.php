<?php

use App\Http\Controllers\DentalDashboardController;
use Illuminate\Support\Facades\Route;

Route::get('/dental', [DentalDashboardController::class, 'index'])->name('dental.index');
