<?php

use App\Http\Controllers\QueueFlowController;
use Illuminate\Support\Facades\Route;

Route::get('/queue-flow', [QueueFlowController::class, 'index'])
    ->name('queue-flow.index');

Route::get('/queue-flow/data', [QueueFlowController::class, 'data'])
    ->middleware('throttle:mis-json')
    ->name('queue-flow.data');

Route::get('/queue-flow/visits', [QueueFlowController::class, 'visits'])
    ->middleware('throttle:mis-drilldown')
    ->name('queue-flow.visits');

Route::get('/queue-flow/visits/{visitToken}', [QueueFlowController::class, 'visitTimeline'])
    ->where('visitToken', '[a-f0-9]{64}')
    ->middleware('throttle:mis-drilldown')
    ->name('queue-flow.visit-timeline');

Route::get('/queue-flow/export', [QueueFlowController::class, 'export'])
    ->middleware('throttle:mis-export')
    ->name('queue-flow.export');
