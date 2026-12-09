<?php

namespace App\Http\Controllers;

use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class AnnualLabOrderController extends Controller
{
    /*
     * HOSxP PostgreSQL
     */
    private string $connection = 'pgsql';

    public function index(Request $request)
    {
        $fiscalYear = $this->safeFiscalYear(
            $request->query('fiscal_year'),
            $this->currentFiscalYear()
        );

        return view('lab.annual-order', [
            'fiscalYear' => $fiscalYear,
            'fiscalYears' => $this->fiscalYears(),
        ]);
    }

    public function data(Request $request)
    {
        try {
            $fiscalYear = $this->safeFiscalYear(
                $request->query('fiscal_year'),
                $this->currentFiscalYear()
            );

            [$startDate, $endDate] = $this->fiscalYearRange($fiscalYear);

            $cacheKey = 'annual_lab_order_' . md5(
                $this->connection . '_' . $fiscalYear . '_' . $startDate . '_' . $endDate
            );

            $dashboard = Cache::remember(
                $cacheKey,
                now()->addSeconds(120),
                function () use ($startDate, $endDate) {
                    /*
                     * รัน SQL เพียงครั้งเดียว แล้วคำนวณสถิติ/กราฟด้วย PHP
                     * ลดภาระฐานข้อมูลเมื่อเทียบกับการยิง SQL หลายชุด
                     */
                    $rows = $this->rowsToArray(
                        DB::connection($this->connection)->select(
                            $this->annualLabSql(),
                            [
                                'start_date' => $startDate,
                                'end_date' => $endDate,
                            ]
                        )
                    );

                    return $this->buildDashboardData($rows);
                }
            );

            return response()->json([
                'ok' => true,

                'filters' => [
                    'fiscal_year' => $fiscalYear,
                    'start_date' => $startDate,
                    'end_date' => $endDate,
                    'period_text' => $this->fiscalPeriodText($fiscalYear),
                    'updated_at' => Carbon::now('Asia/Bangkok')
                        ->format('d/m/Y H:i:s'),
                ],

                'summary' => $dashboard['summary'],
                'monthly' => $dashboard['monthly'],
                'top_items' => $dashboard['top_items'],
                'top_costs' => $dashboard['top_costs'],
                'details' => $dashboard['details'],
            ]);
        } catch (\Throwable $e) {
            Log::error('Annual lab order dashboard error', [
                'message' => $e->getMessage(),
                'file' => $e->getFile(),
                'line' => $e->getLine(),
            ]);

            return response()->json([
                'ok' => false,
                'message' => 'เกิดข้อผิดพลาดในการโหลดรายงานการสั่ง Lab รายปี',
                'error' => $e->getMessage(),
            ], 500);
        }
    }

    private function currentFiscalYear(): int
    {
        $now = Carbon::now('Asia/Bangkok');

        /*
         * ปีงบประมาณไทยเริ่ม 1 ต.ค.
         * ตัวอย่าง: 1 ต.ค. 2025 - 30 ก.ย. 2026 = ปีงบประมาณ 2569
         */
        return $now->month >= 10
            ? $now->year + 544
            : $now->year + 543;
    }

    private function safeFiscalYear(?string $fiscalYear, int $fallback): int
    {
        $year = (int) $fiscalYear;

        /*
         * จำกัดช่วงเพื่อกัน query จาก input แปลก ๆ
         */
        if ($year < 2500 || $year > 2700) {
            return $fallback;
        }

        return $year;
    }

    private function fiscalYearRange(int $fiscalYear): array
    {
        /*
         * FY 2569 => Start 2025-10-01 / End 2026-09-30
         */
        $startYearCE = $fiscalYear - 544;

        return [
            Carbon::create($startYearCE, 10, 1, 0, 0, 0, 'Asia/Bangkok')
                ->toDateString(),

            Carbon::create($startYearCE + 1, 9, 30, 0, 0, 0, 'Asia/Bangkok')
                ->toDateString(),
        ];
    }

    private function fiscalPeriodText(int $fiscalYear): string
    {
        [$startDate, $endDate] = $this->fiscalYearRange($fiscalYear);

        return sprintf(
            '1 ต.ค. %s - 30 ก.ย. %s',
            Carbon::parse($startDate)->year + 543,
            Carbon::parse($endDate)->year + 543
        );
    }

    private function fiscalYears(): array
    {
        $current = $this->currentFiscalYear();
        $years = [];

        /*
         * แสดงย้อนหลัง 5 ปี และล่วงหน้า 1 ปี
         */
        for ($year = $current + 1; $year >= $current - 5; $year--) {
            $years[] = $year;
        }

        return $years;
    }

    private function rowsToArray(array $rows): array
    {
        return collect($rows)
            ->map(fn ($row) => (array) $row)
            ->values()
            ->all();
    }

    /*
     |--------------------------------------------------------------------------
     | Annual Lab SQL
     |--------------------------------------------------------------------------
     |
     | ปรับจาก Query ที่ผู้ใช้ให้มา:
     | - ใช้ช่วงปีงบประมาณ ต.ค. - ก.ย.
     | - ใช้ half-open range เพื่อยังใช้ index ของ lh.order_date ได้ดีเมื่อ field เป็น timestamp
     | - แก้ GROUP BY เดิมที่ใช้ li.service_price เป็น li.service_cost
     | - GROUP BY ต่อรายการ Lab เพียงหนึ่งบรรทัด
     |
     | หมายเหตุ:
     | unit_cost ใช้ MAX(service_cost) เพราะ lab_items_code หนึ่งรหัสโดยทั่วไปมีต้นทุนเดียว
     | total_cost ใช้ SUM(service_cost) เพื่อรองรับกรณีต้นทุนเปลี่ยนระหว่างปี
     */

    private function annualLabSql(): string
    {
        return <<<'SQL'
SELECT
    TRIM(li.lab_items_code::text) AS lab_items_code,

    COALESCE(
        NULLIF(TRIM(li.lab_items_name), ''),
        'ไม่ระบุรายการ Lab'
    ) AS lab_items_name,

    SUM(
        CASE WHEN EXTRACT(MONTH FROM lh.order_date) = 10 THEN 1 ELSE 0 END
    ) AS oct_count,

    SUM(
        CASE WHEN EXTRACT(MONTH FROM lh.order_date) = 11 THEN 1 ELSE 0 END
    ) AS nov_count,

    SUM(
        CASE WHEN EXTRACT(MONTH FROM lh.order_date) = 12 THEN 1 ELSE 0 END
    ) AS dec_count,

    SUM(
        CASE WHEN EXTRACT(MONTH FROM lh.order_date) = 1 THEN 1 ELSE 0 END
    ) AS jan_count,

    SUM(
        CASE WHEN EXTRACT(MONTH FROM lh.order_date) = 2 THEN 1 ELSE 0 END
    ) AS feb_count,

    SUM(
        CASE WHEN EXTRACT(MONTH FROM lh.order_date) = 3 THEN 1 ELSE 0 END
    ) AS mar_count,

    SUM(
        CASE WHEN EXTRACT(MONTH FROM lh.order_date) = 4 THEN 1 ELSE 0 END
    ) AS apr_count,

    SUM(
        CASE WHEN EXTRACT(MONTH FROM lh.order_date) = 5 THEN 1 ELSE 0 END
    ) AS may_count,

    SUM(
        CASE WHEN EXTRACT(MONTH FROM lh.order_date) = 6 THEN 1 ELSE 0 END
    ) AS jun_count,

    SUM(
        CASE WHEN EXTRACT(MONTH FROM lh.order_date) = 7 THEN 1 ELSE 0 END
    ) AS jul_count,

    SUM(
        CASE WHEN EXTRACT(MONTH FROM lh.order_date) = 8 THEN 1 ELSE 0 END
    ) AS aug_count,

    SUM(
        CASE WHEN EXTRACT(MONTH FROM lh.order_date) = 9 THEN 1 ELSE 0 END
    ) AS sep_count,

    COUNT(*) AS total_count,

    ROUND(
        COALESCE(MAX(li.service_cost), 0)::numeric,
        2
    ) AS unit_cost,

    ROUND(
        COALESCE(SUM(li.service_cost), 0)::numeric,
        2
    ) AS total_cost

FROM lab_head lh

JOIN lab_order lo
    ON lh.lab_order_number = lo.lab_order_number

JOIN lab_items li
    ON lo.lab_items_code = li.lab_items_code

WHERE lh.order_date >= CAST(:start_date AS date)
  AND lh.order_date < (CAST(:end_date AS date) + INTERVAL '1 day')

GROUP BY
    li.lab_items_code,
    li.lab_items_name

ORDER BY
    li.lab_items_name ASC
SQL;
    }

    private function buildDashboardData(array $rows): array
    {
        $months = [
            ['key' => 'oct_count', 'month_no' => 10, 'label' => 'ต.ค.'],
            ['key' => 'nov_count', 'month_no' => 11, 'label' => 'พ.ย.'],
            ['key' => 'dec_count', 'month_no' => 12, 'label' => 'ธ.ค.'],
            ['key' => 'jan_count', 'month_no' => 1, 'label' => 'ม.ค.'],
            ['key' => 'feb_count', 'month_no' => 2, 'label' => 'ก.พ.'],
            ['key' => 'mar_count', 'month_no' => 3, 'label' => 'มี.ค.'],
            ['key' => 'apr_count', 'month_no' => 4, 'label' => 'เม.ย.'],
            ['key' => 'may_count', 'month_no' => 5, 'label' => 'พ.ค.'],
            ['key' => 'jun_count', 'month_no' => 6, 'label' => 'มิ.ย.'],
            ['key' => 'jul_count', 'month_no' => 7, 'label' => 'ก.ค.'],
            ['key' => 'aug_count', 'month_no' => 8, 'label' => 'ส.ค.'],
            ['key' => 'sep_count', 'month_no' => 9, 'label' => 'ก.ย.'],
        ];

        $details = collect($rows)
            ->map(function (array $row) use ($months) {
                foreach ($months as $month) {
                    $row[$month['key']] = (int) ($row[$month['key']] ?? 0);
                }

                $row['total_count'] = (int) ($row['total_count'] ?? 0);
                $row['unit_cost'] = (float) ($row['unit_cost'] ?? 0);
                $row['total_cost'] = (float) ($row['total_cost'] ?? 0);

                return $row;
            })
            ->sortBy('lab_items_name', SORT_NATURAL | SORT_FLAG_CASE)
            ->values();

        $monthly = collect($months)
            ->map(function (array $month) use ($details) {
                $count = $details->sum($month['key']);

                /*
                 * ต้นทุนรายเดือนคำนวณจากจำนวนสั่งในเดือน x unit_cost
                 * ถ้าต้นทุนเปลี่ยนกลางปี total_cost รายเดือนอาจต่างจากต้นทุนจริงเล็กน้อย
                 */
                $cost = $details->sum(function (array $row) use ($month) {
                    return ((float) $row['unit_cost']) * ((int) $row[$month['key']]);
                });

                return [
                    'month_no' => $month['month_no'],
                    'month_label' => $month['label'],
                    'order_count' => (int) $count,
                    'total_cost' => round((float) $cost, 2),
                ];
            })
            ->values();

        $totalOrders = (int) $details->sum('total_count');
        $totalCost = (float) $details->sum('total_cost');

        $topItem = $details
            ->sortByDesc('total_count')
            ->first();

        $maxMonth = $monthly
            ->sortByDesc('order_count')
            ->first();

        return [
            'summary' => [
                'order_count' => $totalOrders,
                'item_count' => $details->count(),
                'total_cost' => round($totalCost, 2),
                'top_item_name' => $topItem['lab_items_name'] ?? '-',
                'top_item_count' => (int) ($topItem['total_count'] ?? 0),
                'max_month_name' => $maxMonth['month_label'] ?? '-',
                'max_month_count' => (int) ($maxMonth['order_count'] ?? 0),
            ],

            'monthly' => $monthly,

            'top_items' => $details
                ->sortByDesc('total_count')
                ->take(10)
                ->values()
                ->all(),

            'top_costs' => $details
                ->sortByDesc('total_cost')
                ->take(10)
                ->values()
                ->all(),

            'details' => $details->values()->all(),
        ];
    }
}
