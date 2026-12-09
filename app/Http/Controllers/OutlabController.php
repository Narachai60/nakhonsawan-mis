<?php

namespace App\Http\Controllers;

use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class OutlabController extends Controller
{
    /*
     * HOSxP PostgreSQL
     */
    private string $connection = 'pgsql';

    public function index(Request $request)
    {
        $currentFiscalYear = $this->currentFiscalYear();

        $fiscalYear = $this->safeFiscalYear(
            $request->query('fiscal_year'),
            $currentFiscalYear
        );

        return view('lab.outlab', [
            'fiscalYear' => $fiscalYear,
            'currentFiscalYear' => $currentFiscalYear,
            'fiscalYears' => $this->fiscalYears(),
        ]);
    }

    public function data(Request $request)
    {
        try {
            $currentFiscalYear = $this->currentFiscalYear();

            $fiscalYear = $this->safeFiscalYear(
                $request->query('fiscal_year'),
                $currentFiscalYear
            );

            [$startDate, $endDate] = $this->fiscalYearRange($fiscalYear);

            $bindings = [
                'start_date' => $startDate,
                'end_date' => $endDate,
            ];

            /*
             * Cache 5 นาที:
             * - ลดการ query ซ้ำจากผู้ใช้หลายคน
             * - หากต้องการรีเฟรชทันที ให้รัน php artisan cache:clear
             */
            $cacheKey = 'outlab_dashboard_v1_' . md5(
                $this->connection . '_' . $fiscalYear . '_' . $startDate . '_' . $endDate
            );

            $dashboard = Cache::remember(
                $cacheKey,
                now()->addMinutes(5),
                function () use ($bindings) {
                    /*
                     * ทุก query ดึงเฉพาะข้อมูลเชิงสถิติ
                     * ไม่มี CID, HN, VN, AN, ชื่อผู้ป่วย หรือข้อมูลระบุตัวบุคคล
                     */
                    $detailRows = $this->rowsToArray(
                        DB::connection($this->connection)->select(
                            $this->detailSql(),
                            $bindings
                        )
                    );

                    $monthlyRows = $this->rowsToArray(
                        DB::connection($this->connection)->select(
                            $this->monthlySql(),
                            $bindings
                        )
                    );

                    $patientTypeRows = $this->rowsToArray(
                        DB::connection($this->connection)->select(
                            $this->patientTypeSql(),
                            $bindings
                        )
                    );

                    $pttypeRows = $this->rowsToArray(
                        DB::connection($this->connection)->select(
                            $this->pttypeSql(),
                            $bindings
                        )
                    );

                    $formRows = $this->rowsToArray(
                        DB::connection($this->connection)->select(
                            $this->formSql(),
                            $bindings
                        )
                    );

                    return $this->buildDashboardData(
                        $detailRows,
                        $monthlyRows,
                        $patientTypeRows,
                        $pttypeRows,
                        $formRows
                    );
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
                'patient_types' => $dashboard['patient_types'],
                'pttypes' => $dashboard['pttypes'],
                'forms' => $dashboard['forms'],
                'top_items' => $dashboard['top_items'],
                'top_values' => $dashboard['top_values'],
                'details' => $dashboard['details'],
            ]);
        } catch (\Throwable $e) {
            Log::error('Outlab dashboard error', [
                'message' => $e->getMessage(),
                'file' => $e->getFile(),
                'line' => $e->getLine(),
            ]);

            return response()->json([
                'ok' => false,
                'message' => 'เกิดข้อผิดพลาดในการโหลดรายงานยอดการสั่ง Lab นอก',
                'error' => $e->getMessage(),
            ], 500);
        }
    }

    /*
     |--------------------------------------------------------------------------
     | ปีงบประมาณ
     |--------------------------------------------------------------------------
     | ปีงบประมาณไทยเริ่ม 1 ตุลาคม
     | ตัวอย่าง:
     | FY 2569 = 1 ต.ค. 2568 ถึง 30 ก.ย. 2569
     */

    private function currentFiscalYear(): int
    {
        $now = Carbon::now('Asia/Bangkok');

        return $now->month >= 10
            ? $now->year + 544
            : $now->year + 543;
    }

    private function safeFiscalYear(?string $fiscalYear, int $fallback): int
    {
        $year = (int) $fiscalYear;

        if ($year < 2500 || $year > 2700) {
            return $fallback;
        }

        return $year;
    }

    private function fiscalYearRange(int $fiscalYear): array
    {
        $startYearCE = $fiscalYear - 544;

        $startDate = Carbon::create(
            $startYearCE,
            10,
            1,
            0,
            0,
            0,
            'Asia/Bangkok'
        )->toDateString();

        $endDate = Carbon::create(
            $startYearCE + 1,
            9,
            30,
            0,
            0,
            0,
            'Asia/Bangkok'
        )->toDateString();

        return [$startDate, $endDate];
    }

    private function fiscalPeriodText(int $fiscalYear): string
    {
        [$startDate, $endDate] = $this->fiscalYearRange($fiscalYear);

        return sprintf(
            '1 ต.ค. %d - 30 ก.ย. %d',
            Carbon::parse($startDate)->year + 543,
            Carbon::parse($endDate)->year + 543
        );
    }

    private function fiscalYears(): array
    {
        $current = $this->currentFiscalYear();
        $years = [];

        /*
         * เลือกได้ย้อนหลัง 5 ปี และล่วงหน้า 1 ปี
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
     | Base SQL
     |--------------------------------------------------------------------------
     |
     | คัดเฉพาะ Lab นอก จาก:
     |   lab_head.form_name ILIKE '%OUTLAB%'
     |
     | ไม่มีการ join patient และไม่มีการ select ข้อมูลผู้ป่วยรายบุคคล
     |
     | 1 แถวใน base = 1 รายการ Lab ที่ถูกสั่ง (lab_order 1 record)
     */

    private function baseCteSql(): string
    {
        return <<<'SQL'
WITH base AS (
    SELECT
        lh.order_date::date AS order_date,

        DATE_TRUNC('month', lh.order_date)::date AS month_date,

        COALESCE(
            NULLIF(TRIM(lh.form_name), ''),
            'ไม่ระบุชื่อฟอร์ม'
        ) AS form_name,

        COALESCE(
            NULLIF(TRIM(lo.lab_items_code::text), ''),
            NULLIF(TRIM(li.lab_items_code::text), ''),
            'ไม่ระบุรหัส'
        ) AS lab_items_code,

        COALESCE(
            NULLIF(TRIM(lo.lab_items_name_ref), ''),
            NULLIF(TRIM(li.lab_items_name), ''),
            'ไม่ระบุรายการ Lab'
        ) AS lab_items_name,

        COALESCE(li.service_price, 0)::numeric AS service_price,

        CASE
            WHEN ovst.an IS NULL THEN 'ผู้ป่วยนอก'
            ELSE 'ผู้ป่วยใน'
        END AS patient_type,

        COALESCE(
            NULLIF(TRIM(pt."name"), ''),
            'ไม่ระบุสิทธิ'
        ) AS pttype_name

    FROM lab_head lh

    JOIN lab_order lo
        ON lo.lab_order_number = lh.lab_order_number

    LEFT JOIN lab_items li
        ON li.lab_items_code = lo.lab_items_code

    LEFT JOIN ovst
        ON ovst.vn = lh.vn

    LEFT JOIN pttype pt
        ON pt.pttype = ovst.pttype

    WHERE lh.order_date >= CAST(:start_date AS date)
      AND lh.order_date < (CAST(:end_date AS date) + INTERVAL '1 day')
      AND COALESCE(lh.form_name, '') ILIKE '%OUTLAB%'
)
SQL;
    }

    /*
     |--------------------------------------------------------------------------
     | รายละเอียดรายรายการ Lab: Pivot 12 เดือน ปีงบประมาณ
     |--------------------------------------------------------------------------
     |
     | total_value = ผลรวม service_price ของรายการที่สั่งจริง
     | avg_unit_price = ราคาเฉลี่ยต่อรายการในช่วงที่เลือก
     |
     | ใช้ AVG แทน MAX เพื่อรองรับกรณี service_price เปลี่ยนกลางปี
     */

    private function detailSql(): string
    {
        return $this->baseCteSql() . <<<'SQL'
SELECT
    lab_items_code,
    lab_items_name,

    COALESCE(SUM(CASE WHEN EXTRACT(MONTH FROM order_date) = 10 THEN 1 ELSE 0 END), 0) AS oct_count,
    COALESCE(SUM(CASE WHEN EXTRACT(MONTH FROM order_date) = 11 THEN 1 ELSE 0 END), 0) AS nov_count,
    COALESCE(SUM(CASE WHEN EXTRACT(MONTH FROM order_date) = 12 THEN 1 ELSE 0 END), 0) AS dec_count,
    COALESCE(SUM(CASE WHEN EXTRACT(MONTH FROM order_date) = 1 THEN 1 ELSE 0 END), 0) AS jan_count,
    COALESCE(SUM(CASE WHEN EXTRACT(MONTH FROM order_date) = 2 THEN 1 ELSE 0 END), 0) AS feb_count,
    COALESCE(SUM(CASE WHEN EXTRACT(MONTH FROM order_date) = 3 THEN 1 ELSE 0 END), 0) AS mar_count,
    COALESCE(SUM(CASE WHEN EXTRACT(MONTH FROM order_date) = 4 THEN 1 ELSE 0 END), 0) AS apr_count,
    COALESCE(SUM(CASE WHEN EXTRACT(MONTH FROM order_date) = 5 THEN 1 ELSE 0 END), 0) AS may_count,
    COALESCE(SUM(CASE WHEN EXTRACT(MONTH FROM order_date) = 6 THEN 1 ELSE 0 END), 0) AS jun_count,
    COALESCE(SUM(CASE WHEN EXTRACT(MONTH FROM order_date) = 7 THEN 1 ELSE 0 END), 0) AS jul_count,
    COALESCE(SUM(CASE WHEN EXTRACT(MONTH FROM order_date) = 8 THEN 1 ELSE 0 END), 0) AS aug_count,
    COALESCE(SUM(CASE WHEN EXTRACT(MONTH FROM order_date) = 9 THEN 1 ELSE 0 END), 0) AS sep_count,

    COUNT(*) AS total_count,

    ROUND(
        COALESCE(AVG(service_price), 0)::numeric,
        2
    ) AS avg_unit_price,

    ROUND(
        COALESCE(SUM(service_price), 0)::numeric,
        2
    ) AS total_value

FROM base

GROUP BY
    lab_items_code,
    lab_items_name

ORDER BY
    lab_items_name ASC
SQL;
    }

    private function monthlySql(): string
    {
        return $this->baseCteSql() . <<<'SQL'
SELECT
    month_date::text AS period_sort,

    EXTRACT(MONTH FROM month_date)::int AS month_no,

    COUNT(*) AS order_count,

    ROUND(
        COALESCE(SUM(service_price), 0)::numeric,
        2
    ) AS total_value

FROM base

GROUP BY month_date

ORDER BY month_date
SQL;
    }

    private function patientTypeSql(): string
    {
        return $this->baseCteSql() . <<<'SQL'
SELECT
    patient_type,

    COUNT(*) AS order_count,

    ROUND(
        COALESCE(SUM(service_price), 0)::numeric,
        2
    ) AS total_value

FROM base

GROUP BY patient_type

ORDER BY
    order_count DESC,
    patient_type ASC
SQL;
    }

    private function pttypeSql(): string
    {
        return $this->baseCteSql() . <<<'SQL'
SELECT
    pttype_name,

    COUNT(*) AS order_count,

    ROUND(
        COALESCE(SUM(service_price), 0)::numeric,
        2
    ) AS total_value

FROM base

GROUP BY pttype_name

ORDER BY
    total_value DESC,
    pttype_name ASC

LIMIT 10
SQL;
    }

    private function formSql(): string
    {
        return $this->baseCteSql() . <<<'SQL'
SELECT
    form_name,

    COUNT(*) AS order_count,

    ROUND(
        COALESCE(SUM(service_price), 0)::numeric,
        2
    ) AS total_value

FROM base

GROUP BY form_name

ORDER BY
    total_value DESC,
    form_name ASC

LIMIT 10
SQL;
    }

    /*
     |--------------------------------------------------------------------------
     | รวมข้อมูลสำหรับ Dashboard ด้วย PHP
     |--------------------------------------------------------------------------
     |
     | ลดจำนวน SQL เพิ่มเติม:
     | - KPI
     | - Top items by count
     | - Top items by value
     | คำนวณจาก detailRows ที่ aggregate แล้ว
     */

    private function buildDashboardData(
        array $detailRows,
        array $monthlyRows,
        array $patientTypeRows,
        array $pttypeRows,
        array $formRows
    ): array {
        $fiscalMonths = [
            ['key' => 'oct_count', 'month_no' => 10, 'month_label' => 'ต.ค.'],
            ['key' => 'nov_count', 'month_no' => 11, 'month_label' => 'พ.ย.'],
            ['key' => 'dec_count', 'month_no' => 12, 'month_label' => 'ธ.ค.'],
            ['key' => 'jan_count', 'month_no' => 1, 'month_label' => 'ม.ค.'],
            ['key' => 'feb_count', 'month_no' => 2, 'month_label' => 'ก.พ.'],
            ['key' => 'mar_count', 'month_no' => 3, 'month_label' => 'มี.ค.'],
            ['key' => 'apr_count', 'month_no' => 4, 'month_label' => 'เม.ย.'],
            ['key' => 'may_count', 'month_no' => 5, 'month_label' => 'พ.ค.'],
            ['key' => 'jun_count', 'month_no' => 6, 'month_label' => 'มิ.ย.'],
            ['key' => 'jul_count', 'month_no' => 7, 'month_label' => 'ก.ค.'],
            ['key' => 'aug_count', 'month_no' => 8, 'month_label' => 'ส.ค.'],
            ['key' => 'sep_count', 'month_no' => 9, 'month_label' => 'ก.ย.'],
        ];

        $details = collect($detailRows)
            ->map(function (array $row) use ($fiscalMonths) {
                foreach ($fiscalMonths as $month) {
                    $row[$month['key']] = (int) ($row[$month['key']] ?? 0);
                }

                $row['total_count'] = (int) ($row['total_count'] ?? 0);
                $row['avg_unit_price'] = (float) ($row['avg_unit_price'] ?? 0);
                $row['total_value'] = (float) ($row['total_value'] ?? 0);

                return $row;
            })
            ->values();

        $monthlySource = collect($monthlyRows)
            ->map(function (array $row) {
                return [
                    'month_no' => (int) ($row['month_no'] ?? 0),
                    'order_count' => (int) ($row['order_count'] ?? 0),
                    'total_value' => (float) ($row['total_value'] ?? 0),
                ];
            })
            ->keyBy('month_no');

        /*
         * ทำให้กราฟมีครบ 12 เดือน แม้บางเดือนไม่มีข้อมูล
         */
        $monthly = collect($fiscalMonths)
            ->map(function (array $month) use ($monthlySource) {
                $source = $monthlySource->get($month['month_no'], []);

                return [
                    'month_no' => $month['month_no'],
                    'month_label' => $month['month_label'],
                    'order_count' => (int) ($source['order_count'] ?? 0),
                    'total_value' => (float) ($source['total_value'] ?? 0),
                ];
            })
            ->values();

        $patientTypes = collect($patientTypeRows)
            ->map(function (array $row) {
                return [
                    'patient_type' => $row['patient_type'] ?? 'ไม่ระบุ',
                    'order_count' => (int) ($row['order_count'] ?? 0),
                    'total_value' => (float) ($row['total_value'] ?? 0),
                ];
            })
            ->values();

        $pttypes = collect($pttypeRows)
            ->map(function (array $row) {
                return [
                    'pttype_name' => $row['pttype_name'] ?? 'ไม่ระบุสิทธิ',
                    'order_count' => (int) ($row['order_count'] ?? 0),
                    'total_value' => (float) ($row['total_value'] ?? 0),
                ];
            })
            ->values();

        $forms = collect($formRows)
            ->map(function (array $row) {
                return [
                    'form_name' => $row['form_name'] ?? 'ไม่ระบุชื่อฟอร์ม',
                    'order_count' => (int) ($row['order_count'] ?? 0),
                    'total_value' => (float) ($row['total_value'] ?? 0),
                ];
            })
            ->values();

        $topItems = $details
            ->sortByDesc('total_count')
            ->take(10)
            ->values();

        $topValues = $details
            ->sortByDesc('total_value')
            ->take(10)
            ->values();

        $topItem = $topItems->first();
        $topValue = $topValues->first();

        $maxMonth = $monthly
            ->sortByDesc('order_count')
            ->first();

        $outpatient = $patientTypes
            ->firstWhere('patient_type', 'ผู้ป่วยนอก');

        $inpatient = $patientTypes
            ->firstWhere('patient_type', 'ผู้ป่วยใน');

        return [
            'summary' => [
                'order_count' => (int) $details->sum('total_count'),
                'item_count' => $details->count(),
                'total_value' => round((float) $details->sum('total_value'), 2),

                'top_item_name' => $topItem['lab_items_name'] ?? '-',
                'top_item_count' => (int) ($topItem['total_count'] ?? 0),

                'top_value_name' => $topValue['lab_items_name'] ?? '-',
                'top_value_amount' => (float) ($topValue['total_value'] ?? 0),

                'max_month_name' => $maxMonth['month_label'] ?? '-',
                'max_month_count' => (int) ($maxMonth['order_count'] ?? 0),

                'outpatient_count' => (int) ($outpatient['order_count'] ?? 0),
                'inpatient_count' => (int) ($inpatient['order_count'] ?? 0),
            ],

            'monthly' => $monthly->all(),
            'patient_types' => $patientTypes->all(),
            'pttypes' => $pttypes->all(),
            'forms' => $forms->all(),
            'top_items' => $topItems->all(),
            'top_values' => $topValues->all(),

            'details' => $details
                ->sortByDesc('total_value')
                ->values()
                ->all(),
        ];
    }
}
