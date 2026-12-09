<?php

namespace App\Http\Controllers;

use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class OpdController extends Controller
{
    private string $connection = 'pgsql';

    public function index(Request $request)
    {
        $today = Carbon::now('Asia/Bangkok')->toDateString();

        return view('opd.index', [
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

            $cacheKey = 'opd_dashboard_' . md5($startDate . '_' . $endDate);

            Log::debug('OPD dashboard request start', [
                'start_date' => $startDate,
                'end_date' => $endDate,
                'cache_key' => $cacheKey,
            ]);

            $data = Cache::remember(
                $cacheKey,
                now()->addSeconds(60),
                function () use ($startDate, $endDate, $cacheKey) {
                    $bindings = [
                        'start_date' => $startDate,
                        'end_date' => $endDate,
                    ];

                    Log::debug('OPD dashboard cache miss', [
                        'cache_key' => $cacheKey,
                        'start_date' => $startDate,
                        'end_date' => $endDate,
                    ]);

                    $row = $this->firstRow(
                        $this->debugSelect(
                            'opd_dashboard_all',
                            $this->dashboardSql(),
                            $bindings
                        )
                    );

                    $dashboard = $this->decodeJson(
                        $row['dashboard'] ?? '{}'
                    );

                    return [
                        'summary' => $this->normalizeSummary(
                            $dashboard['summary'] ?? []
                        ),

                        'daily' => $dashboard['daily'] ?? [],

                        'hourly' => $dashboard['hourly'] ?? [],

                        'departments' => $dashboard['departments'] ?? [],

                        'doctors' => $dashboard['doctors'] ?? [],

                        'pttypes' => $dashboard['pttypes'] ?? [],

                        'age_groups' => $dashboard['age_groups'] ?? [],

                        'top_dx' => $dashboard['top_dx'] ?? [],
                    ];
                }
            );

            return response()->json([
                'ok' => true,

                'filters' => [
                    'start_date' => $startDate,
                    'end_date' => $endDate,
                    'updated_at' => Carbon::now('Asia/Bangkok')
                        ->format('d/m/Y H:i:s'),
                ],

                ...$data,
            ]);
        } catch (\Throwable $e) {
            Log::error('OPD dashboard error', [
                'message' => $e->getMessage(),
                'file' => $e->getFile(),
                'line' => $e->getLine(),
            ]);

            return response()->json([
                'ok' => false,
                'message' => 'เกิดข้อผิดพลาดในการโหลดข้อมูล OPD',
                'error' => $e->getMessage(),
            ], 500);
        }
    }

    private function safeDate(?string $date, string $fallback): string
    {
        try {
            if (!$date) {
                return $fallback;
            }

            return Carbon::parse($date)->toDateString();
        } catch (\Throwable $e) {
            return $fallback;
        }
    }

    private function firstRow(array $rows): array
    {
        if (count($rows) === 0) {
            return [];
        }

        return (array) $rows[0];
    }

    private function decodeJson(mixed $value): array
    {
        if (is_array($value)) {
            return $value;
        }

        if (!$value || !is_string($value)) {
            return [];
        }

        $decoded = json_decode($value, true);

        return is_array($decoded) ? $decoded : [];
    }

    private function normalizeSummary(array $row): array
    {
        $defaults = [
            'visit_count' => 0,
            'patient_count' => 0,
            'new_patient_count' => 0,
            'admit_count' => 0,
            'male_count' => 0,
            'female_count' => 0,
            'unknown_sex_count' => 0,
            'avg_age' => 0,
            'first_visit_time' => '-',
            'last_visit_time' => '-',
        ];

        return array_merge($defaults, $row);
    }

    private function debugSelect(
        string $label,
        string $sql,
        array $bindings
    ): array {
        $start = microtime(true);

        $rows = DB::connection($this->connection)
            ->select($sql, $bindings);

        $duration = microtime(true) - $start;

        Log::debug('OPD dashboard query executed', [
            'query' => $label,
            'duration_seconds' => round($duration, 4),
            'row_count' => count($rows),
            'start_date' => $bindings['start_date'] ?? null,
            'end_date' => $bindings['end_date'] ?? null,
        ]);

        return $rows;
    }

    private function dashboardSql(): string
    {
        return <<<'SQL'
WITH params AS (
    SELECT
        CAST(:start_date AS date) AS start_date,
        CAST(:end_date AS date) AS end_date
),

base AS MATERIALIZED (
    SELECT
        o.vn,
        o.hn,
        o.vstdate AS v_date,

        substring(
            o.vsttime::text
            FROM '([0-9]{1,2}:[0-9]{2}:[0-9]{2})'
        )::time AS v_time,

        o.doctor,
        o.main_dep,
        o.pttype,

        COALESCE(kd.department, 'ไม่ระบุแผนก') AS department_name,
        COALESCE(d.name, 'ไม่ระบุแพทย์') AS doctor_name,
        COALESCE(pt.name, 'ไม่ระบุสิทธิ') AS pttype_name,

        p.sex,

        CASE
            WHEN p.sex = '1' THEN 'ชาย'
            WHEN p.sex = '2' THEN 'หญิง'
            ELSE 'ไม่ระบุ'
        END AS sex_name,

        p.birthday AS birthday,
        p.firstday AS firstday,

        CASE
            WHEN p.birthday IS NULL THEN NULL
            ELSE EXTRACT(
                YEAR FROM age(o.vstdate, p.birthday)
            )::int
        END AS age_y,

        CASE
            WHEN ipt_exists.vn IS NOT NULL THEN 1
            ELSE 0
        END AS admit_flag

    FROM ovst o

    LEFT JOIN patient p
        ON p.hn = o.hn

    LEFT JOIN doctor d
        ON d.code = o.doctor

    LEFT JOIN kskdepartment kd
        ON kd.depcode = o.main_dep

    LEFT JOIN pttype pt
        ON pt.pttype = o.pttype

    LEFT JOIN LATERAL (
        SELECT i.vn
        FROM ipt i
        WHERE i.vn = o.vn
        LIMIT 1
    ) ipt_exists ON TRUE

    CROSS JOIN params pa

    WHERE o.vstdate BETWEEN pa.start_date AND pa.end_date
),

top_dx AS MATERIALIZED (
    SELECT
        od.icd10,
        COALESCE(ic.name, 'ไม่ระบุชื่อโรค') AS dx_name,
        COUNT(DISTINCT od.vn) AS visit_count,
        COUNT(DISTINCT b.hn) AS patient_count

    FROM base b

    INNER JOIN ovstdiag od
        ON od.vn = b.vn

    LEFT JOIN icd101 ic
        ON ic.code = od.icd10

    WHERE NULLIF(trim(od.icd10), '') IS NOT NULL

    GROUP BY
        od.icd10,
        ic.name

    ORDER BY visit_count DESC
    LIMIT 10
)

SELECT jsonb_build_object(

    'summary',
    (
        SELECT to_jsonb(summary_data)
        FROM (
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
                    WHERE admit_flag = 1
                ) AS admit_count,

                COUNT(DISTINCT hn) FILTER (
                    WHERE sex = '1'
                ) AS male_count,

                COUNT(DISTINCT hn) FILTER (
                    WHERE sex = '2'
                ) AS female_count,

                COUNT(DISTINCT hn) FILTER (
                    WHERE sex IS NULL
                       OR sex NOT IN ('1', '2')
                ) AS unknown_sex_count,

                ROUND(COALESCE(AVG(age_y), 0), 2) AS avg_age,

                COALESCE(
                    to_char(MIN(v_time), 'HH24:MI:SS'),
                    '-'
                ) AS first_visit_time,

                COALESCE(
                    to_char(MAX(v_time), 'HH24:MI:SS'),
                    '-'
                ) AS last_visit_time

            FROM base
        ) summary_data
    ),

    'daily',
    COALESCE(
        (
            SELECT jsonb_agg(
                to_jsonb(daily_data)
                ORDER BY daily_data.period_sort
            )
            FROM (
                SELECT
                    v_date::text AS period_sort,

                    to_char(
                        (v_date + interval '543 years')::date,
                        'DD/MM/YYYY'
                    ) AS period_text,

                    COUNT(DISTINCT vn) AS visit_count,
                    COUNT(DISTINCT hn) AS patient_count,

                    COUNT(DISTINCT hn) FILTER (
                        WHERE firstday BETWEEN
                            (SELECT start_date FROM params)
                            AND
                            (SELECT end_date FROM params)
                    ) AS new_patient_count,

                    COUNT(DISTINCT vn) FILTER (
                        WHERE admit_flag = 1
                    ) AS admit_count,

                    COUNT(DISTINCT hn) FILTER (
                        WHERE sex = '1'
                    ) AS male_count,

                    COUNT(DISTINCT hn) FILTER (
                        WHERE sex = '2'
                    ) AS female_count,

                    ROUND(COALESCE(AVG(age_y), 0), 2) AS avg_age,

                    COALESCE(
                        to_char(MIN(v_time), 'HH24:MI:SS'),
                        '-'
                    ) AS first_visit_time,

                    COALESCE(
                        to_char(MAX(v_time), 'HH24:MI:SS'),
                        '-'
                    ) AS last_visit_time

                FROM base

                GROUP BY v_date
            ) daily_data
        ),
        '[]'::jsonb
    ),

    'hourly',
    COALESCE(
        (
            SELECT jsonb_agg(
                to_jsonb(hourly_data)
                ORDER BY hourly_data.hour_sort
            )
            FROM (
                SELECT
                    EXTRACT(HOUR FROM v_time)::int AS hour_sort,

                    LPAD(
                        EXTRACT(HOUR FROM v_time)::text,
                        2,
                        '0'
                    ) || ':00' AS hour_text,

                    COUNT(DISTINCT vn) AS visit_count,
                    COUNT(DISTINCT hn) AS patient_count

                FROM base

                WHERE v_time IS NOT NULL

                GROUP BY EXTRACT(HOUR FROM v_time)
            ) hourly_data
        ),
        '[]'::jsonb
    ),

    'departments',
    COALESCE(
        (
            SELECT jsonb_agg(
                to_jsonb(department_data)
                ORDER BY
                    department_data.visit_count DESC,
                    department_data.department_name
            )
            FROM (
                SELECT
                    department_name,
                    COUNT(DISTINCT vn) AS visit_count,
                    COUNT(DISTINCT hn) AS patient_count

                FROM base

                GROUP BY department_name

                ORDER BY
                    visit_count DESC,
                    department_name

                LIMIT 10
            ) department_data
        ),
        '[]'::jsonb
    ),

    'doctors',
    COALESCE(
        (
            SELECT jsonb_agg(
                to_jsonb(doctor_data)
                ORDER BY
                    doctor_data.visit_count DESC,
                    doctor_data.doctor_name
            )
            FROM (
                SELECT
                    doctor_name,
                    COUNT(DISTINCT vn) AS visit_count,
                    COUNT(DISTINCT hn) AS patient_count

                FROM base

                GROUP BY doctor_name

                ORDER BY
                    visit_count DESC,
                    doctor_name

                LIMIT 10
            ) doctor_data
        ),
        '[]'::jsonb
    ),

    'pttypes',
    COALESCE(
        (
            SELECT jsonb_agg(
                to_jsonb(pttype_data)
                ORDER BY
                    pttype_data.visit_count DESC,
                    pttype_data.pttype_name
            )
            FROM (
                SELECT
                    pttype_name,
                    COUNT(DISTINCT vn) AS visit_count,
                    COUNT(DISTINCT hn) AS patient_count

                FROM base

                GROUP BY pttype_name

                ORDER BY
                    visit_count DESC,
                    pttype_name

                LIMIT 10
            ) pttype_data
        ),
        '[]'::jsonb
    ),

    'age_groups',
    COALESCE(
        (
            SELECT jsonb_agg(
                to_jsonb(age_group_data)
                ORDER BY age_group_data.age_group_sort
            )
            FROM (
                SELECT
                    age_group,
                    age_group_sort,
                    COUNT(DISTINCT vn) AS visit_count,
                    COUNT(DISTINCT hn) AS patient_count

                FROM (
                    SELECT
                        vn,
                        hn,

                        CASE
                            WHEN age_y IS NULL THEN 'ไม่ระบุ'
                            WHEN age_y BETWEEN 0 AND 4 THEN '0-4 ปี'
                            WHEN age_y BETWEEN 5 AND 14 THEN '5-14 ปี'
                            WHEN age_y BETWEEN 15 AND 24 THEN '15-24 ปี'
                            WHEN age_y BETWEEN 25 AND 44 THEN '25-44 ปี'
                            WHEN age_y BETWEEN 45 AND 59 THEN '45-59 ปี'
                            WHEN age_y >= 60 THEN '60 ปีขึ้นไป'
                            ELSE 'ไม่ระบุ'
                        END AS age_group,

                        CASE
                            WHEN age_y IS NULL THEN 7
                            WHEN age_y BETWEEN 0 AND 4 THEN 1
                            WHEN age_y BETWEEN 5 AND 14 THEN 2
                            WHEN age_y BETWEEN 15 AND 24 THEN 3
                            WHEN age_y BETWEEN 25 AND 44 THEN 4
                            WHEN age_y BETWEEN 45 AND 59 THEN 5
                            WHEN age_y >= 60 THEN 6
                            ELSE 7
                        END AS age_group_sort

                    FROM base
                ) age_source

                GROUP BY
                    age_group,
                    age_group_sort
            ) age_group_data
        ),
        '[]'::jsonb
    ),

    'top_dx',
    COALESCE(
        (
            SELECT jsonb_agg(
                to_jsonb(dx_data)
                ORDER BY
                    dx_data.visit_count DESC,
                    dx_data.icd10
            )
            FROM top_dx dx_data
        ),
        '[]'::jsonb
    )

) AS dashboard

SQL;
    }
}