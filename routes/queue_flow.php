<?php

use App\Http\Controllers\QueueFlowController;
use App\Http\Middleware\EnsureStaffAuthenticated;
use Illuminate\Support\Facades\Route;

Route::get('/queue-flow', [QueueFlowController::class, 'index'])
    ->name('queue-flow.index');

Route::get('/queue-flow/data', [QueueFlowController::class, 'data'])
    ->middleware('throttle:mis-json')
    ->name('queue-flow.data');

Route::get('/queue-flow/visits', [QueueFlowController::class, 'visits'])
    ->middleware([EnsureStaffAuthenticated::class . ':view_opd_visits', 'throttle:mis-drilldown'])
    ->name('queue-flow.visits');

Route::get('/queue-flow/visits/{visitToken}', [QueueFlowController::class, 'visitTimeline'])
    ->where('visitToken', '[a-f0-9]{64}')
    ->middleware([EnsureStaffAuthenticated::class . ':view_opd_timeline', 'throttle:mis-drilldown'])
    ->name('queue-flow.visit-timeline');

Route::get('/queue-flow/export', [QueueFlowController::class, 'export'])
    ->middleware([EnsureStaffAuthenticated::class . ':export_opd', 'throttle:mis-export'])
    ->name('queue-flow.export');

Route::get('/queue-flow/er/data', [\App\Http\Controllers\QueueFlowErController::class, 'data'])
    ->middleware('throttle:mis-json')
    ->name('queue-flow.er.data');

Route::get('/queue-flow/er/visits', [\App\Http\Controllers\QueueFlowErController::class, 'visits'])
    ->middleware([EnsureStaffAuthenticated::class . ':view_er_visits', 'throttle:mis-drilldown'])
    ->name('queue-flow.er.visits');

Route::get('/queue-flow/er/visits/{visitToken}', [\App\Http\Controllers\QueueFlowErController::class, 'visitTimeline'])
    ->where('visitToken', '[a-f0-9]{64}')
    ->middleware([EnsureStaffAuthenticated::class . ':view_er_timeline', 'throttle:mis-drilldown'])
    ->name('queue-flow.er.visit-timeline');

Route::get('/queue-flow/er/export', [\App\Http\Controllers\QueueFlowErController::class, 'export'])
    ->middleware([EnsureStaffAuthenticated::class . ':export_er', 'throttle:mis-export'])
    ->name('queue-flow.er.export');
