<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Services\QueueFlowErService;
use App\Services\QueueFlowErWorkbook;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;

class QueueFlowErController extends Controller
{
    private QueueFlowErService $service;

    public function __construct(QueueFlowErService $service)
    {
        $this->service = $service;
    }

    public function data(Request $request)
    {
        try {
            $bypassCache = false;
            if ($request->boolean('refresh')) {
                $filters = $this->service->normalizeFilters($request->query());
                $cdKey = 'queue_flow_er_refresh_cd:' . md5(json_encode($filters));
                $bypassCache = Cache::store('file')->add($cdKey, 1, 15);
            }

            $report = $this->service->getAnalyticsReport($request->query(), $bypassCache);

            return response()->json($report, 200, [], JSON_INVALID_UTF8_SUBSTITUTE)
                ->header('Cache-Control', 'private, no-store');
        } catch (\Throwable $e) {
            Log::error('Queue flow ER analytics error', [
                'exception' => get_class($e),
                'message' => $e->getMessage(),
                'file' => $e->getFile(),
                'line' => $e->getLine(),
            ]);

            return response()->json([
                'ok' => false,
                'message' => 'เกิดข้อผิดพลาดในการโหลดข้อมูลวิเคราะห์ห้องฉุกเฉิน (ER อุ่นใจ)',
            ], 500, [], JSON_INVALID_UTF8_SUBSTITUTE)->header('Cache-Control', 'private, no-store');
        }
    }

    public function visits(Request $request)
    {
        try {
            $payload = $this->service->getVisits($request->query());

            return response()->json($payload, 200, [], JSON_INVALID_UTF8_SUBSTITUTE)
                ->header('Cache-Control', 'private, no-store');
        } catch (\Throwable $e) {
            Log::error('Queue flow ER visits error', [
                'exception' => get_class($e),
                'message' => $e->getMessage(),
                'file' => $e->getFile(),
                'line' => $e->getLine(),
            ]);

            return response()->json([
                'ok' => false,
                'message' => 'เกิดข้อผิดพลาดในการโหลดรายการเคสห้องฉุกเฉิน',
            ], 500, [], JSON_INVALID_UTF8_SUBSTITUTE)->header('Cache-Control', 'private, no-store');
        }
    }

    public function visitTimeline(string $visitToken)
    {
        try {
            $timeline = $this->service->getVisitTimeline($visitToken);
            if ($timeline === null) {
                return response()->json([
                    'ok' => false,
                    'message' => 'ไม่พบข้อมูลเคส ER หรือรหัสอ้างอิงหมดอายุ กรุณารีเฟรชตารางแล้วลองใหม่',
                ], 404, [], JSON_INVALID_UTF8_SUBSTITUTE)->header('Cache-Control', 'private, no-store');
            }

            return response()->json($timeline, 200, [], JSON_INVALID_UTF8_SUBSTITUTE)
                ->header('Cache-Control', 'private, no-store');
        } catch (\Throwable $e) {
            Log::error('Queue flow ER visit timeline error', [
                'exception' => get_class($e),
                'message' => $e->getMessage(),
                'file' => $e->getFile(),
                'line' => $e->getLine(),
            ]);

            return response()->json([
                'ok' => false,
                'message' => 'เกิดข้อผิดพลาดในการโหลดไทม์ไลน์เคส ER',
            ], 500, [], JSON_INVALID_UTF8_SUBSTITUTE)->header('Cache-Control', 'private, no-store');
        }
    }

    public function export(Request $request, QueueFlowErWorkbook $workbook)
    {
        $path = null;
        try {
            $report = $this->service->getAnalyticsReport($request->query());
            $directory = storage_path('app');
            if (!is_dir($directory) && !mkdir($directory, 0700, true) && !is_dir($directory)) {
                throw new \RuntimeException('Cannot prepare queue-flow ER export directory.');
            }
            $path = tempnam($directory, 'queue_flow_er_');
            if ($path === false) {
                throw new \RuntimeException('Cannot prepare queue-flow ER export file.');
            }

            $workbook->write($report, $path);
            $start = preg_replace('/[^0-9\-]/', '', (string) ($report['filters']['start_date'] ?? date('Y-m-d')));
            $end = preg_replace('/[^0-9\-]/', '', (string) ($report['filters']['end_date'] ?? date('Y-m-d')));
            $scope = preg_replace('/[^a-zA-Z0-9_\-]/', '', (string) ($report['filters']['esi_scope'] ?? 'all'));
            $scopeSuffix = $scope !== 'all' && $scope !== '' ? "_esi-{$scope}" : '';

            return response()->download($path, "queue-flow-er{$scopeSuffix}_{$start}_{$end}.xlsx", [
                'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
                'Cache-Control' => 'private, no-store',
                'X-Content-Type-Options' => 'nosniff',
            ])->deleteFileAfterSend(true);
        } catch (\Throwable $e) {
            if (is_string($path) && is_file($path)) {
                @unlink($path);
            }
            Log::error('Queue flow ER Excel export failed', [
                'exception' => get_class($e),
                'message' => $e->getMessage(),
                'code' => (string) $e->getCode(),
            ]);

            return response()->json([
                'ok' => false,
                'message' => 'ดาวน์โหลดไฟล์ Excel ห้องฉุกเฉินไม่สำเร็จ กรุณาลองใหม่',
            ], 500, [], JSON_INVALID_UTF8_SUBSTITUTE)->header('Cache-Control', 'private, no-store');
        }
    }
}
