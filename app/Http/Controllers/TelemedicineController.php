<?php

namespace App\Http\Controllers;

use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class TelemedicineController extends Controller
{
    /* PostgreSQL / HOSxP */
    private string $connection = 'pgsql';

    /* รหัสรายการส่งยากลับบ้านตาม query ที่ส่งมา */
    private string $homeDeliveryItemCode = '3000261';

    public function index(Request $request)
    {
        $today = Carbon::now('Asia/Bangkok')->toDateString();

        return view('telemedicine.index', [
            'startDate' => $request->query('start_date', $today),
            'endDate' => $request->query('end_date', $today),
        ]);
    }

    public function data(Request $request)
    {
        try {
            $today = Carbon::now('Asia/Bangkok')->toDateString();

            $startDate = $this->safeDate(
                $request->query('start_date'),
                $today
            );

            $endDate = $this->safeDate(
                $request->query('end_date'),
                $today
            );

            if ($startDate > $endDate) {
                [$startDate, $endDate] = [$endDate, $startDate];
            }
            if (Carbon::parse($startDate)->diffInDays(Carbon::parse($endDate)) > 1827) {
                $startDate = Carbon::parse($endDate)->subDays(1826)->toDateString();
            }

            $bindings = [
                'start_date' => $startDate,
                'end_date' => $endDate,
            ];

            $summary = $this->firstRow(
                DB::connection($this->connection)->select(
                    $this->summarySql(),
                    $bindings
                )
            );

            /*
             * API นี้คืนเฉพาะข้อมูลเชิงสถิติเท่านั้น
             * ไม่มี HN, ชื่อ-สกุล, เบอร์โทร, ICD-10 รายบุคคล หรือชื่อแพทย์
             */
            return response()->json([
                'ok' => true,

                'filters' => [
                    'start_date' => $startDate,
                    'end_date' => $endDate,
                    'updated_at' => Carbon::now('Asia/Bangkok')
                        ->format('d/m/Y H:i:s'),
                ],

                'summary' => $this->normalizeSummary($summary),

                'daily' => $this->rowsToArray(
                    DB::connection($this->connection)->select(
                        $this->dailySql(),
                        $bindings
                    )
                ),

                'departments' => $this->rowsToArray(
                    DB::connection($this->connection)->select(
                        $this->departmentSql(),
                        $bindings
                    )
                ),

                'pttypes' => $this->rowsToArray(
                    DB::connection($this->connection)->select(
                        $this->pttypeSql(),
                        $bindings
                    )
                ),
            ]);
        } catch (\Throwable $e) {
            Log::error('Telemedicine dashboard error', [
                'message' => $e->getMessage(),
                'file' => $e->getFile(),
                'line' => $e->getLine(),
            ]);

            return response()->json([
                'ok' => false,
                'message' => 'เกิดข้อผิดพลาดในการโหลดข้อมูล Telemedicine',
            ], 500);
        }
    }

    private function safeDate(?string $date, string $fallback): string
    {
        try {
            if (empty($date)) {
                return $fallback;
            }

            return Carbon::parse($date)->toDateString();
        } catch (\Throwable $e) {
            return $fallback;
        }
    }

    private function rowsToArray(array $rows): array
    {
        return collect($rows)
            ->map(fn ($row) => (array) $row)
            ->values()
            ->all();
    }

    private function firstRow(array $rows): array
    {
        return isset($rows[0]) ? (array) $rows[0] : [];
    }

    private function normalizeSummary(array $row): array
    {
        return [
            'visit_count' => (int) ($row['visit_count'] ?? 0),
            'patient_count' => (int) ($row['patient_count'] ?? 0),
            'new_patient_count' => (int) ($row['new_patient_count'] ?? 0),
            'today_visit_count' => (int) ($row['today_visit_count'] ?? 0),
            'avg_age' => (float) ($row['avg_age'] ?? 0),
            'first_visit_time' => $row['first_visit_time'] ?? '-',
            'last_visit_time' => $row['last_visit_time'] ?? '-',
            'home_delivery_visit_count' => (int) (
                $row['home_delivery_visit_count'] ?? 0
            ),
            'home_delivery_patient_count' => (int) (
                $row['home_delivery_patient_count'] ?? 0
            ),
            'home_delivery_rate' => (float) (
                $row['home_delivery_rate'] ?? 0
            ),
        ];
    }

    /*
     |--------------------------------------------------------------------------
     | เงื่อนไข Telemedicine
     |--------------------------------------------------------------------------
     |
     | ปัจจุบันใช้ ovst.ovstist = '10' ตามข้อมูลที่ส่งมา
     | หากโรงพยาบาลเปลี่ยนวิธีระบุ Telemedicine ให้แก้เฉพาะ method นี้
     |
     */
    private function telemedicineConditionSql(): string
    {
        return "AND o.ovstist = '10'";
    }

    /*
     |--------------------------------------------------------------------------
     | CTE กลางของ Dashboard
     |--------------------------------------------------------------------------
     |
     | has_home_delivery = true เมื่อพบ opitemrece.icode = '3000261'
     | ใช้ EXISTS แทน JOIN เพื่อให้ 1 Visit ถูกนับเพียงครั้งเดียว
     | แม้มีรายการยา/ค่าใช้จ่ายหลายแถวใน opitemrece
     |
     */
    private function baseCteSql(): string
    {
        $telemedicineCondition = $this->telemedicineConditionSql();
        $homeDeliveryItemCode = $this->homeDeliveryItemCode;

        return <<<SQL
WITH params AS (
    SELECT
        CAST(:start_date AS date) AS start_date,
        CAST(:end_date AS date) AS end_date
),

base AS (
    SELECT
        TRIM(o.vn) AS vn,
        TRIM(o.hn) AS hn,
        o.vstdate::date AS v_date,

        CASE
            WHEN NULLIF(TRIM(o.vsttime::text), '') IS NULL THEN NULL
            ELSE SUBSTRING(
                o.vsttime::text
                FROM '([0-9]{1,2}:[0-9]{2}:[0-9]{2})'
            )::time
        END AS v_time,

        p.firstday::date AS firstday,

        CASE
            WHEN p.birthday IS NULL THEN NULL
            ELSE EXTRACT(YEAR FROM AGE(CURRENT_DATE, p.birthday))::int
        END AS age_y,

        COALESCE(
            NULLIF(TRIM(kd.department), ''),
            NULLIF(TRIM(o.main_dep), ''),
            'ไม่ระบุแผนก'
        ) AS department_name,

        COALESCE(
            NULLIF(TRIM(pt.name), ''),
            NULLIF(TRIM(o.pttype), ''),
            'ไม่ระบุสิทธิ'
        ) AS pttype_name,

        EXISTS (
            SELECT 1
            FROM opitemrece op_home
            WHERE op_home.vn = o.vn
              AND op_home.icode = '{$homeDeliveryItemCode}'
        ) AS has_home_delivery

    FROM ovst o

    LEFT JOIN patient p
        ON p.hn = o.hn

    LEFT JOIN kskdepartment kd
        ON kd.depcode = o.main_dep

    LEFT JOIN pttype pt
        ON pt.pttype = o.pttype

    CROSS JOIN params pa

    WHERE o.vstdate::date BETWEEN pa.start_date AND pa.end_date
    {$telemedicineCondition}
)

SQL;
    }

    private function summarySql(): string
    {
        return $this->baseCteSql() . <<<'SQL'
SELECT
    COUNT(DISTINCT vn) AS visit_count,

    COUNT(DISTINCT hn) AS patient_count,

    COUNT(DISTINCT hn) FILTER (
        WHERE firstday BETWEEN
            (SELECT start_date FROM params)
            AND
            (SELECT end_date FROM params)
    ) AS new_patient_count,

    COUNT(DISTINCT vn) FILTER (
        WHERE v_date = CURRENT_DATE
    ) AS today_visit_count,

    ROUND(COALESCE(AVG(age_y), 0), 2) AS avg_age,

    COALESCE(
        TO_CHAR(MIN(v_time), 'HH24:MI:SS'),
        '-'
    ) AS first_visit_time,

    COALESCE(
        TO_CHAR(MAX(v_time), 'HH24:MI:SS'),
        '-'
    ) AS last_visit_time,

    COUNT(DISTINCT vn) FILTER (
        WHERE has_home_delivery
    ) AS home_delivery_visit_count,

    COUNT(DISTINCT hn) FILTER (
        WHERE has_home_delivery
    ) AS home_delivery_patient_count,

    ROUND(
        COALESCE(
            COUNT(DISTINCT vn) FILTER (WHERE has_home_delivery) * 100.0
            / NULLIF(COUNT(DISTINCT vn), 0),
            0
        ),
        2
    ) AS home_delivery_rate

FROM base
SQL;
    }

    private function dailySql(): string
    {
        return $this->baseCteSql() . <<<'SQL'
SELECT
    v_date::text AS period_sort,

    TO_CHAR(
        (v_date + INTERVAL '543 years')::date,
        'DD/MM/YYYY'
    ) AS period_text,

    COUNT(DISTINCT vn) AS visit_count,

    COUNT(DISTINCT hn) AS patient_count,

    COUNT(DISTINCT hn) FILTER (
        WHERE firstday = v_date
    ) AS new_patient_count,

    COUNT(DISTINCT vn) FILTER (
        WHERE has_home_delivery
    ) AS home_delivery_visit_count,

    ROUND(
        COALESCE(
            COUNT(DISTINCT vn) FILTER (WHERE has_home_delivery) * 100.0
            / NULLIF(COUNT(DISTINCT vn), 0),
            0
        ),
        2
    ) AS home_delivery_rate

FROM base

GROUP BY v_date

ORDER BY v_date
SQL;
    }

    private function departmentSql(): string
    {
        return $this->baseCteSql() . <<<'SQL'
SELECT
    department_name,

    COUNT(DISTINCT vn) AS visit_count,

    COUNT(DISTINCT hn) AS patient_count,

    COUNT(DISTINCT vn) FILTER (
        WHERE has_home_delivery
    ) AS home_delivery_visit_count,

    ROUND(
        COALESCE(
            COUNT(DISTINCT vn) FILTER (WHERE has_home_delivery) * 100.0
            / NULLIF(COUNT(DISTINCT vn), 0),
            0
        ),
        2
    ) AS home_delivery_rate

FROM base

GROUP BY department_name

ORDER BY
    visit_count DESC,
    department_name ASC

LIMIT 10
SQL;
    }

    private function pttypeSql(): string
    {
        return $this->baseCteSql() . <<<'SQL'
SELECT
    pttype_name,

    COUNT(DISTINCT vn) AS visit_count,

    COUNT(DISTINCT hn) AS patient_count,

    COUNT(DISTINCT vn) FILTER (
        WHERE has_home_delivery
    ) AS home_delivery_visit_count,

    ROUND(
        COALESCE(
            COUNT(DISTINCT vn) FILTER (WHERE has_home_delivery) * 100.0
            / NULLIF(COUNT(DISTINCT vn), 0),
            0
        ),
        2
    ) AS home_delivery_rate

FROM base

GROUP BY pttype_name

ORDER BY
    visit_count DESC,
    pttype_name ASC

LIMIT 10
SQL;
    }
}
