<?php

use App\Http\Controllers\AppointmentAuthController;
use App\Http\Controllers\AppointmentDashboardController;
use App\Http\Middleware\AppointmentSecurityHeaders;
use App\Http\Middleware\EnsureAppointmentAuthenticated;
use Illuminate\Support\Facades\Route;

Route::prefix('appointments')
    ->name('appointments.')
    ->middleware([AppointmentSecurityHeaders::class])
    ->group(function () {
        Route::get('/login', [AppointmentAuthController::class, 'showLogin'])
            ->name('login');

        Route::post('/login', [AppointmentAuthController::class, 'login'])
            ->middleware('throttle:appt-auth')
            ->name('login.submit');

        Route::get('/captcha', [AppointmentAuthController::class, 'captcha'])
            ->middleware('throttle:appt-captcha')
            ->name('captcha');

        Route::get('/enroll', [AppointmentAuthController::class, 'showEnroll'])
            ->name('enroll');

        Route::post('/enroll', [AppointmentAuthController::class, 'completeEnroll'])
            ->middleware('throttle:appt-auth')
            ->name('enroll.submit');

        Route::post('/lock', [AppointmentAuthController::class, 'lock'])
            ->name('lock');

        Route::middleware([EnsureAppointmentAuthenticated::class])->group(function () {
            Route::get('/', [AppointmentDashboardController::class, 'index'])
                ->name('index');
        });

        Route::middleware([EnsureAppointmentAuthenticated::class . ':ajax', 'throttle:appt-json'])->group(function () {
            Route::get('/data', [AppointmentDashboardController::class, 'monthData'])
                ->name('data');

            Route::get('/day', [AppointmentDashboardController::class, 'dayData'])
                ->name('day');
        });
    });
