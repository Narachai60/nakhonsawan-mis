<?php

namespace App\Http\Controllers;

use App\Services\QueueFlowService;
use App\Services\QueueFlowWorkbook;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

class QueueFlowController extends Controller
{
    private QueueFlowService $service;

    public function __construct(QueueFlowService $service)
    {
        $this->service = $service;
    }

    public function index(Request $request)
    {
        $filters = $this->service->normalizeFilters($request->query());

        return view('queue-flow.index', [
            'startDate' => $filters['start_date'],
            'endDate' => $filters['end_date'],
            'filters' => $filters,
            'sla' => $this->service->getSlaConfig(),
        ]);
    }

    public function data(Request $request)
    {
        try {
            $report = $this->service->getAnalyticsReport(
                $request->query(),
                $request->boolean('refresh')
            );

            return response()->json($report)
                ->header('Cache-Control', 'private, no-store');
        } catch (\Throwable $e) {
            Log::error('Queue flow analytics error', [
                'message' => $e->getMessage(),
                'file' => $e->getFile(),
                'line' => $e->getLine(),
            ]);

            return response()->json([
                'ok' => false,
                'message' => 'เกิดข้อผิดพลาดในการโหลดข้อมูลวิเคราะห์เวลารอคอยทั้งระบบ',
            ], 500);
        }
    }

    public function visits(Request $request)
    {
        try {
            $payload = $this->service->getVisits($request->query());

            return response()->json($payload)
                ->header('Cache-Control', 'private, no-store');
        } catch (\Throwable $e) {
            Log::error('Queue flow visits error', [
                'message' => $e->getMessage(),
                'file' => $e->getFile(),
                'line' => $e->getLine(),
            ]);

            return response()->json([
                'ok' => false,
                'message' => 'เกิดข้อผิดพลาดในการโหลดรายการ Visit',
            ], 500);
        }
    }

    public function visitTimeline(string $visitToken)
    {
        try {
            $timeline = $this->service->getVisitTimeline($visitToken);
            if ($timeline === null) {
                return response()->json([
                    'ok' => false,
                    'message' => 'ไม่พบข้อมูล Visit หรือรหัสอ้างอิงหมดอายุ กรุณารีเฟรชตารางแล้วลองใหม่',
                ], 404)->header('Cache-Control', 'private, no-store');
            }

            return response()->json($timeline)
                ->header('Cache-Control', 'private, no-store');
        } catch (\Throwable $e) {
            Log::error('Queue flow visit timeline error', [
                'message' => $e->getMessage(),
                'file' => $e->getFile(),
                'line' => $e->getLine(),
            ]);

            return response()->json([
                'ok' => false,
                'message' => 'เกิดข้อผิดพลาดในการโหลด Timeline ของ Visit',
            ], 500);
        }
    }

    public function export(Request $request, QueueFlowWorkbook $workbook)
    {
        $path = null;
        try {
            $report = $this->service->getAnalyticsReport($request->query());
            $directory = storage_path('app');
            if (!is_dir($directory) && !mkdir($directory, 0700, true) && !is_dir($directory)) {
                throw new \RuntimeException('Cannot prepare queue-flow export directory.');
            }
            $path = tempnam($directory, 'queue_flow_');
            if ($path === false) {
                throw new \RuntimeException('Cannot prepare queue-flow export file.');
            }

            $workbook->write($report, $path);
            $start = $report['filters']['start_date'];
            $end = $report['filters']['end_date'];
            $depSuffix = ($report['filters']['depcode'] ?? 'all') !== 'all'
                ? '_dep-' . $report['filters']['depcode']
                : '';

            return response()->download($path, "queue-flow{$depSuffix}_{$start}_{$end}.xlsx", [
                'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
                'Cache-Control' => 'private, no-store',
                'X-Content-Type-Options' => 'nosniff',
            ])->deleteFileAfterSend(true);
        } catch (\Throwable $e) {
            if (is_string($path) && is_file($path)) {
                unlink($path);
            }
            Log::error('Queue flow Excel export failed', [
                'exception' => get_class($e),
                'message' => $e->getMessage(),
                'code' => (string) $e->getCode(),
            ]);

            return response()->json([
                'ok' => false,
                'message' => 'ดาวน์โหลด Excel ไม่สำเร็จ กรุณาลองใหม่',
            ], 500);
        }
    }
}
