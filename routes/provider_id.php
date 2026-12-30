<?php

use App\Http\Controllers\ProviderIdAuthController;
use Illuminate\Support\Facades\Route;

Route::prefix('auth/provider-id')
    ->name('provider-id.')
    ->middleware(['throttle:provider-oauth'])
    ->group(function () {
        Route::get('/redirect', [ProviderIdAuthController::class, 'redirect'])
            ->name('redirect');

        Route::get('/callback', [ProviderIdAuthController::class, 'callback'])
            ->name('callback');
    });
