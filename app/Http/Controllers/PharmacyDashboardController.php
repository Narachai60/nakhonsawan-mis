<?php

namespace App\Http\Controllers;

use App\Services\PharmacyDashboardService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

class PharmacyDashboardController extends Controller
{
    public function __construct(
        private PharmacyDashboardService $service
    ) {
    }

    public function index(Request $request)
    {
        $filters = $this->service->normalizeFilters($request->all());

        return view('pharmacy.index', [
            'startDate' => $filters['start_date'],
            'endDate' => $filters['end_date'],
            'yearMode' => $filters['year_mode'],
        ]);
    }

    public function data(Request $request): JsonResponse
    {
        try {
            $payload = $this->service->getDashboardData($request->all());

            return response()->json([
                'ok' => true,
                'data' => $payload,
            ]);
        } catch (Throwable $e) {
            Log::error('Pharmacy dashboard data error', [
                'message' => $e->getMessage(),
                'file' => $e->getFile(),
                'line' => $e->getLine(),
            ]);

            return response()->json([
                'ok' => false,
                'message' => 'ไม่สามารถโหลดข้อมูลผลงานเภสัชกรรมได้ กรุณาตรวจสอบการเชื่อมต่อฐานข้อมูล HOSxP',
            ], 500);
        }
    }

    public function export(Request $request): StreamedResponse
    {
        $payload = $this->service->getDashboardData($request->all());
        $filename = 'pharmacy-summary-' . $payload['filters']['start_date'] . '-to-' . $payload['filters']['end_date'] . '.csv';

        return response()->streamDownload(function () use ($payload) {
            $out = fopen('php://output', 'w');
            // UTF-8 BOM for Thai Excel compatibility
            fwrite($out, "\xEF\xBB\xBF");

            fputcsv($out, ['สรุปผลงานเภสัชกรรม (OPD & IPD)']);
            fputcsv($out, ['ช่วงวันที่', $payload['filters']['start_date'], 'ถึง', $payload['filters']['end_date']]);
            fputcsv($out, []);

            // Section 1: OPD Yearly
            fputcsv($out, ['1. ผู้ป่วยนอก (OPD) — ใบสั่งยาและขนานยา']);
            fputcsv($out, ['ปี พ.ศ.', 'ใบสั่งยา (VN ที่มียา)', 'ผู้ป่วย (HN)', 'รายการยา (บรรทัด)', 'ขนานยาแบบซ้ำ (ต่อใบสั่งยา)', 'ขนานยาไม่ซ้ำ (ชนิดยา)', 'เฉลี่ยรายการ/ใบสั่งยา']);
            foreach ($payload['opd_yearly'] as $r) {
                fputcsv($out, [$r['byear'], $r['rx_sheets'], $r['patients'], $r['drug_lines'], $r['drug_items_dup'], $r['drug_items'], $r['avg_lines_per_rx']]);
            }
            fputcsv($out, []);

            // Section 2: IPD Admit & Bed-Days
            fputcsv($out, ['2. ผู้ป่วยใน (IPD) — จำนวนคน Admit และวันนอน']);
            fputcsv($out, ['ปี พ.ศ.', 'ผู้ป่วย (HN)', 'จำนวนครั้ง Admit (AN)', 'วันนอนรวม (Bed-Days)', 'วันนอนเฉลี่ย (ALOS)', 'ยังนอนอยู่ (Still Admit)']);
            foreach ($payload['ipd_admit_yearly'] as $r) {
                fputcsv($out, [$r['byear'], $r['patients'], $r['admits'], $r['bed_days'], $r['avg_los'], $r['still_admit']]);
            }
            fputcsv($out, []);

            // Section 3: IPD Rx
            fputcsv($out, ['3. ผู้ป่วยใน (IPD) — ใบสั่งยาและขนานยา']);
            fputcsv($out, ['ปี พ.ศ.', 'AN ที่มียา', 'ใบสั่งยา (AN + วันสั่งยา)', 'รายการยา (บรรทัด)', 'ขนานยาแบบซ้ำ (ต่อใบสั่งยา)', 'ขนานยาไม่ซ้ำ (ชนิดยา)', 'เฉลี่ยรายการ/ใบสั่งยา', 'ใบสั่งยา/AN']);
            foreach ($payload['ipd_rx_yearly'] as $r) {
                fputcsv($out, [$r['byear'], $r['an_with_drugs'], $r['rx_sheets'], $r['drug_lines'], $r['drug_items_dup'], $r['drug_items'], $r['avg_lines_per_rx'], $r['avg_rx_per_an']]);
            }

            fclose($out);
        }, $filename, [
            'Content-Type' => 'text/csv; charset=UTF-8',
        ]);
    }
}
