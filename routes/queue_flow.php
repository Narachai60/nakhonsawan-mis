<?php

use App\Http\Controllers\QueueFlowController;
use Illuminate\Support\Facades\Route;

Route::get('/queue-flow', [QueueFlowController::class, 'index'])
    ->name('queue-flow.index');

Route::get('/queue-flow/data', [QueueFlowController::class, 'data'])
    ->name('queue-flow.data');

Route::get('/queue-flow/visits', [QueueFlowController::class, 'visits'])
    ->name('queue-flow.visits');

Route::get('/queue-flow/visits/{vn}', [QueueFlowController::class, 'visitTimeline'])
    ->where('vn', '[A-Za-z0-9_-]{1,32}')
    ->name('queue-flow.visit-timeline');

Route::get('/queue-flow/export', [QueueFlowController::class, 'export'])
    ->name('queue-flow.export');

Route::post('/queue-flow/ai-analyze', [QueueFlowController::class, 'aiAnalyze'])
    ->name('queue-flow.ai-analyze');
