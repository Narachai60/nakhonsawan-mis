<?php

use Illuminate\Support\Facades\Route;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\HospitalFlowController;
use App\Http\Controllers\DashboardVisitController;
use App\Http\Controllers\WaitingTimeDashboardController;
use App\Http\Controllers\OpdController;
use App\Http\Controllers\OpdReportController;
use App\Http\Controllers\IpdController;
use App\Http\Controllers\ReferController;
use App\Http\Controllers\ReferDiseaseRankController;
use App\Http\Controllers\TelemedicineController;
use App\Http\Controllers\IpdDeathController;
use App\Http\Controllers\AnnualLabOrderController;
use App\Http\Controllers\OutlabController;
use App\Http\Controllers\HealthMapController;
use App\Http\Controllers\OpdDiseaseRankController;
use App\Http\Controllers\IpdDiseaseRankController;
use App\Http\Controllers\OpVoiceDashboardController;
use App\Http\Controllers\LnDashboardController;
use App\Http\Controllers\ErDashboardController;
/*
|--------------------------------------------------------------------------
| หน้าแรก / Dashboard หลัก
|--------------------------------------------------------------------------
*/

Route::get('/', function () {
    return redirect()->route('dashboard');
});

Route::get('/dashboard', [DashboardController::class, 'index'])
    ->name('dashboard');
// Hospital campus tour: static model; no hospital database queries.
Route::view('/dashboard/campus-tour', 'campus-tour.index')->name('campus-tour.index');
Route::view('/dashboard/campus-tour/explore', 'campus-tour.viewer')->name('campus-tour.viewer');

Route::get('/dashboard/flow-data', [HospitalFlowController::class, 'data'])->name('dashboard.flow-data');

Route::get(
    '/dashboard/current-departments',
    [DashboardController::class, 'currentDepartments']
)->name('dashboard.current-departments');

// Internal queue display: pseudonymous Visit keys; selected screening details contain no name/HN.
Route::get('/dashboard/visit-map', [DashboardVisitController::class, 'data'])
    ->name('dashboard.visit-map');
Route::get('/dashboard/visit-map/{visitId}', [DashboardVisitController::class, 'details'])
    ->where('visitId', '[a-f0-9]{64}')->name('dashboard.visit-details');

Route::get('/health-map', [HealthMapController::class, 'index'])
    ->name('health-map.index');

Route::get('/health-map/data', [HealthMapController::class, 'data'])
    ->name('health-map.data');

/*
|--------------------------------------------------------------------------
| OPD
|--------------------------------------------------------------------------
*/

Route::get('/opd', [OpdController::class, 'index'])
    ->name('opd.index');

Route::get('/opd/data', [OpdController::class, 'data'])
    ->name('opd.data');

Route::get('/opd/report', [OpdReportController::class, 'index'])->name('opd.report');
Route::get('/opd/report/data', [OpdReportController::class, 'data'])->name('opd.report.data');

Route::get('/telemedicine', [TelemedicineController::class, 'index'])
    ->name('telemedicine.index');

Route::get('/telemedicine/data', [TelemedicineController::class, 'data'])
    ->name('telemedicine.data');

Route::get('/opd/disease-rank', [OpdDiseaseRankController::class, 'index'])
    ->name('opd.disease-rank.index');

Route::get('/opd/disease-rank/data', [OpdDiseaseRankController::class, 'data'])
    ->name('opd.disease-rank.data');

/*
|--------------------------------------------------------------------------
| ER
|--------------------------------------------------------------------------
*/

Route::get('/er', [ErDashboardController::class, 'index'])
    ->name('er.index');

Route::get('/er/data', [ErDashboardController::class, 'data'])
    ->name('er.data');

/*
|--------------------------------------------------------------------------
| OPD VOICE
|--------------------------------------------------------------------------
*/

Route::get('/opd/op-voice', [OpVoiceDashboardController::class, 'index'])
    ->name('opd.op-voice.index');

    /*
|--------------------------------------------------------------------------
| LN Dashboard
|--------------------------------------------------------------------------
*/

Route::get('/ln/dashboard', [LnDashboardController::class, 'index'])
    ->name('ln.dashboard.index');

/*
|--------------------------------------------------------------------------
| IPD
|--------------------------------------------------------------------------
*/

Route::get('/ipd', [IpdController::class, 'index'])
    ->name('ipd.index');

/*
 * ให้เมนูเดิมที่ใช้ route('ipd.male') ยังทำงานได้
 */
Route::get('/ipd/male', [IpdController::class, 'index'])
    ->name('ipd.male');

Route::get('/ipd/data', [IpdController::class, 'data'])
    ->name('ipd.data');

Route::get('/ipd/death', [IpdDeathController::class, 'index'])
    ->name('ipd.death.index');

Route::get('/ipd/death/data', [IpdDeathController::class, 'data'])
    ->name('ipd.death.data');

Route::get('/ipd/disease-rank', [IpdDiseaseRankController::class, 'index'])
    ->name('ipd.disease-rank.index');

Route::get('/ipd/disease-rank/data', [IpdDiseaseRankController::class, 'data'])
    ->name('ipd.disease-rank.data');

/*
|--------------------------------------------------------------------------
| รีเฟอร์
|--------------------------------------------------------------------------
*/

Route::get('/refer', [ReferController::class, 'index'])
    ->name('refer.index');

Route::get('/refer/data', [ReferController::class, 'data'])
    ->name('refer.data');

Route::get('/refer/disease-rank', [ReferDiseaseRankController::class, 'index'])
    ->name('refer.disease-rank.index');

Route::get('/refer/disease-rank/data', [ReferDiseaseRankController::class, 'data'])
    ->name('refer.disease-rank.data');

/*
|--------------------------------------------------------------------------
| ระยะเวลารอคอย
|--------------------------------------------------------------------------
*/

Route::get('/queue', [WaitingTimeDashboardController::class, 'index'])
    ->name('queue.index');

Route::get('/queue/data', [WaitingTimeDashboardController::class, 'data'])
    ->name('queue.data');

Route::get('/queue/export', [WaitingTimeDashboardController::class, 'export'])
    ->name('queue.export');

/*
|--------------------------------------------------------------------------
| LAB
|--------------------------------------------------------------------------
*/

Route::get('/lab/annual-order', [AnnualLabOrderController::class, 'index'])
    ->name('lab.annual-order.index');

Route::get('/lab/annual-order/data', [AnnualLabOrderController::class, 'data'])
    ->name('lab.annual-order.data');

Route::get('/lab/outlab', [OutlabController::class, 'index'])
    ->name('lab.outlab.index');

Route::get('/lab/outlab/data', [OutlabController::class, 'data'])
    ->name('lab.outlab.data');

// Population statistics are public; all data entry uses a separate MIS session and module permission.
require __DIR__.'/workspace.php';
require __DIR__.'/service_statistics.php';
require __DIR__.'/cmi.php';
require __DIR__.'/dental.php';
require __DIR__.'/queue_flow.php';
require __DIR__.'/pharmacy.php';
