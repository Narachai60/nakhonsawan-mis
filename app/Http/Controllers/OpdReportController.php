<?php

namespace App\Http\Controllers;

use App\Services\OpdReport;
use App\Services\OpdReportMetrics;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

class OpdReportController extends Controller
{
    public function index()
    {
        return view('opd.report', ['today' => Carbon::now('Asia/Bangkok')->toDateString()]);
    }

    public function data(Request $request, OpdReport $report)
    {
        $dates = $request->validate([
            'start_date' => ['required', 'date_format:Y-m-d'],
            'end_date' => ['required', 'date_format:Y-m-d', 'after_or_equal:start_date', 'before_or_equal:'.Carbon::now('Asia/Bangkok')->toDateString()],
        ]);
        $start = Carbon::parse($dates['start_date'], 'Asia/Bangkok');
        $end = Carbon::parse($dates['end_date'], 'Asia/Bangkok');
        if ($start->diffInDays($end) > 365) {
            return response()->json(['ok' => false, 'message' => 'เลือกช่วงวันที่ได้ไม่เกิน 366 วันต่อรายงาน'], 422);
        }
        try {
            $config = config('opd_report', []);
            $config['service_departments'] = config('hospital_flow.service_departments', [
                'service4'=>['031'],'service11'=>['031'],'service5'=>['009'],
                'service12'=>['009'],'service6'=>['010'],'service16'=>['010'],
            ]);
            $cacheKey = 'opd_report_v3_'.substr(hash('sha256', json_encode($config)),0,12).'_'.implode('_', $dates);
            $payload = Cache::remember($cacheKey, 60, function () use ($dates, $report, $config) {
                $db = DB::connection('pgsql');
                $queueAvailable = $db->getSchemaBuilder()->hasTable('opd_dep_queue');
                $schema = [];
                foreach (['ovst','oapp','service_time','visit_pttype','ovst_cancel','ovst_service_time'] as $table) {
                    $schema[$table] = $db->getSchemaBuilder()->hasTable($table) ? $db->getSchemaBuilder()->getColumnListing($table) : [];
                }
                $available = (new OpdReportMetrics())->availability($schema, $config);
                // The query returns aggregates only. The snapshot timestamp is cached with the results.
                $now = Carbon::now('Asia/Bangkok');
                $rows = $db->select($report->sql($queueAvailable, $schema, $config), $dates + ['as_of' => $now->format('Y-m-d H:i:s')]);
                $data = json_decode($rows[0]->report ?? '', true, 512, JSON_THROW_ON_ERROR);
                if (!$queueAvailable) {
                    $data['queue'] = array_fill_keys(array_keys($data['queue']), null);
                    foreach ($data['departments'] as &$department) {
                        foreach (['queue_entries', 'wait_samples', 'avg_wait', 'median_wait', 'p90_wait', 'avg_service', 'service_samples'] as $key) {
                            $department[$key] = null;
                        }
                    }
                    unset($department);
                }
                if (!$queueAvailable && !$available['service']) {
                    $data['service_status']['waiting_doctor'] = $data['service_status']['waiting_doctor_patients'] = null;
                }
                if (!$available['current_department'] && !$available['service'] && !$available['rights']) {
                    $data['service_status']['home'] = $data['service_status']['home_patients'] = null;
                }
                return ['ok' => true, 'start_date' => $dates['start_date'], 'end_date' => $dates['end_date'],
                    'generated_at' => $now->toIso8601String(), 'queue_available' => $queueAvailable,
                    'metrics_available' => $available,
                    'departments' => OpdReport::DEPARTMENTS, 'data' => $data];
            });
            return response()->json($payload)->header('Cache-Control', 'private, no-store');
        } catch (\Throwable $e) {
            report($e);
            return response()->json(['ok' => false, 'message' => 'ยังโหลดรายงานไม่ได้ กรุณาลองใหม่หรือตรวจการเชื่อมต่อฐานข้อมูล'], 503)
                ->header('Cache-Control', 'private, no-store');
        }
    }
}
