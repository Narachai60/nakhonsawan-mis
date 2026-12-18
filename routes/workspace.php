<?php

use App\Http\Controllers\LifeExpectancyController;
use App\Http\Controllers\WorkspaceAuthController;
use App\Http\Middleware\EnsureWorkspaceModule;
use App\Http\Middleware\VerifyWorkspacePasswordHash;
use Illuminate\Support\Facades\Route;

Route::get('/population/le', [LifeExpectancyController::class, 'dashboard'])->name('le.dashboard');
Route::get('/login', [WorkspaceAuthController::class, 'show'])->name('login');
Route::post('/login', [WorkspaceAuthController::class, 'login'])->middleware('throttle:20,1')->name('workspace.login');
Route::middleware(['auth:workspace', VerifyWorkspacePasswordHash::class])->prefix('workspace')->name('workspace.')->group(function () {
    Route::get('/', [WorkspaceAuthController::class, 'index'])->name('index');
    Route::post('/logout', [WorkspaceAuthController::class, 'logout'])->name('logout');
    Route::middleware(EnsureWorkspaceModule::class.':le')->prefix('le')->name('le.')->group(function () {
        Route::get('/', [LifeExpectancyController::class, 'index'])->name('index');
        Route::get('/create', [LifeExpectancyController::class, 'create'])->name('create');
        Route::get('/template', [LifeExpectancyController::class, 'template'])->name('template');
        Route::post('/import', [LifeExpectancyController::class, 'import'])->middleware('throttle:workspace-write')->name('import');
        Route::post('/', [LifeExpectancyController::class, 'store'])->middleware('throttle:workspace-write')->name('store');
        Route::get('/{dataset}/edit', [LifeExpectancyController::class, 'edit'])->whereNumber('dataset')->name('edit');
        Route::put('/{dataset}', [LifeExpectancyController::class, 'update'])->whereNumber('dataset')->middleware('throttle:workspace-write')->name('update');
        Route::get('/{dataset}/preview', [LifeExpectancyController::class, 'preview'])->whereNumber('dataset')->name('preview');
    });
});
