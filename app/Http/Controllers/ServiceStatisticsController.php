<?php

namespace App\Http\Controllers;

use App\Services\ServiceStatisticsReport;
use App\Services\ServiceStatisticsWorkbook;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;

class ServiceStatisticsController extends Controller
{
    public function index()
    {
        $today = CarbonImmutable::now('Asia/Bangkok')->startOfDay();
        $fiscalStart = $today->setDate($today->year - ($today->month < 10 ? 1 : 0), 10, 1);
        $presets = [
            'month' => ['start' => $today->startOfMonth()->toDateString(), 'end' => $today->toDateString()],
            'fiscal' => ['start' => $fiscalStart->toDateString(), 'end' => $today->toDateString()],
            'previous' => ['start' => $fiscalStart->subYear()->toDateString(), 'end' => $fiscalStart->subDay()->toDateString()],
            'three' => ['start' => $fiscalStart->subYears(3)->toDateString(), 'end' => $fiscalStart->subDay()->toDateString()],
        ];
        return view('service-statistics.index', [
            'today' => $today->toDateString(), 'presets' => $presets,
            'maxYears' => (int) config('service_statistics.max_years', 5),
        ]);
    }

    public function data(Request $request, ServiceStatisticsReport $report)
    {
        $dates = $this->dates($request);
        try {
            return response()->json($this->snapshot($dates, $report))->header('Cache-Control', 'private, no-store');
        } catch (\Throwable $e) {
            return $this->unavailable($e);
        }
    }

    public function export(Request $request, ServiceStatisticsReport $report, ServiceStatisticsWorkbook $workbook)
    {
        $dates = $this->dates($request);
        $path = null;
        try {
            $payload = $this->snapshot($dates, $report);
            $directory = storage_path('app/service-statistics');
            if (!is_dir($directory) && !mkdir($directory, 0700, true) && !is_dir($directory)) {
                throw new \RuntimeException('Cannot prepare statistics export directory.');
            }
            $path = tempnam($directory, 'statistics_');
            if ($path === false) {
                $path = null;
                throw new \RuntimeException('Cannot prepare statistics export file.');
            }
            $workbook->write($payload, $path);
            return response()->download($path, 'service-statistics_'.$dates['start_date'].'_'.$dates['end_date'].'.xlsx', [
                'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
                'Cache-Control' => 'private, no-store',
                'X-Content-Type-Options' => 'nosniff',
            ])->deleteFileAfterSend(true);
        } catch (\Throwable $e) {
            if ($path !== null && is_file($path)) {
                unlink($path);
            }
            return $this->unavailable($e);
        }
    }

    private function dates(Request $request): array
    {
        $dates = $request->validate([
            'start_date' => ['required', 'date_format:Y-m-d', 'after_or_equal:1900-01-01'],
            'end_date' => ['required', 'date_format:Y-m-d', 'after_or_equal:start_date', 'before_or_equal:'.CarbonImmutable::now('Asia/Bangkok')->toDateString()],
        ]);
        $start = CarbonImmutable::parse($dates['start_date'], 'Asia/Bangkok');
        $end = CarbonImmutable::parse($dates['end_date'], 'Asia/Bangkok');
        $maxYears = (int) config('service_statistics.max_years', 5);
        if ($end->addDay()->gt($start->addYearsNoOverflow($maxYears))) {
            throw ValidationException::withMessages(['end_date' => "เลือกช่วงวันที่ได้ไม่เกิน {$maxYears} ปีต่อครั้ง"]);
        }
        return $dates;
    }

    private function snapshot(array $dates, ServiceStatisticsReport $report): array
    {
        $cacheKey = 'service_statistics_v1_'.hash('sha256', config('service_statistics.connection', 'pgsql').'|'.implode('|', $dates));
        return Cache::remember($cacheKey, (int) config('service_statistics.cache_seconds', 300), function () use ($report, $dates) {
            return [
                'ok' => true, 'start_date' => $dates['start_date'], 'end_date' => $dates['end_date'],
                'generated_at' => CarbonImmutable::now('Asia/Bangkok')->toIso8601String(),
                'data' => $report->read($dates['start_date'], $dates['end_date']),
            ];
        });
    }

    private function unavailable(\Throwable $e)
    {
        // Do not log SQL bindings or raw database messages on this public report.
        $sqlState = (string) $e->getCode();
        Log::warning('Service statistics unavailable.', ['exception' => get_class($e), 'sqlstate' => preg_match('/^[A-Z0-9]{5}$/', $sqlState) ? $sqlState : null]);
        $message = $sqlState === '57014'
            ? 'ฐานข้อมูลใช้เวลาคำนวณเกินกำหนด กรุณาลดช่วงวันที่แล้วลองใหม่'
            : 'ยังโหลดสถิติไม่ได้ กรุณาลองใหม่หรือตรวจการเชื่อมต่อฐานข้อมูล หรือไฟล์เทมเพลต Excel';
        return response()->json(['ok' => false, 'message' => $message], 503)->header('Cache-Control', 'private, no-store');
    }
}
