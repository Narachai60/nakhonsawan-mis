<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\View\View;

class ErDashboardController extends Controller
{
    /* ER หลัก: PostgreSQL HOSxP | ระดับความเร่งด่วน: er_emergency_type | Refer: MySQL */
    private string $hisConnection = 'pgsql';
    private string $referConnection = 'mysql2';

    public function index(Request $request): View
    {
        $today = Carbon::now('Asia/Bangkok')->toDateString();

        return view('er.index', [
            'startDate' => $request->query('start_date', $today),
            'endDate' => $request->query('end_date', $today),
        ]);
    }

    public function data(Request $request): JsonResponse
    {
        try {
            $today = Carbon::now('Asia/Bangkok')->toDateString();
            $startDate = $this->safeDate($request->query('start_date'), $today);
            $endDate = $this->safeDate($request->query('end_date'), $today);

            if ($startDate > $endDate) {
                [$startDate, $endDate] = [$endDate, $startDate];
            }

            $days = Carbon::parse($startDate)->diffInDays(Carbon::parse($endDate)) + 1;

            if ($days > 366) {
                return response()->json([
                    'ok' => false,
                    'message' => 'เลือกช่วงวันที่ได้ไม่เกิน 366 วันต่อครั้ง',
                ], 422);
            }

            $cacheKey = 'er_dashboard_v3_' . md5($startDate . '_' . $endDate);

            $payload = Cache::remember($cacheKey, now()->addSeconds(60), function () use ($startDate, $endDate) {
                $triageColumn = $this->triageColumn();
                $bindings = ['start_date' => $startDate, 'end_date' => $endDate];

                $summary = $this->firstRow($this->pg()->select($this->summarySql($triageColumn), $bindings));
                $revisit = $this->firstRow($this->pg()->select($this->revisitSql($triageColumn), $bindings));

                return [
                    'summary' => $this->normalizeSummary(array_merge($summary, $revisit)),
                    'daily' => $this->rows($this->pg()->select($this->dailySql($triageColumn), $bindings)),
                    'hourly' => $this->rows($this->pg()->select($this->hourlySql($triageColumn), $bindings)),
                    'shifts' => $this->rows($this->pg()->select($this->shiftSql($triageColumn), $bindings)),
                    'gender' => $this->rows($this->pg()->select($this->genderSql($triageColumn), $bindings)),
                    'age_groups' => $this->rows($this->pg()->select($this->ageSql($triageColumn), $bindings)),
                    'pttypes' => $this->rows($this->pg()->select($this->pttypeSql($triageColumn), $bindings)),
                    'doctors' => $this->rows($this->pg()->select($this->doctorSql($triageColumn), $bindings)),
                    'top_dx' => $this->rows($this->pg()->select($this->topDxSql($triageColumn), $bindings)),
                    'clinical_groups' => $this->rows($this->pg()->select($this->clinicalGroupSql($triageColumn), $bindings)),
                    'triage' => [
                        'available' => true,
                        'source_column' => 'er_regist.er_emergency_type -> er_emergency_type.name',
                        'rows' => $this->rows(
                            $this->pg()->select(
                                $this->triageSql($triageColumn),
                                $bindings
                            )
                        ),
                    ],
                    'referral' => $this->referralData($startDate, $endDate),
                ];
            });

            return response()->json([
                'ok' => true,
                'filters' => [
                    'start_date' => $startDate,
                    'end_date' => $endDate,
                    'days' => $days,
                    'updated_at' => Carbon::now('Asia/Bangkok')->format('d/m/Y H:i:s'),
                ],
                ...$payload,
            ]);
        } catch (\Throwable $e) {
            Log::error('ER dashboard error', [
                'message' => $e->getMessage(),
                'file' => $e->getFile(),
                'line' => $e->getLine(),
            ]);

            return response()->json([
                'ok' => false,
                'message' => 'เกิดข้อผิดพลาดในการโหลดข้อมูล ER: ' . $e->getMessage(),
                'error' => $e->getMessage(),
            ], 500);
        }
    }

    private function pg()
    {
        return DB::connection($this->hisConnection);
    }

    private function safeDate(?string $date, string $fallback): string
    {
        try {
            return $date ? Carbon::parse($date)->toDateString() : $fallback;
        } catch (\Throwable) {
            return $fallback;
        }
    }

    private function rows(array $rows): array
    {
        return collect($rows)->map(static fn($row) => (array) $row)->values()->all();
    }

    private function firstRow(array $rows): array
    {
        return count($rows) > 0 ? (array) $rows[0] : [];
    }

    private function normalizeSummary(array $row): array
    {
        return array_merge([
            'visit_count' => 0,
            'patient_count' => 0,
            'new_patient_count' => 0,
            'admit_count' => 0,
            'admit_rate' => 0,
            'trauma_count' => 0,
            'trauma_rate' => 0,
            'psych_count' => 0,
            'psych_rate' => 0,
            'child_count' => 0,
            'elderly_count' => 0,
            'male_count' => 0,
            'female_count' => 0,
            'unknown_sex_count' => 0,
            'avg_age' => 0,
            'first_visit_time' => '-',
            'last_visit_time' => '-',
            'revisit_72h_count' => 0,
            'revisit_72h_rate' => 0,
        ], $row);
    }

    /**
     * ระดับความเร่งด่วน ER ใช้โครงสร้างที่ตรวจสอบแล้ว:
     *
     * er_regist.er_emergency_type
     *      LEFT JOIN er_emergency_type
     *          ON er_regist.er_emergency_type = er_emergency_type.er_emergency_type
     *
     * โดยใช้ er_emergency_type.name เป็นชื่อระดับที่แสดงผล
     */
    private function triageColumn(): ?string
    {
        return 'er_emergency_type';
    }

    private function triageExpression(?string $column): string
    {
        /*
         * `eet` คือ alias ของตาราง er_emergency_type ใน baseSql()
         * fallback เป็นรหัสจาก er_regist กรณีตารางแม่ไม่มีชื่อระดับ
         */
        return <<<SQL
COALESCE(
    NULLIF(BTRIM(eet.name::text), ''),
    NULLIF(BTRIM(er.er_emergency_type::text), ''),
    'ไม่ระบุ'
)
SQL;
    }

    private function baseSql(?string $triageColumn): string
    {
        $triage = $this->triageExpression($triageColumn);

        return <<<SQL
WITH params AS (
    SELECT CAST(:start_date AS date) AS start_date,
           CAST(:end_date AS date) AS end_date
),
base AS (
    SELECT
        o.vn,
        o.hn,
        o.vstdate::date AS visit_date,
        NULLIF(SUBSTRING(o.vsttime::text FROM '([0-9]{1,2}:[0-9]{2}:[0-9]{2})'), '')::time AS visit_time,
        (
            o.vstdate::date + COALESCE(
                NULLIF(SUBSTRING(o.vsttime::text FROM '([0-9]{1,2}:[0-9]{2}:[0-9]{2})'), '')::time,
                TIME '00:00:00'
            )
        ) AS visit_at,
        COALESCE(NULLIF(BTRIM(vs.pdx), ''), '') AS pdx,
        COALESCE(ic.name, 'ไม่ระบุชื่อโรค') AS pdx_name,
        COALESCE(NULLIF(BTRIM(d.name), ''), 'ไม่ระบุแพทย์') AS doctor_name,
        COALESCE(NULLIF(BTRIM(pt.name), ''), 'ไม่ระบุสิทธิ') AS pttype_name,
        p.sex,
        CASE WHEN p.sex = '1' THEN 'ชาย' WHEN p.sex = '2' THEN 'หญิง' ELSE 'ไม่ระบุ' END AS sex_name,
        p.firstday::date AS firstday,
        CASE WHEN p.birthday IS NULL THEN NULL
             ELSE EXTRACT(YEAR FROM age(o.vstdate::date, p.birthday::date))::int END AS age_y,
        CASE WHEN EXISTS (SELECT 1 FROM ipt i WHERE i.vn = o.vn) THEN 1 ELSE 0 END AS admit_flag,
        CASE WHEN COALESCE(NULLIF(BTRIM(vs.pdx), ''), '') ~ '^F' THEN 1 ELSE 0 END AS psych_flag,
        CASE WHEN COALESCE(NULLIF(BTRIM(vs.pdx), ''), '') ~ '^(S|T|V|W|X|Y)' THEN 1 ELSE 0 END AS trauma_flag,
        {$triage} AS triage_value
    FROM er_regist er
    LEFT JOIN er_emergency_type eet
        ON er.er_emergency_type = eet.er_emergency_type
    INNER JOIN ovst o ON o.vn = er.vn
    LEFT JOIN vn_stat vs ON vs.vn = o.vn
    LEFT JOIN icd101 ic ON ic.code = vs.pdx
    LEFT JOIN patient p ON p.hn = o.hn
    LEFT JOIN doctor d ON d.code = o.doctor
    LEFT JOIN pttype pt ON pt.pttype = o.pttype
    CROSS JOIN params pa
    WHERE o.vstdate::date BETWEEN pa.start_date AND pa.end_date
)
SQL;
    }

    private function summarySql(?string $triageColumn): string
    {
        return $this->baseSql($triageColumn) . <<<'SQL'
SELECT
    COUNT(DISTINCT vn) AS visit_count,
    COUNT(DISTINCT hn) AS patient_count,
    COUNT(DISTINCT hn) FILTER (WHERE firstday BETWEEN (SELECT start_date FROM params) AND (SELECT end_date FROM params)) AS new_patient_count,
    COUNT(DISTINCT vn) FILTER (WHERE admit_flag = 1) AS admit_count,
    ROUND((COUNT(DISTINCT vn) FILTER (WHERE admit_flag = 1))::numeric / NULLIF(COUNT(DISTINCT vn), 0) * 100, 2) AS admit_rate,
    COUNT(DISTINCT vn) FILTER (WHERE trauma_flag = 1) AS trauma_count,
    ROUND((COUNT(DISTINCT vn) FILTER (WHERE trauma_flag = 1))::numeric / NULLIF(COUNT(DISTINCT vn), 0) * 100, 2) AS trauma_rate,
    COUNT(DISTINCT vn) FILTER (WHERE psych_flag = 1) AS psych_count,
    ROUND((COUNT(DISTINCT vn) FILTER (WHERE psych_flag = 1))::numeric / NULLIF(COUNT(DISTINCT vn), 0) * 100, 2) AS psych_rate,
    COUNT(DISTINCT vn) FILTER (WHERE age_y BETWEEN 0 AND 14) AS child_count,
    COUNT(DISTINCT vn) FILTER (WHERE age_y >= 60) AS elderly_count,
    COUNT(DISTINCT vn) FILTER (WHERE sex = '1') AS male_count,
    COUNT(DISTINCT vn) FILTER (WHERE sex = '2') AS female_count,
    COUNT(DISTINCT vn) FILTER (WHERE sex IS NULL OR sex NOT IN ('1', '2')) AS unknown_sex_count,
    ROUND(COALESCE(AVG(age_y), 0), 2) AS avg_age,
    COALESCE(TO_CHAR(MIN(visit_time), 'HH24:MI:SS'), '-') AS first_visit_time,
    COALESCE(TO_CHAR(MAX(visit_time), 'HH24:MI:SS'), '-') AS last_visit_time
FROM base
SQL;
    }

    /**
     * ผู้รับบริการ ER ที่กลับมา ER ซ้ำภายใน 72 ชั่วโมง
     *
     * ใช้ CTE แยก flag ก่อน แล้วค่อย aggregate ภายนอก
     * เพื่อหลีกเลี่ยง PostgreSQL syntax error จาก FILTER/CAST ซ้อนกัน
     */
    private function revisitSql(?string $triageColumn): string
    {
        return $this->baseSql($triageColumn) . <<<'SQL'
, revisit AS (
    SELECT
        b.vn,
        CASE
            WHEN EXISTS (
                SELECT 1
                FROM er_regist er2
                INNER JOIN ovst o2
                    ON o2.vn = er2.vn
                WHERE o2.hn = b.hn
                  AND o2.vn <> b.vn
                  AND (
                        o2.vstdate::date
                        + COALESCE(
                            NULLIF(
                                SUBSTRING(
                                    o2.vsttime::text
                                    FROM '([0-9]{1,2}:[0-9]{2}:[0-9]{2})'
                                ),
                                ''
                            )::time,
                            TIME '00:00:00'
                        )
                      ) > b.visit_at
                  AND (
                        o2.vstdate::date
                        + COALESCE(
                            NULLIF(
                                SUBSTRING(
                                    o2.vsttime::text
                                    FROM '([0-9]{1,2}:[0-9]{2}:[0-9]{2})'
                                ),
                                ''
                            )::time,
                            TIME '00:00:00'
                        )
                      ) <= b.visit_at + INTERVAL '72 hours'
            )
            THEN 1
            ELSE 0
        END AS revisit_72h_flag
    FROM base b
)
SELECT
    COUNT(DISTINCT vn) FILTER (
        WHERE revisit_72h_flag = 1
    ) AS revisit_72h_count,

    ROUND(
        (
            COUNT(DISTINCT vn) FILTER (
                WHERE revisit_72h_flag = 1
            )
        )::numeric
        / NULLIF(COUNT(DISTINCT vn), 0) * 100,
        2
    ) AS revisit_72h_rate
FROM revisit
SQL;
    }

    private function dailySql(?string $triageColumn): string
    {
        return $this->baseSql($triageColumn) . <<<'SQL'
SELECT
    visit_date::text AS period_sort,
    TO_CHAR((visit_date + INTERVAL '543 years')::date, 'DD/MM/YYYY') AS period_text,
    COUNT(DISTINCT vn) AS visit_count,
    COUNT(DISTINCT hn) AS patient_count,
    COUNT(DISTINCT vn) FILTER (WHERE admit_flag = 1) AS admit_count,
    COUNT(DISTINCT vn) FILTER (WHERE trauma_flag = 1) AS trauma_count,
    COUNT(DISTINCT vn) FILTER (WHERE psych_flag = 1) AS psych_count
FROM base
GROUP BY visit_date
ORDER BY visit_date
SQL;
    }

    private function hourlySql(?string $triageColumn): string
    {
        return $this->baseSql($triageColumn) . <<<'SQL'
, hours AS (
    SELECT generate_series(0, 23) AS hour_value
), hourly AS (
    SELECT EXTRACT(HOUR FROM visit_time)::int AS hour_value, COUNT(DISTINCT vn) AS visit_count
    FROM base WHERE visit_time IS NOT NULL
    GROUP BY EXTRACT(HOUR FROM visit_time)
)
SELECT LPAD(hours.hour_value::text, 2, '0') || ':00' AS hour_text,
       COALESCE(hourly.visit_count, 0) AS visit_count
FROM hours
LEFT JOIN hourly ON hourly.hour_value = hours.hour_value
ORDER BY hours.hour_value
SQL;
    }

    private function shiftSql(?string $triageColumn): string
    {
        return $this->baseSql($triageColumn) . <<<'SQL'
SELECT shift_name, COUNT(DISTINCT vn) AS visit_count
FROM (
    SELECT vn,
        CASE
            WHEN visit_time IS NULL THEN 'ไม่ระบุเวลา'
            WHEN EXTRACT(HOUR FROM visit_time) BETWEEN 7 AND 14 THEN 'เวรเช้า 07:00-14:59'
            WHEN EXTRACT(HOUR FROM visit_time) BETWEEN 15 AND 22 THEN 'เวรบ่าย 15:00-22:59'
            ELSE 'เวรดึก 23:00-06:59'
        END AS shift_name,
        CASE
            WHEN visit_time IS NULL THEN 4
            WHEN EXTRACT(HOUR FROM visit_time) BETWEEN 7 AND 14 THEN 1
            WHEN EXTRACT(HOUR FROM visit_time) BETWEEN 15 AND 22 THEN 2
            ELSE 3
        END AS sort_no
    FROM base
) x
GROUP BY shift_name, sort_no
ORDER BY sort_no
SQL;
    }

    private function genderSql(?string $triageColumn): string
    {
        return $this->baseSql($triageColumn) . <<<'SQL'
SELECT sex_name, COUNT(DISTINCT vn) AS visit_count
FROM base
GROUP BY sex_name
ORDER BY CASE sex_name WHEN 'ชาย' THEN 1 WHEN 'หญิง' THEN 2 ELSE 3 END
SQL;
    }

    private function ageSql(?string $triageColumn): string
    {
        return $this->baseSql($triageColumn) . <<<'SQL'
SELECT age_group, COUNT(DISTINCT vn) AS visit_count
FROM (
    SELECT vn,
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
            WHEN age_y BETWEEN 0 AND 4 THEN 1 WHEN age_y BETWEEN 5 AND 14 THEN 2
            WHEN age_y BETWEEN 15 AND 24 THEN 3 WHEN age_y BETWEEN 25 AND 44 THEN 4
            WHEN age_y BETWEEN 45 AND 59 THEN 5 WHEN age_y >= 60 THEN 6 ELSE 7
        END AS sort_no
    FROM base
) x
GROUP BY age_group, sort_no
ORDER BY sort_no
SQL;
    }

    private function pttypeSql(?string $triageColumn): string
    {
        return $this->baseSql($triageColumn) . <<<'SQL'
SELECT pttype_name, COUNT(DISTINCT vn) AS visit_count
FROM base
GROUP BY pttype_name
ORDER BY visit_count DESC, pttype_name
LIMIT 10
SQL;
    }

    private function doctorSql(?string $triageColumn): string
    {
        return $this->baseSql($triageColumn) . <<<'SQL'
SELECT doctor_name, COUNT(DISTINCT vn) AS visit_count,
       COUNT(DISTINCT vn) FILTER (WHERE admit_flag = 1) AS admit_count
FROM base
GROUP BY doctor_name
ORDER BY visit_count DESC, doctor_name
LIMIT 10
SQL;
    }

    private function topDxSql(?string $triageColumn): string
    {
        return $this->baseSql($triageColumn) . <<<'SQL'
SELECT pdx AS icd10, MAX(pdx_name) AS dx_name, COUNT(DISTINCT vn) AS visit_count,
       COUNT(DISTINCT vn) FILTER (WHERE admit_flag = 1) AS admit_count
FROM base
WHERE pdx <> ''
GROUP BY pdx
ORDER BY visit_count DESC, pdx
LIMIT 10
SQL;
    }

    private function clinicalGroupSql(?string $triageColumn): string
    {
        return $this->baseSql($triageColumn) . <<<'SQL'
SELECT clinical_group, COUNT(DISTINCT vn) AS visit_count
FROM (
    SELECT vn,
        CASE
            WHEN psych_flag = 1 THEN 'จิตเวช (F00-F99)'
            WHEN trauma_flag = 1 THEN 'อุบัติเหตุ/บาดเจ็บ (S-T,V-Y)'
            WHEN pdx ~ '^O' THEN 'สูติกรรม (O00-O99)'
            WHEN pdx ~ '^(J|R05|R06)' THEN 'ระบบทางเดินหายใจ'
            WHEN pdx ~ '^(I|R07)' THEN 'หัวใจและหลอดเลือด'
            ELSE 'โรค/อาการทั่วไปอื่น ๆ'
        END AS clinical_group
    FROM base
) x
GROUP BY clinical_group
ORDER BY visit_count DESC, clinical_group
SQL;
    }

    private function triageSql(?string $triageColumn): string
    {
        return $this->baseSql($triageColumn) . <<<'SQL'
SELECT COALESCE(triage_value, 'ไม่ระบุ') AS triage_name,
       COUNT(DISTINCT vn) AS visit_count
FROM base
GROUP BY COALESCE(triage_value, 'ไม่ระบุ')
ORDER BY visit_count DESC, triage_name
SQL;
    }

    private function referralData(string $startDate, string $endDate): array
    {
        $connections = config('database.connections', []);

        if (!is_array($connections) || !array_key_exists($this->referConnection, $connections)) {
            return [
                'available' => false,
                'message' => 'ไม่พบ database connection mysql2',
                'summary' => ['refer_out_count' => 0, 'refer_in_count' => 0],
                'destinations' => [],
                'sources' => [],
            ];
        }

        try {
            $bindings = ['start_date' => $startDate, 'end_date' => $endDate];
            $db = DB::connection($this->referConnection);

            return [
                'available' => true,
                'message' => null,
                'summary' => array_merge(
                    ['refer_out_count' => 0, 'refer_in_count' => 0],
                    $this->firstRow($db->select($this->referSummarySql(), $bindings))
                ),
                'destinations' => $this->rows($db->select($this->referDestinationSql(), $bindings)),
                'sources' => $this->rows($db->select($this->referSourceSql(), $bindings)),
            ];
        } catch (\Throwable $e) {
            Log::warning('ER referral data unavailable', ['message' => $e->getMessage()]);

            return [
                'available' => false,
                'message' => 'ไม่สามารถโหลดข้อมูล Refer In / Refer Out ได้',
                'summary' => ['refer_out_count' => 0, 'refer_in_count' => 0],
                'destinations' => [],
                'sources' => [],
            ];
        }
    }

    private function referCondition(string $a): string
    {
        return "(LOWER(COALESCE(NULLIF(TRIM({$a}.referout_patient_type), ''), '')) = 'er'"
            . " OR UPPER(COALESCE({$a}.station_name, '')) LIKE '%ER%'"
            . " OR UPPER(COALESCE({$a}.location_name, '')) LIKE '%ER%'"
            . " OR COALESCE(NULLIF(TRIM({$a}.level_acute), ''), '0') NOT IN ('0', 'NULL'))";
    }

    private function referSummarySql(): string
    {
        $out = $this->referCondition('ro');
        $in = $this->referCondition('rr');

        return <<<SQL
SELECT
    (SELECT COUNT(*) FROM referout ro
     WHERE ro.refer_date >= :start_date
       AND ro.refer_date < DATE_ADD(:end_date, INTERVAL 1 DAY)
       AND {$out}) AS refer_out_count,
    (SELECT COUNT(*) FROM referout_reply rr
     WHERE rr.referout_date >= :start_date
       AND rr.referout_date < DATE_ADD(:end_date, INTERVAL 1 DAY)
       AND {$in}) AS refer_in_count
SQL;
    }

    private function referDestinationSql(): string
    {
        $condition = $this->referCondition('ro');

        return <<<SQL
SELECT COALESCE(NULLIF(TRIM(h.hospname), ''), CONCAT('รพ.รหัส ', COALESCE(NULLIF(TRIM(ro.refer_hospcode), ''), 'ไม่ระบุ'))) AS hospital_name,
       COUNT(*) AS refer_count
FROM referout ro
LEFT JOIN hospcode h ON TRIM(h.hospcode) = TRIM(ro.refer_hospcode)
WHERE ro.refer_date >= :start_date
  AND ro.refer_date < DATE_ADD(:end_date, INTERVAL 1 DAY)
  AND {$condition}
GROUP BY hospital_name
ORDER BY refer_count DESC, hospital_name
LIMIT 10
SQL;
    }

    private function referSourceSql(): string
    {
        $condition = $this->referCondition('rr');

        return <<<SQL
SELECT COALESCE(NULLIF(TRIM(h.hospname), ''), CONCAT('รพ.รหัส ', COALESCE(NULLIF(TRIM(rr.hcode), ''), NULLIF(TRIM(rr.refer_hospcode), ''), 'ไม่ระบุ'))) AS hospital_name,
       COUNT(*) AS refer_count
FROM referout_reply rr
LEFT JOIN hospcode h ON TRIM(h.hospcode) = COALESCE(NULLIF(TRIM(rr.hcode), ''), NULLIF(TRIM(rr.refer_hospcode), ''))
WHERE rr.referout_date >= :start_date
  AND rr.referout_date < DATE_ADD(:end_date, INTERVAL 1 DAY)
  AND {$condition}
GROUP BY hospital_name
ORDER BY refer_count DESC, hospital_name
LIMIT 10
SQL;
    }
}
