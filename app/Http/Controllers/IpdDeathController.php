<?php

namespace App\Http\Controllers;

use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class IpdDeathController extends Controller
{
    /*
     * HOSxP PostgreSQL
     */
    private string $connection = 'pgsql';

    public function index(Request $request)
    {
        $today = Carbon::now('Asia/Bangkok')->toDateString();

        return view('ipd.death', [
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

            return response()->json([
                'ok' => true,

                'filters' => [
                    'start_date' => $startDate,
                    'end_date' => $endDate,
                    'updated_at' => Carbon::now('Asia/Bangkok')
                        ->format('d/m/Y H:i:s'),
                ],

                /*
                 * API นี้ส่งเฉพาะสถิติรวม
                 * ไม่มี CID / HN / AN / ชื่อผู้ป่วย / ผู้บันทึก
                 */
                'summary' => $this->normalizeSummary($summary),

                'daily' => $this->rowsToArray(
                    DB::connection($this->connection)->select(
                        $this->dailySql(),
                        $bindings
                    )
                ),

                'places' => $this->rowsToArray(
                    DB::connection($this->connection)->select(
                        $this->placeSql(),
                        $bindings
                    )
                ),

                'statuses' => $this->rowsToArray(
                    DB::connection($this->connection)->select(
                        $this->statusSql(),
                        $bindings
                    )
                ),

                'causes' => $this->rowsToArray(
                    DB::connection($this->connection)->select(
                        $this->causeSql(),
                        $bindings
                    )
                ),

                'other_causes' => $this->rowsToArray(
                    DB::connection($this->connection)->select(
                        $this->otherCauseSql(),
                        $bindings
                    )
                ),
            ]);
        } catch (\Throwable $e) {
            Log::error('IPD Death dashboard error', [
                'message' => $e->getMessage(),
                'file' => $e->getFile(),
                'line' => $e->getLine(),
            ]);

            return response()->json([
                'ok' => false,
                'message' => 'เกิดข้อผิดพลาดในการโหลดรายงานการเสียชีวิต IPD',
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
            'death_count' => (int) ($row['death_count'] ?? 0),
            'patient_count' => (int) ($row['patient_count'] ?? 0),
            'place_count' => (int) ($row['place_count'] ?? 0),
            'cause_count' => (int) ($row['cause_count'] ?? 0),
            'first_death_date' => $row['first_death_date'] ?? '-',
            'last_death_date' => $row['last_death_date'] ?? '-',
        ];
    }

    /*
     |--------------------------------------------------------------------------
     | Base CTE: สถิติการเสียชีวิต IPD เท่านั้น
     |--------------------------------------------------------------------------
     |
     | ใช้เงื่อนไขตาม Query ต้นฉบับ:
     | - กรองจาก ipt.dchdate
     | - เฉพาะ dchstts 08 และ 09
     |
     | ไม่มีการ SELECT ข้อมูลระบุตัวบุคคลออกจาก API
     | hn ถูกใช้ภายใน CTE เพื่อนับผู้ป่วยไม่ซ้ำเท่านั้น
     |
     | DISTINCT ON (ipt.an) ป้องกันการนับ AN ซ้ำ หาก death มีมากกว่า 1 record
     */

    private function baseCteSql(): string
    {
        return <<<'SQL'
WITH base AS (
    SELECT DISTINCT ON (TRIM(ipt.an::text))
        TRIM(ipt.an::text) AS an,
        TRIM(ipt.hn::text) AS hn,

        ipt.dchdate::date AS discharge_date,

        COALESCE(
            d.death_date::date,
            ipt.dchdate::date
        ) AS death_date,

        COALESCE(
            NULLIF(TRIM(dchstts.name), ''),
            NULLIF(TRIM(ipt.dchstts::text), ''),
            'ไม่ระบุสถานะ'
        ) AS discharge_status,

        COALESCE(
            NULLIF(TRIM(d.death_hospcode::text), ''),
            'ไม่ระบุรหัสสถานที่ตาย'
        ) AS death_hospcode,

        COALESCE(
            NULLIF(TRIM(dp.death_place_name), ''),
            'ไม่ระบุสถานที่ตาย'
        ) AS death_place,

        COALESCE(
            NULLIF(TRIM(d.death_diag_icd10::text), ''),
            '-'
        ) AS death_icd10,

        COALESCE(
            NULLIF(TRIM(icd10_nhso.description), ''),
            'ไม่ระบุสาเหตุการตาย'
        ) AS death_cause_name,

        CASE
            WHEN NULLIF(TRIM(d.death_diag_icd10::text), '') IS NOT NULL
                 AND NULLIF(TRIM(icd10_nhso.description), '') IS NOT NULL
                THEN TRIM(d.death_diag_icd10::text) || ' : ' || TRIM(icd10_nhso.description)

            WHEN NULLIF(TRIM(d.death_diag_icd10::text), '') IS NOT NULL
                THEN TRIM(d.death_diag_icd10::text)

            ELSE 'ไม่ระบุสาเหตุการตาย'
        END AS death_cause_display,

        COALESCE(
            NULLIF(TRIM(d.death_diag_other::text), ''),
            'ไม่ระบุภาวะอื่น'
        ) AS death_diag_other

    FROM ipt

    LEFT JOIN death d
        ON d.hn = ipt.hn

    LEFT JOIN death_place dp
        ON dp.death_place_id::text = d.death_place::text

    LEFT JOIN icd10_nhso
        ON d.death_diag_icd10 = icd10_nhso.code

    LEFT JOIN dchstts
        ON ipt.dchstts = dchstts.dchstts

    WHERE ipt.dchdate::date BETWEEN CAST(:start_date AS date)
                                AND CAST(:end_date AS date)

      AND ipt.dchstts IN ('08', '09')

    ORDER BY
        TRIM(ipt.an::text),
        d.death_date DESC NULLS LAST,
        d.death_time DESC NULLS LAST
)
SQL;
    }

    private function summarySql(): string
    {
        return $this->baseCteSql() . <<<'SQL'
SELECT
    COUNT(DISTINCT an) AS death_count,

    COUNT(DISTINCT NULLIF(hn, '')) AS patient_count,

    COUNT(DISTINCT NULLIF(death_place, 'ไม่ระบุสถานที่ตาย')) AS place_count,

    COUNT(DISTINCT NULLIF(death_icd10, '-')) AS cause_count,

    COALESCE(
        TO_CHAR(
            (MIN(death_date) + INTERVAL '543 years')::date,
            'DD/MM/YYYY'
        ),
        '-'
    ) AS first_death_date,

    COALESCE(
        TO_CHAR(
            (MAX(death_date) + INTERVAL '543 years')::date,
            'DD/MM/YYYY'
        ),
        '-'
    ) AS last_death_date

FROM base
SQL;
    }

    private function dailySql(): string
    {
        return $this->baseCteSql() . <<<'SQL'
SELECT
    death_date::text AS period_sort,

    TO_CHAR(
        (death_date + INTERVAL '543 years')::date,
        'DD/MM/YYYY'
    ) AS period_text,

    COUNT(DISTINCT an) AS death_count,

    COUNT(DISTINCT NULLIF(hn, '')) AS patient_count

FROM base

WHERE death_date IS NOT NULL

GROUP BY death_date

ORDER BY death_date
SQL;
    }

    private function placeSql(): string
    {
        return $this->baseCteSql() . <<<'SQL'
SELECT
    death_hospcode,
    death_place,

    COUNT(DISTINCT an) AS death_count,

    COUNT(DISTINCT NULLIF(hn, '')) AS patient_count

FROM base

GROUP BY
    death_hospcode,
    death_place

ORDER BY
    death_count DESC,
    death_place ASC

LIMIT 10
SQL;
    }

    private function statusSql(): string
    {
        return $this->baseCteSql() . <<<'SQL'
SELECT
    discharge_status,

    COUNT(DISTINCT an) AS death_count,

    COUNT(DISTINCT NULLIF(hn, '')) AS patient_count

FROM base

GROUP BY discharge_status

ORDER BY
    death_count DESC,
    discharge_status ASC
SQL;
    }

    private function causeSql(): string
    {
        return $this->baseCteSql() . <<<'SQL'
SELECT
    death_icd10,
    death_cause_display,

    COUNT(DISTINCT an) AS death_count,

    COUNT(DISTINCT NULLIF(hn, '')) AS patient_count

FROM base

GROUP BY
    death_icd10,
    death_cause_display

ORDER BY
    death_count DESC,
    death_cause_display ASC

LIMIT 10
SQL;
    }

    private function otherCauseSql(): string
    {
        return $this->baseCteSql() . <<<'SQL'
SELECT
    death_diag_other,

    COUNT(DISTINCT an) AS death_count,

    COUNT(DISTINCT NULLIF(hn, '')) AS patient_count

FROM base

WHERE death_diag_other <> 'ไม่ระบุภาวะอื่น'

GROUP BY death_diag_other

ORDER BY
    death_count DESC,
    death_diag_other ASC

LIMIT 10
SQL;
    }
}
