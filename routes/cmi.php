<?php

use App\Http\Controllers\CmiDashboardController;
use Illuminate\Support\Facades\Route;

Route::get('/cmi', [CmiDashboardController::class, 'index'])->name('cmi.index');
Route::get('/cmi/data', [CmiDashboardController::class, 'data'])->name('cmi.data');
