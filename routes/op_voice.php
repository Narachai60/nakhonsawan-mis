<?php

use App\Http\Controllers\OpVoiceDashboardController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| OP VOICE Dashboard
|--------------------------------------------------------------------------
|
| URL: https://misp-mwg.go.th/op_voice
| Route name: opd.op-voice.index
|
| ตั้งชื่อ route ให้รูปแบบเดียวกับเมนูเดิม เช่น opd.disease-rank.index
|
*/

Route::get('/op_voice', [OpVoiceDashboardController::class, 'index'])
    ->name('opd.op-voice.index');
