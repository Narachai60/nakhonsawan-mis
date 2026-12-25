<?php

use App\Http\Controllers\StaffAuthController;
use Illuminate\Support\Facades\Route;

Route::prefix('staff')->name('staff.')->group(function () {
    Route::get('/login', [StaffAuthController::class, 'showLogin'])
        ->name('login');

    Route::post('/login', [StaffAuthController::class, 'login'])
        ->middleware('throttle:20,1')
        ->name('login.submit');

    Route::post('/setup', [StaffAuthController::class, 'setup'])
        ->middleware('throttle:12,1')
        ->name('setup.submit');

    Route::post('/logout', [StaffAuthController::class, 'logout'])
        ->name('logout');

    Route::get('/captcha', [StaffAuthController::class, 'captcha'])
        ->middleware('throttle:40,1')
        ->name('captcha');

    Route::get('/status', [StaffAuthController::class, 'status'])
        ->middleware('throttle:60,1')
        ->name('status');
});
