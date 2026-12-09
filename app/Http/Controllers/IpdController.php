<?php

namespace App\Http\Controllers;

use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class IpdController extends Controller
{
    /*
     * ถ้า .env ใช้ DB_CONNECTION=pgsql ให้คงไว้แบบนี้
     * ถ้าใช้ connection แยก เช่น pgsql_hosxp ให้แก้เป็น pgsql_hosxp
     */
    private string $connection = 'pgsql';

    /*
     * จำนวนเตียงรวมของ รพ.
     * ถ้าต้องการแก้จำนวนเตียง ให้แก้ตรงนี้
     */
    private int $totalBeds = 30;

    public function index(Request $request)
    {
        $today = Carbon::now('Asia/Bangkok')->toDateString();

        return view('ipd.index', [
            'startDate' => $request->query('start_date', $today),
            'endDate' => $request->query('end_date', $today),
            'totalBeds' => $this->totalBeds,
            'careGroup' => in_array($request->query('care_group'), ['regular', 'home'], true) ? $request->query('care_group') : 'regular',
        ]);
    }

    public function data(Request $request)
    {
        $request->validate(['care_group' => ['sometimes', 'in:regular,home']]);
        $careGroup = $request->query('care_group', 'regular');
        $regularWard = (string) config('hospital_flow.inpatient.ward_code', '01');
        $homeWard = (string) config('hospital_flow.inpatient.home_ward_code', '04');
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

            /*
             * กรณีเลือกวันเริ่มต้นมากกว่าวันสิ้นสุด
             * ให้สลับวันอัตโนมัติ
             */
            if ($startDate > $endDate) {
                [$startDate, $endDate] = [$endDate, $startDate];
            }

            /*
             * เช่น 2026-06-01 ถึง 2026-06-30 = 30 วัน
             */
            $periodDays = Carbon::parse($startDate)
                ->startOfDay()
                ->diffInDays(
                    Carbon::parse($endDate)->startOfDay()
                ) + 1;

            $cacheKey = 'ipd_dashboard_cohorts_v1_' . md5(
                $careGroup . '_' . $regularWard . '_' . $homeWard . '_' .
                $startDate . '_' .
                $endDate . '_' .
                $this->totalBeds . '_' .
                $periodDays
            );

            $data = Cache::remember(
                $cacheKey,
                now()->addSeconds(60),
                function () use ($startDate, $endDate, $periodDays, $careGroup, $regularWard, $homeWard) {
                    $bindings = [
                        'start_date' => $startDate,
                        'end_date' => $endDate,
                        'care_group' => $careGroup,
                        'regular_ward' => $regularWard,
                        'home_ward' => $homeWard,
                    ];

                    $groups = [];
                    foreach (['regular' => ['label' => 'ผู้ป่วยในสามัญ', 'ward' => $regularWard],
                              'home' => ['label' => 'HOME WARD', 'ward' => $homeWard]] as $key => $meta) {
                        $groupBindings = array_replace($bindings, ['care_group' => $key]);
                        $rows = DB::connection($this->connection)->select($this->summarySql(), $groupBindings);
                        if (count($rows) !== 1) throw new \RuntimeException('Missing IPD aggregate.');
                        $summary = $this->normalizeSummary((array) $rows[0]);
                        $summary['total_beds'] = $key === 'regular' ? $this->totalBeds : null;
                        $summary['period_days'] = $periodDays;
                        $summary['available_bed_days'] = $key === 'regular' ? $this->totalBeds * $periodDays : null;
                        $summary['bed_occupancy_percent'] = $key === 'regular'
                            ? round((float) $summary['patient_days'] * 100 / $summary['available_bed_days'], 2) : null;
                        $groups[$key] = $meta + ['summary' => $summary];
                    }
                    $summary = $groups[$careGroup]['summary'];

                    return [
                        'summary' => $summary,
                        'groups' => $groups,

                        'daily' => $this->rowsToArray(
                            DB::connection($this->connection)->select(
                                $this->dailySql(),
                                $bindings
                            )
                        ),

                        'wards' => $this->rowsToArray(
                            DB::connection($this->connection)->select(
                                $this->wardSql(),
                                $bindings
                            )
                        ),

                        'doctors' => $this->rowsToArray(
                            DB::connection($this->connection)->select(
                                $this->doctorSql(),
                                $bindings
                            )
                        ),

                        'pttypes' => $this->rowsToArray(
                            DB::connection($this->connection)->select(
                                $this->pttypeSql(),
                                $bindings
                            )
                        ),

                        'age_groups' => $this->rowsToArray(
                            DB::connection($this->connection)->select(
                                $this->ageGroupSql(),
                                $bindings
                            )
                        ),

                        'top_dx' => $this->rowsToArray(
                            DB::connection($this->connection)->select(
                                $this->topDxSql(),
                                $bindings
                            )
                        ),
                    ];
                }
            );

            return response()->json([
                'ok' => true,

                'filters' => [
                    'care_group' => $careGroup,
                    'care_group_label' => $data['groups'][$careGroup]['label'],
                    'start_date' => $startDate,
                    'end_date' => $endDate,
                    'updated_at' => Carbon::now('Asia/Bangkok')
                        ->format('d/m/Y H:i:s'),
                ],

                ...$data,
            ]);
        } catch (\Throwable $e) {
            Log::error('IPD dashboard error', [
                'message' => $e->getMessage(),
                'file' => $e->getFile(),
                'line' => $e->getLine(),
            ]);

            return response()->json([
                'ok' => false,
                'message' => 'เกิดข้อผิดพลาดในการโหลดข้อมูล IPD',
                // Database internals are not exposed on the public report.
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

    private function rowsToArray(array $rows)
    {
        return collect($rows)
            ->map(function ($row) {
                return (array) $row;
            })
            ->values();
    }

    private function firstRow(array $rows): array
    {
        if (count($rows) === 0) {
            return [];
        }

        return (array) $rows[0];
    }

    private function normalizeSummary(array $row): array
    {
        $defaults = [
            'admit_count' => 0,
            'admit_patient_count' => 0,
            'discharge_count' => 0,

            /*
             * จำนวนวันนอนรวมภายในช่วงรายงาน
             */
            'patient_days' => 0,

            'current_admit_count' => 0,
            'current_patient_count' => 0,

            'male_count' => 0,
            'female_count' => 0,
            'unknown_sex_count' => 0,

            'avg_age' => 0,
            'avg_los_discharged' => 0,
            'max_los_current' => 0,

            'first_admit_time' => '-',
            'last_admit_time' => '-',

            'total_beds' => $this->totalBeds,
            'period_days' => 0,
            'available_bed_days' => 0,
            'bed_occupancy_percent' => 0,
        ];

        return array_merge($defaults, $row);
    }

    /*
     * baseCteSql() ต้องมีเฉพาะ WITH params / ipt_clean / base
     * ห้ามใส่ SELECT สรุปต่อท้ายใน method นี้
     */
    private function baseCteSql(): string
    {
        return <<<'SQL'
WITH params AS (
    SELECT
        CAST(:start_date AS date) AS start_date,
        CAST(:end_date AS date) AS end_date,
        CAST(:care_group AS text) AS care_group,
        CAST(:regular_ward AS text) AS regular_ward,
        CAST(:home_ward AS text) AS home_ward
),

ipt_clean AS (
    SELECT
        i.*,

        CASE
            WHEN i.regdate::text ~ '^\d{4}-\d{2}-\d{2}$'
                 AND i.regdate::text <> '0000-00-00'
                THEN i.regdate::date
            ELSE NULL
        END AS reg_date,

        CASE
            WHEN i.dchdate::text ~ '^\d{4}-\d{2}-\d{2}$'
                 AND i.dchdate::text <> '0000-00-00'
                THEN i.dchdate::date
            ELSE NULL
        END AS dch_date,

        substring(
            i.regtime::text
            from '([0-9]{1,2}:[0-9]{2}:[0-9]{2})'
        )::time AS reg_time,

        substring(
            i.dchtime::text
            from '([0-9]{1,2}:[0-9]{2}:[0-9]{2})'
        )::time AS dch_time

    FROM ipt i
    CROSS JOIN params scope
    WHERE (scope.care_group = 'regular' AND btrim(i.ward::text) = scope.regular_ward)
       OR (scope.care_group = 'home' AND btrim(i.ward::text) = scope.home_ward)
),

base AS (
    SELECT
        i.an,
        i.hn,

        i.reg_date,
        i.reg_time,
        i.dch_date,
        i.dch_time,

        i.ward,
        i.pttype,
        i.admdoctor,

        COALESCE(w.name, 'ไม่ระบุ Ward') AS ward_name,
        COALESCE(pt.name, 'ไม่ระบุสิทธิ') AS pttype_name,
        COALESCE(d.name, 'ไม่ระบุแพทย์') AS doctor_name,

        p.sex,

        CASE
            WHEN p.sex = '1' THEN 'ชาย'
            WHEN p.sex = '2' THEN 'หญิง'
            ELSE 'ไม่ระบุ'
        END AS sex_name,

        p.birthday::date AS birthday,

        CASE
            WHEN p.birthday IS NULL THEN NULL
            ELSE EXTRACT(
                YEAR FROM age(i.reg_date, p.birthday::date)
            )::int
        END AS age_y,

        COALESCE(ans.pdx, '') AS pdx,
        COALESCE(ic.name, 'ไม่ระบุชื่อโรค') AS pdx_name,

        /*
         * จำนวนวันนอนจาก an_stat.admdate
         *
         * ถ้า admdate = 0 ให้เป็น 1 วัน
         * เช่น Admit และ Discharge วันเดียวกัน
         */
        GREATEST(
            COALESCE(ans.admdate, 0),
            1
        ) AS admdate_days,

        /*
         * LOS สำหรับผู้ป่วยที่จำหน่ายแล้ว
         * ใช้ an_stat.admdate โดยตรง
         */
        CASE
            WHEN i.dch_date IS NOT NULL THEN
                GREATEST(
                    COALESCE(ans.admdate, 0),
                    1
                )
            ELSE NULL
        END AS los_days_discharged,

        /*
         * LOS สำหรับ Ward / ผู้ป่วยกำลังนอน
         *
         * - หาก Discharge แล้ว ใช้ an_stat.admdate
         * - หากยังไม่ Discharge คำนวณจากวัน Admit ถึงวันสิ้นสุดรายงาน
         * - กรณีผลลัพธ์เป็น 0 ให้เป็น 1 วัน
         */
        CASE
            WHEN i.dch_date IS NOT NULL THEN
                GREATEST(
                    COALESCE(ans.admdate, 0),
                    1
                )

            ELSE
                GREATEST(
                    (
                        (SELECT end_date FROM params)
                        - i.reg_date
                    ),
                    1
                )
        END AS los_days_current_or_discharged,

        /*
         * จำนวนวันนอนเฉพาะในช่วงรายงาน
         *
         * 1. ถ้า Admit และ Discharge อยู่ภายในช่วงรายงานทั้งหมด
         *    ใช้ an_stat.admdate โดยตรง
         *
         * 2. ถ้านอนข้ามช่วงเริ่มต้น/สิ้นสุด หรือยังไม่จำหน่าย
         *    จะนับเฉพาะส่วนที่ทับซ้อนกับวันที่เลือก
         *
         * ทุกกรณีถ้าค่าเป็น 0 ให้คิดเป็น 1 วัน
         */
        CASE
            WHEN i.dch_date IS NOT NULL
                 AND i.reg_date >= pa.start_date
                 AND i.dch_date <= pa.end_date
            THEN
                GREATEST(
                    COALESCE(ans.admdate, 0),
                    1
                )

            ELSE
                GREATEST(
                    LEAST(
                        COALESCE(i.dch_date, pa.end_date),
                        pa.end_date
                    )
                    -
                    GREATEST(
                        i.reg_date,
                        pa.start_date
                    ),
                    1
                )
        END AS patient_days_in_period

    FROM ipt_clean i

    LEFT JOIN patient p
        ON p.hn = i.hn

    LEFT JOIN ward w
        ON w.ward = i.ward

    LEFT JOIN pttype pt
        ON pt.pttype = i.pttype

    LEFT JOIN doctor d
        ON d.code = i.admdoctor

    LEFT JOIN an_stat ans
        ON ans.an = i.an

    LEFT JOIN icd101 ic
        ON ic.code = ans.pdx

    CROSS JOIN params pa

    /*
     * ดึงเฉพาะผู้ป่วยที่มีช่วงวันนอนทับซ้อน
     * กับช่วงรายงานที่เลือก
     */
    WHERE i.reg_date IS NOT NULL
      AND i.reg_date <= pa.end_date
      AND (
            i.dch_date IS NULL
            OR i.dch_date >= pa.start_date
      )
)

SQL;
    }

    private function summarySql(): string
    {
        return $this->baseCteSql() . <<<'SQL'

SELECT
    COUNT(DISTINCT an) FILTER (
        WHERE reg_date BETWEEN (SELECT start_date FROM params)
                           AND (SELECT end_date FROM params)
    ) AS admit_count,

    COUNT(DISTINCT hn) FILTER (
        WHERE reg_date BETWEEN (SELECT start_date FROM params)
                           AND (SELECT end_date FROM params)
    ) AS admit_patient_count,

    COUNT(DISTINCT an) FILTER (
        WHERE dch_date BETWEEN (SELECT start_date FROM params)
                           AND (SELECT end_date FROM params)
    ) AS discharge_count,

    /*
     * จำนวนวันนอนรวมในช่วงรายงาน
     *
     * ใช้ an_stat.admdate สำหรับรายที่ Admit/Discharge
     * อยู่ภายในช่วงรายงาน และ admdate = 0 จะเป็น 1 วัน
     */
    COALESCE(
        SUM(patient_days_in_period),
        0
    )::bigint AS patient_days,

    COUNT(DISTINCT an) FILTER (
        WHERE reg_date <= (SELECT end_date FROM params)
          AND (
                dch_date IS NULL
                OR dch_date > (SELECT end_date FROM params)
          )
    ) AS current_admit_count,

    COUNT(DISTINCT hn) FILTER (
        WHERE reg_date <= (SELECT end_date FROM params)
          AND (
                dch_date IS NULL
                OR dch_date > (SELECT end_date FROM params)
          )
    ) AS current_patient_count,

    COUNT(DISTINCT hn) FILTER (
        WHERE reg_date BETWEEN (SELECT start_date FROM params)
                           AND (SELECT end_date FROM params)
          AND sex = '1'
    ) AS male_count,

    COUNT(DISTINCT hn) FILTER (
        WHERE reg_date BETWEEN (SELECT start_date FROM params)
                           AND (SELECT end_date FROM params)
          AND sex = '2'
    ) AS female_count,

    COUNT(DISTINCT hn) FILTER (
        WHERE reg_date BETWEEN (SELECT start_date FROM params)
                           AND (SELECT end_date FROM params)
          AND (sex IS NULL OR sex NOT IN ('1', '2'))
    ) AS unknown_sex_count,

    ROUND(
        COALESCE(
            AVG(age_y) FILTER (
                WHERE reg_date BETWEEN (SELECT start_date FROM params)
                                   AND (SELECT end_date FROM params)
            ),
            0
        ),
        2
    ) AS avg_age,

    /*
     * LOS เฉลี่ยของผู้ป่วยที่จำหน่ายในช่วง
     * ใช้ค่า an_stat.admdate
     */
    ROUND(
        COALESCE(
            AVG(los_days_discharged) FILTER (
                WHERE dch_date BETWEEN (SELECT start_date FROM params)
                                   AND (SELECT end_date FROM params)
            ),
            0
        ),
        2
    ) AS avg_los_discharged,

    COALESCE(
        MAX(los_days_current_or_discharged) FILTER (
            WHERE reg_date <= (SELECT end_date FROM params)
              AND (
                    dch_date IS NULL
                    OR dch_date > (SELECT end_date FROM params)
              )
        ),
        0
    ) AS max_los_current,

    COALESCE(
        to_char(
            MIN(reg_time) FILTER (
                WHERE reg_date BETWEEN (SELECT start_date FROM params)
                                   AND (SELECT end_date FROM params)
            ),
            'HH24:MI:SS'
        ),
        '-'
    ) AS first_admit_time,

    COALESCE(
        to_char(
            MAX(reg_time) FILTER (
                WHERE reg_date BETWEEN (SELECT start_date FROM params)
                                   AND (SELECT end_date FROM params)
            ),
            'HH24:MI:SS'
        ),
        '-'
    ) AS last_admit_time

FROM base

SQL;
    }

    private function dailySql(): string
    {
        return $this->baseCteSql() . <<<'SQL'

, day_series AS (
    SELECT
        generate_series(
            (SELECT start_date FROM params),
            (SELECT end_date FROM params),
            interval '1 day'
        )::date AS period_date
)

SELECT
    ds.period_date::text AS period_sort,

    to_char(
        (ds.period_date + interval '543 years')::date,
        'DD/MM/YYYY'
    ) AS period_text,

    COUNT(DISTINCT b.an) FILTER (
        WHERE b.reg_date = ds.period_date
    ) AS admit_count,

    COUNT(DISTINCT b.hn) FILTER (
        WHERE b.reg_date = ds.period_date
    ) AS admit_patient_count,

    COUNT(DISTINCT b.an) FILTER (
        WHERE b.dch_date = ds.period_date
    ) AS discharge_count,

    COUNT(DISTINCT b.an) FILTER (
        WHERE b.reg_date <= ds.period_date
          AND (
                b.dch_date IS NULL
                OR b.dch_date > ds.period_date
          )
    ) AS current_admit_count,

    COUNT(DISTINCT b.hn) FILTER (
        WHERE b.reg_date <= ds.period_date
          AND (
                b.dch_date IS NULL
                OR b.dch_date > ds.period_date
          )
    ) AS current_patient_count,

    COUNT(DISTINCT b.hn) FILTER (
        WHERE b.reg_date = ds.period_date
          AND b.sex = '1'
    ) AS male_count,

    COUNT(DISTINCT b.hn) FILTER (
        WHERE b.reg_date = ds.period_date
          AND b.sex = '2'
    ) AS female_count,

    ROUND(
        COALESCE(
            AVG(b.los_days_discharged) FILTER (
                WHERE b.dch_date = ds.period_date
            ),
            0
        ),
        2
    ) AS avg_los_discharged

FROM day_series ds

LEFT JOIN base b
    ON b.reg_date <= ds.period_date
   AND (
        b.dch_date IS NULL
        OR b.dch_date >= ds.period_date
   )

GROUP BY ds.period_date
ORDER BY ds.period_date

SQL;
    }

    private function wardSql(): string
    {
        return $this->baseCteSql() . <<<'SQL'

SELECT
    ward_name,

    COUNT(DISTINCT an) FILTER (
        WHERE reg_date BETWEEN (SELECT start_date FROM params)
                           AND (SELECT end_date FROM params)
    ) AS admit_count,

    COUNT(DISTINCT an) FILTER (
        WHERE dch_date BETWEEN (SELECT start_date FROM params)
                           AND (SELECT end_date FROM params)
    ) AS discharge_count,

    COUNT(DISTINCT an) FILTER (
        WHERE reg_date <= (SELECT end_date FROM params)
          AND (
                dch_date IS NULL
                OR dch_date > (SELECT end_date FROM params)
          )
    ) AS current_admit_count,

    COUNT(DISTINCT hn) FILTER (
        WHERE reg_date <= (SELECT end_date FROM params)
          AND (
                dch_date IS NULL
                OR dch_date > (SELECT end_date FROM params)
          )
    ) AS current_patient_count,

    ROUND(
        COALESCE(
            AVG(los_days_current_or_discharged) FILTER (
                WHERE reg_date <= (SELECT end_date FROM params)
                  AND (
                        dch_date IS NULL
                        OR dch_date > (SELECT end_date FROM params)
                  )
            ),
            0
        ),
        2
    ) AS avg_los_current

FROM base

GROUP BY ward_name
ORDER BY current_admit_count DESC, admit_count DESC
LIMIT 20

SQL;
    }

    private function doctorSql(): string
    {
        return $this->baseCteSql() . <<<'SQL'

SELECT
    doctor_name,

    COUNT(DISTINCT an) FILTER (
        WHERE reg_date BETWEEN (SELECT start_date FROM params)
                           AND (SELECT end_date FROM params)
    ) AS admit_count,

    COUNT(DISTINCT hn) FILTER (
        WHERE reg_date BETWEEN (SELECT start_date FROM params)
                           AND (SELECT end_date FROM params)
    ) AS patient_count

FROM base

GROUP BY doctor_name
ORDER BY admit_count DESC
LIMIT 10

SQL;
    }

    private function pttypeSql(): string
    {
        return $this->baseCteSql() . <<<'SQL'

SELECT
    pttype_name,

    COUNT(DISTINCT an) FILTER (
        WHERE reg_date BETWEEN (SELECT start_date FROM params)
                           AND (SELECT end_date FROM params)
    ) AS admit_count,

    COUNT(DISTINCT hn) FILTER (
        WHERE reg_date BETWEEN (SELECT start_date FROM params)
                           AND (SELECT end_date FROM params)
    ) AS patient_count

FROM base

GROUP BY pttype_name
ORDER BY admit_count DESC
LIMIT 10

SQL;
    }

    private function ageGroupSql(): string
    {
        return $this->baseCteSql() . <<<'SQL'

SELECT
    age_group,
    COUNT(DISTINCT an) AS admit_count,
    COUNT(DISTINCT hn) AS patient_count

FROM (
    SELECT
        an,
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

    WHERE reg_date BETWEEN (SELECT start_date FROM params)
                       AND (SELECT end_date FROM params)
) x

GROUP BY
    age_group,
    age_group_sort

ORDER BY age_group_sort

SQL;
    }

    private function topDxSql(): string
    {
        return $this->baseCteSql() . <<<'SQL'

SELECT
    CASE
        WHEN NULLIF(trim(pdx), '') IS NULL THEN 'ไม่ระบุ'
        ELSE pdx
    END AS icd10,

    CASE
        WHEN NULLIF(trim(pdx), '') IS NULL THEN 'ไม่ระบุโรคหลัก'
        ELSE pdx_name
    END AS dx_name,

    COUNT(DISTINCT an) AS admit_count,
    COUNT(DISTINCT hn) AS patient_count

FROM base

WHERE reg_date BETWEEN (SELECT start_date FROM params)
                   AND (SELECT end_date FROM params)

GROUP BY
    CASE
        WHEN NULLIF(trim(pdx), '') IS NULL THEN 'ไม่ระบุ'
        ELSE pdx
    END,
    CASE
        WHEN NULLIF(trim(pdx), '') IS NULL THEN 'ไม่ระบุโรคหลัก'
        ELSE pdx_name
    END

ORDER BY admit_count DESC
LIMIT 10

SQL;
    }
}