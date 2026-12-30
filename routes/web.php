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

Route::get('/dashboard/flow-data', [HospitalFlowController::class, 'data'])
    ->middleware('throttle:mis-json')
    ->name('dashboard.flow-data');

Route::get(
    '/dashboard/current-departments',
    [DashboardController::class, 'currentDepartments']
)->middleware('throttle:mis-json')->name('dashboard.current-departments');

// Internal queue display: pseudonymous Visit keys; selected screening details contain no name/HN.
Route::get('/dashboard/visit-map', [DashboardVisitController::class, 'data'])
    ->middleware('throttle:mis-json')
    ->name('dashboard.visit-map');
Route::get('/dashboard/visit-map/{visitId}', [DashboardVisitController::class, 'details'])
    ->where('visitId', '[a-f0-9]{64}')
    ->middleware([\App\Http\Middleware\EnsureStaffAuthenticated::class . ':view_3d_visit', 'throttle:mis-drilldown'])
    ->name('dashboard.visit-details');

Route::get('/health-map', [HealthMapController::class, 'index'])
    ->name('health-map.index');

Route::get('/health-map/data', [HealthMapController::class, 'data'])
    ->middleware('throttle:mis-json')
    ->name('health-map.data');

/*
|--------------------------------------------------------------------------
| OPD
|--------------------------------------------------------------------------
*/

Route::get('/opd', [OpdController::class, 'index'])
    ->name('opd.index');

Route::get('/opd/data', [OpdController::class, 'data'])
    ->middleware('throttle:mis-json')
    ->name('opd.data');

Route::get('/opd/report', [OpdReportController::class, 'index'])->name('opd.report');
Route::get('/opd/report/data', [OpdReportController::class, 'data'])
    ->middleware('throttle:mis-json')
    ->name('opd.report.data');

Route::get('/telemedicine', [TelemedicineController::class, 'index'])
    ->name('telemedicine.index');

Route::get('/telemedicine/data', [TelemedicineController::class, 'data'])
    ->middleware('throttle:mis-json')
    ->name('telemedicine.data');

Route::get('/opd/disease-rank', [OpdDiseaseRankController::class, 'index'])
    ->name('opd.disease-rank.index');

Route::get('/opd/disease-rank/data', [OpdDiseaseRankController::class, 'data'])
    ->middleware('throttle:mis-json')
    ->name('opd.disease-rank.data');

/*
|--------------------------------------------------------------------------
| ER
|--------------------------------------------------------------------------
*/

Route::get('/er', [ErDashboardController::class, 'index'])
    ->name('er.index');

Route::get('/er/data', [ErDashboardController::class, 'data'])
    ->middleware('throttle:mis-json')
    ->name('er.data');

/*
|--------------------------------------------------------------------------
| OPD VOICE
|--------------------------------------------------------------------------
*/

Route::get('/opd/op-voice', [OpVoiceDashboardController::class, 'index'])
    ->middleware('throttle:mis-json')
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
    ->middleware('throttle:mis-json')
    ->name('ipd.data');

Route::get('/ipd/death', [IpdDeathController::class, 'index'])
    ->name('ipd.death.index');

Route::get('/ipd/death/data', [IpdDeathController::class, 'data'])
    ->middleware('throttle:mis-json')
    ->name('ipd.death.data');

Route::get('/ipd/disease-rank', [IpdDiseaseRankController::class, 'index'])
    ->name('ipd.disease-rank.index');

Route::get('/ipd/disease-rank/data', [IpdDiseaseRankController::class, 'data'])
    ->middleware('throttle:mis-json')
    ->name('ipd.disease-rank.data');

/*
|--------------------------------------------------------------------------
| รีเฟอร์
|--------------------------------------------------------------------------
*/

Route::get('/refer', [ReferController::class, 'index'])
    ->name('refer.index');

Route::get('/refer/data', [ReferController::class, 'data'])
    ->middleware('throttle:mis-json')
    ->name('refer.data');

Route::get('/refer/disease-rank', [ReferDiseaseRankController::class, 'index'])
    ->name('refer.disease-rank.index');

Route::get('/refer/disease-rank/data', [ReferDiseaseRankController::class, 'data'])
    ->middleware('throttle:mis-json')
    ->name('refer.disease-rank.data');

/*
|--------------------------------------------------------------------------
| ระยะเวลารอคอย
|--------------------------------------------------------------------------
*/

Route::get('/queue', [WaitingTimeDashboardController::class, 'index'])
    ->name('queue.index');

Route::get('/queue/data', [WaitingTimeDashboardController::class, 'data'])
    ->middleware('throttle:mis-json')
    ->name('queue.data');

Route::get('/queue/export', [WaitingTimeDashboardController::class, 'export'])
    ->middleware('throttle:mis-export')
    ->name('queue.export');

/*
|--------------------------------------------------------------------------
| LAB
|--------------------------------------------------------------------------
*/

Route::get('/lab/annual-order', [AnnualLabOrderController::class, 'index'])
    ->name('lab.annual-order.index');

Route::get('/lab/annual-order/data', [AnnualLabOrderController::class, 'data'])
    ->middleware('throttle:mis-json')
    ->name('lab.annual-order.data');

Route::get('/lab/outlab', [OutlabController::class, 'index'])
    ->name('lab.outlab.index');

Route::get('/lab/outlab/data', [OutlabController::class, 'data'])
    ->middleware('throttle:mis-json')
    ->name('lab.outlab.data');

// Population statistics are public; all data entry uses a separate MIS session and module permission.
require __DIR__.'/workspace.php';
require __DIR__.'/staff.php';
require __DIR__.'/provider_id.php';
require __DIR__.'/service_statistics.php';
require __DIR__.'/cmi.php';
require __DIR__.'/dental.php';
require __DIR__.'/queue_flow.php';
require __DIR__.'/pharmacy.php';
require __DIR__.'/appointments.php';
