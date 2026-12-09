<?php

namespace App\Http\Controllers;

use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class ReferController extends Controller
{
    private string $connection = 'mysql2';

    public function index(Request $request)
    {
        $today = Carbon::now('Asia/Bangkok')->toDateString();

        return view('refer.index', [
            'startDate' => $request->query('start_date', $today),
            'endDate' => $request->query('end_date', $today),
        ]);
    }

    public function data(Request $request)
    {
        try {
            $today = Carbon::now('Asia/Bangkok')->toDateString();

            $startDate = $this->safeDate($request->query('start_date'), $today);
            $endDate = $this->safeDate($request->query('end_date'), $today);

            if ($startDate > $endDate) {
                [$startDate, $endDate] = [$endDate, $startDate];
            }

            /*
             * Query Refer Out/Refer In และ Refer Back ใช้ named bindings คนละชุด
             * เพื่อไม่ให้ PDO bind parameter ที่ไม่ได้อยู่ใน SQL ของแต่ละ query
             */
            $referBindings = [
                'start_date_out' => $startDate,
                'end_date_out' => $endDate,
                'start_date_in' => $startDate,
                'end_date_in' => $endDate,
            ];

            $referBackBindings = [
                'start_date_back' => $startDate,
                'end_date_back' => $endDate,
            ];

            /*
             * เปลี่ยน version key เพื่อไม่ให้ติด cache จาก Dashboard รุ่นก่อนเพิ่ม Refer Back
             */
            $cacheKey = 'refer_dashboard_v9_reply_' . md5($startDate . '_' . $endDate);

            $data = Cache::remember(
                $cacheKey,
                now()->addSeconds(60),
                function () use ($referBindings, $referBackBindings) {
                    $referSummary = $this->normalizeSummary(
                        $this->firstRow(
                            DB::connection($this->connection)->select(
                                $this->summarySql(),
                                $referBindings
                            )
                        )
                    );

                    $referBackSummary = $this->normalizeReferBackSummary(
                        $this->firstRow(
                            DB::connection($this->connection)->select(
                                $this->referBackSummarySql(),
                                $referBackBindings
                            )
                        )
                    );

                    return [
                        /*
                         * เก็บค่า Refer Back ไว้ใน summary ด้วย
                         * เพื่อรองรับหน้า Blade ที่อ่าน summary โดยตรง
                         * และยังมี refer_back แยกสำหรับกราฟ/ตารางเฉพาะ Refer Back
                         */
                        'summary' => array_merge($referSummary, $referBackSummary),

                        'daily' => $this->rowsToArray(
                            DB::connection($this->connection)->select(
                                $this->dailySql(),
                                $referBindings
                            )
                        ),

                        'destinations' => $this->rowsToArray(
                            DB::connection($this->connection)->select(
                                $this->destinationSql(),
                                $referBindings
                            )
                        ),

                        'departments' => $this->rowsToArray(
                            DB::connection($this->connection)->select(
                                $this->departmentSql(),
                                $referBindings
                            )
                        ),

                        'reasons' => $this->rowsToArray(
                            DB::connection($this->connection)->select(
                                $this->reasonSql(),
                                $referBindings
                            )
                        ),

                        'urgencies' => $this->rowsToArray(
                            DB::connection($this->connection)->select(
                                $this->urgencySql(),
                                $referBindings
                            )
                        ),

                        /*
                         * ใส่ไว้กันหน้า view เก่าที่อาจยังเรียก statuses
                         */
                        'statuses' => [],

                        'top_dx' => $this->rowsToArray(
                            DB::connection($this->connection)->select(
                                $this->topDxSql(),
                                $referBindings
                            )
                        ),

                        /*
                         * Refer Back แยกออกจาก Refer Out / Refer In
                         * เพื่อไม่ให้ยอดชุดเดิมถูกนับซ้ำ
                         */
                        'refer_back' => [
                            'summary' => $referBackSummary,

                            'daily' => $this->rowsToArray(
                                DB::connection($this->connection)->select(
                                    $this->referBackDailySql(),
                                    $referBackBindings
                                )
                            ),

                            'reasons' => $this->rowsToArray(
                                DB::connection($this->connection)->select(
                                    $this->referBackReasonSql(),
                                    $referBackBindings
                                )
                            ),

                            'sources' => $this->rowsToArray(
                                DB::connection($this->connection)->select(
                                    $this->referBackSourceSql(),
                                    $referBackBindings
                                )
                            ),

                            'patient_types' => $this->rowsToArray(
                                DB::connection($this->connection)->select(
                                    $this->referBackPatientTypeSql(),
                                    $referBackBindings
                                )
                            ),

                            'details' => $this->rowsToArray(
                                DB::connection($this->connection)->select(
                                    $this->referBackDetailSql(),
                                    $referBackBindings
                                )
                            ),
                        ],
                    ];
                }
            );

            return response()->json(array_merge([
                'ok' => true,
                'filters' => [
                    'start_date' => $startDate,
                    'end_date' => $endDate,
                    'updated_at' => Carbon::now('Asia/Bangkok')->format('d/m/Y H:i:s'),
                ],
            ], $data));
        } catch (\Throwable $e) {
            Log::error('Refer dashboard error', [
                'message' => $e->getMessage(),
                'file' => $e->getFile(),
                'line' => $e->getLine(),
            ]);

            return response()->json([
                'ok' => false,
                'message' => 'เกิดข้อผิดพลาดในการโหลดข้อมูล Refer',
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

    private function rowsToArray(array $rows)
    {
        return collect($rows)->map(function ($row) {
            return (array) $row;
        })->values();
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
            'refer_count' => 0,
            'patient_count' => 0,
            'refer_out_count' => 0,
            'refer_in_count' => 0,
            'emergency_count' => 0,
            'normal_count' => 0,
            'avg_age' => 0,
            'first_refer_time' => '-',
            'last_refer_time' => '-',
        ];

        return array_merge($defaults, $row);
    }

    private function normalizeReferBackSummary(array $row): array
    {
        $defaults = [
            'refer_back_count' => 0,
            'coordination_count' => 0,
            'getback_count' => 0,
            'intermediate_care_count' => 0,
            'avg_barthel_index' => 0,
        ];

        return array_merge($defaults, $row);
    }

    /**
     * ชุดข้อมูล Refer Back จาก referback_reply
     *
     * referback_reply คือรายการ Refer Back ที่รับ/บันทึกเข้ามาแล้ว
     * จึงใช้ referback_date และ referback_time เป็นวันที่/เวลาของ Refer Back
     * ส่วนต้นทางใช้ from_hospname โดยตรง เพราะเป็นชื่อโรงพยาบาลที่มากับรายการ
     */
    private function referBackBaseSql(): string
    {
        return <<<'SQL'
FROM (
    SELECT
        TRIM(rb.referback_no) AS refer_id,
        TRIM(rb.referout_no) AS referout_no,
        TRIM(rb.hn) AS hn,
        TRIM(rb.cid) AS cid,

        DATE(rb.referback_date) AS refer_date_value,

        CASE
            WHEN rb.referback_time IS NULL
                 OR TRIM(CAST(rb.referback_time AS CHAR)) = ''
                THEN rb.referback_date

            WHEN LENGTH(TRIM(CAST(rb.referback_time AS CHAR))) = 5
                THEN TIMESTAMP(
                    DATE(rb.referback_date),
                    TIME(CONCAT(TRIM(CAST(rb.referback_time AS CHAR)), ':00'))
                )

            ELSE TIMESTAMP(
                DATE(rb.referback_date),
                TIME(TRIM(CAST(rb.referback_time AS CHAR)))
            )
        END AS refer_datetime_value,

        /*
         * ใช้ชื่อโรงพยาบาลต้นทางจาก referback_reply โดยตรง
         * ฟิลด์ในฐานเดิมเป็น tis620 จึงแปลงเป็น utf8mb4 ก่อนใช้ร่วมกับข้อความ fallback
         */
        COALESCE(
            NULLIF(
                TRIM(CONVERT(rb.from_hospname USING utf8mb4)) COLLATE utf8mb4_unicode_ci,
                _utf8mb4''
            ),
            CONCAT(
                _utf8mb4'รพ.รหัส ',
                COALESCE(
                    NULLIF(
                        TRIM(CONVERT(rb.refer_hospcode USING utf8mb4)) COLLATE utf8mb4_unicode_ci,
                        _utf8mb4''
                    ),
                    _utf8mb4'ไม่ระบุ'
                )
            )
        ) COLLATE utf8mb4_unicode_ci AS origin_hospital_name,

        COALESCE(
            NULLIF(
                TRIM(CONVERT(rb.to_hospname USING utf8mb4)) COLLATE utf8mb4_unicode_ci,
                _utf8mb4''
            ),
            _utf8mb4'ไม่ระบุโรงพยาบาลปลายทาง'
        ) COLLATE utf8mb4_unicode_ci AS destination_hospital_name,

        COALESCE(
            NULLIF(
                TRIM(CONVERT(rb.cause_referback_name USING utf8mb4)) COLLATE utf8mb4_unicode_ci,
                _utf8mb4''
            ),
            CONCAT(
                _utf8mb4'รหัสเหตุผล ',
                COALESCE(
                    NULLIF(
                        TRIM(CONVERT(rb.cause_referback_id USING utf8mb4)) COLLATE utf8mb4_unicode_ci,
                        _utf8mb4''
                    ),
                    _utf8mb4'ไม่ระบุ'
                )
            )
        ) COLLATE utf8mb4_unicode_ci AS reason_name,

        COALESCE(
            NULLIF(
                TRIM(CONVERT(rb.referback_patient_type USING utf8mb4)) COLLATE utf8mb4_unicode_ci,
                _utf8mb4''
            ),
            _utf8mb4'ไม่ระบุประเภทผู้ป่วย'
        ) COLLATE utf8mb4_unicode_ci AS patient_type_name,

        CASE
            WHEN NULLIF(TRIM(CAST(rb.coordination_date AS CHAR)), '') IS NOT NULL
                 AND TRIM(CAST(rb.coordination_date AS CHAR)) NOT IN (
                     '0000-00-00',
                     '0000-00-00 00:00:00'
                 )
                THEN 1
            ELSE 0
        END AS coordination_flag,

        CASE
            WHEN NULLIF(TRIM(CAST(rb.getback_date AS CHAR)), '') IS NOT NULL
                 AND TRIM(CAST(rb.getback_date AS CHAR)) NOT IN (
                     '0000-00-00',
                     '0000-00-00 00:00:00'
                 )
                THEN 1
            ELSE 0
        END AS getback_flag,

        CASE
            WHEN LOWER(TRIM(COALESCE(CAST(rb.intermediate_care AS CHAR), ''))) IN (
                '1',
                'y',
                'yes',
                'true',
                't'
            )
                THEN 1
            ELSE 0
        END AS intermediate_care_flag,

        CASE
            WHEN TRIM(COALESCE(CAST(rb.barthel_index AS CHAR), '')) REGEXP '^[0-9]+$|^[0-9]+[.][0-9]+$'
                THEN CAST(rb.barthel_index AS DECIMAL(10, 2))
            ELSE NULL
        END AS barthel_index_value

    FROM referback_reply rb

    WHERE rb.referback_date IS NOT NULL
      AND rb.referback_date >= :start_date_back
      AND rb.referback_date < DATE_ADD(:end_date_back, INTERVAL 1 DAY)
) base
SQL;
    }

    private function referBackSummarySql(): string
    {
        $from = $this->referBackBaseSql();

        return <<<SQL
SELECT
    COUNT(*) AS refer_back_count,

    COALESCE(SUM(base.coordination_flag), 0) AS coordination_count,

    COALESCE(SUM(base.getback_flag), 0) AS getback_count,

    COALESCE(SUM(base.intermediate_care_flag), 0) AS intermediate_care_count,

    ROUND(COALESCE(AVG(base.barthel_index_value), 0), 2) AS avg_barthel_index

$from
SQL;
    }

    private function referBackDailySql(): string
    {
        $from = $this->referBackBaseSql();

        return <<<SQL
SELECT
    DATE_FORMAT(base.refer_date_value, '%Y-%m-%d') AS period_sort,

    DATE_FORMAT(
        DATE_ADD(base.refer_date_value, INTERVAL 543 YEAR),
        '%d/%m/%Y'
    ) AS period_text,

    COUNT(*) AS refer_back_count,

    COUNT(DISTINCT NULLIF(base.hn, '')) AS patient_count,

    COALESCE(SUM(base.coordination_flag), 0) AS coordination_count,

    COALESCE(SUM(base.getback_flag), 0) AS getback_count,

    COALESCE(SUM(base.intermediate_care_flag), 0) AS intermediate_care_count

$from

GROUP BY base.refer_date_value
ORDER BY base.refer_date_value ASC
SQL;
    }

    private function referBackReasonSql(): string
    {
        $from = $this->referBackBaseSql();

        return <<<SQL
SELECT
    base.reason_name,

    COUNT(*) AS refer_back_count,

    COUNT(DISTINCT NULLIF(base.hn, '')) AS patient_count

$from

GROUP BY base.reason_name

ORDER BY
    refer_back_count DESC,
    base.reason_name ASC

LIMIT 10
SQL;
    }

    private function referBackSourceSql(): string
    {
        $from = $this->referBackBaseSql();

        return <<<SQL
SELECT
    base.origin_hospital_name,

    COUNT(*) AS refer_back_count,

    COUNT(DISTINCT NULLIF(base.hn, '')) AS patient_count

$from

GROUP BY base.origin_hospital_name

ORDER BY
    refer_back_count DESC,
    base.origin_hospital_name ASC

LIMIT 10
SQL;
    }

    private function referBackPatientTypeSql(): string
    {
        $from = $this->referBackBaseSql();

        return <<<SQL
SELECT
    base.patient_type_name,

    COUNT(*) AS refer_back_count,

    COUNT(DISTINCT NULLIF(base.hn, '')) AS patient_count

$from

GROUP BY base.patient_type_name

ORDER BY
    refer_back_count DESC,
    base.patient_type_name ASC

LIMIT 10
SQL;
    }

    private function referBackDetailSql(): string
    {
        $from = $this->referBackBaseSql();

        return <<<SQL
SELECT
    base.origin_hospital_name,
    base.patient_type_name,
    base.reason_name,

    COUNT(*) AS refer_back_count,

    COUNT(DISTINCT NULLIF(base.hn, '')) AS patient_count,

    COALESCE(SUM(base.coordination_flag), 0) AS coordination_count,

    COALESCE(SUM(base.getback_flag), 0) AS getback_count,

    COALESCE(SUM(base.intermediate_care_flag), 0) AS intermediate_care_count

$from

GROUP BY
    base.origin_hospital_name,
    base.patient_type_name,
    base.reason_name

ORDER BY
    refer_back_count DESC,
    base.origin_hospital_name ASC,
    base.patient_type_name ASC,
    base.reason_name ASC

LIMIT 100
SQL;
    }


private function fromBaseSql(): string
{
    return <<<'SQL'
FROM (
    /* =========================================================
       REFER OUT
       ========================================================= */
    SELECT
        'REFER_OUT' AS source_type,
        'Refer Out' AS source_name,

        TRIM(ro.refer_no) AS refer_id,
        TRIM(ro.hn) AS hn,
        TRIM(ro.cid) AS cid,

        /* refer_date เป็น DATETIME อยู่แล้ว */
        DATE(ro.refer_date) AS refer_date_value,

        /* วันที่และเวลาที่ส่งต่อ */
        CASE
            WHEN ro.refer_time IS NULL
                 OR TRIM(ro.refer_time) = ''
                THEN ro.refer_date

            WHEN LENGTH(TRIM(ro.refer_time)) = 5
                THEN TIMESTAMP(
                    DATE(ro.refer_date),
                    TIME(CONCAT(TRIM(ro.refer_time), ':00'))
                )

            ELSE TIMESTAMP(
                DATE(ro.refer_date),
                TIME(TRIM(ro.refer_time))
            )
        END AS refer_datetime_value,

        CASE
            WHEN ro.refer_time IS NULL
                 OR TRIM(ro.refer_time) = ''
                THEN NULL

            WHEN LENGTH(TRIM(ro.refer_time)) = 5
                THEN TIME(CONCAT(TRIM(ro.refer_time), ':00'))

            ELSE TIME(TRIM(ro.refer_time))
        END AS refer_time_value,

        COALESCE(
            NULLIF(TRIM(ro.refer_hospcode), ''),
            '-'
        ) AS hospital_code,

        COALESCE(
            NULLIF(TRIM(h.hospname), ''),
            CONCAT(
                'รพ.รหัส ',
                COALESCE(
                    NULLIF(TRIM(ro.refer_hospcode), ''),
                    'ไม่ระบุ'
                )
            )
        ) AS hospital_name,

        COALESCE(
            NULLIF(TRIM(ro.location_name), ''),
            NULLIF(TRIM(ro.station_name), ''),
            'ไม่ระบุแผนก'
        ) AS department_name,

        /*
         | ลำดับความสำคัญ:
         | 1. ข้อความเหตุผลอื่น ๆ ที่กรอกเอง
         | 2. ชื่อเหตุผลจากตาราง cause_referout
         | 3. แสดงรหัสเหตุผล กรณีหาในตารางแม่ไม่เจอ
         */
        COALESCE(
            NULLIF(TRIM(ro.cause_referout_etc), ''),
            NULLIF(TRIM(cr.cause_referout_name), ''),
            CONCAT(
                'รหัสเหตุผล ',
                COALESCE(
                    NULLIF(TRIM(ro.cause_referout_id), ''),
                    'ไม่ระบุ'
                )
            )
        ) AS reason_name,

        CASE
            WHEN LOWER(
                COALESCE(
                    NULLIF(TRIM(ro.referout_patient_type), ''),
                    ''
                )
            ) = 'er'
            OR UPPER(COALESCE(ro.station_name, '')) LIKE '%ER%'
            OR UPPER(COALESCE(ro.location_name, '')) LIKE '%ER%'
            OR COALESCE(
                NULLIF(TRIM(ro.level_acute), ''),
                '0'
            ) NOT IN ('0', 'NULL')
                THEN 'ฉุกเฉิน/ER'

            WHEN LOWER(
                COALESCE(
                    NULLIF(TRIM(ro.referout_patient_type), ''),
                    ''
                )
            ) = 'ipd'
            OR UPPER(COALESCE(ro.station_name, '')) LIKE '%WARD%'
            OR COALESCE(ro.location_name, '') LIKE '%หอผู้ป่วย%'
                THEN 'IPD/Ward'

            WHEN LOWER(
                COALESCE(
                    NULLIF(TRIM(ro.referout_patient_type), ''),
                    ''
                )
            ) = 'opd'
                THEN 'OPD'

            ELSE 'ไม่ระบุ'
        END AS urgency_name,

        CASE
            WHEN ro.age IS NULL
                 OR TRIM(ro.age) = ''
                THEN NULL

            WHEN TRIM(ro.age) REGEXP '^[0-9]{1,3}'
                THEN CAST(SUBSTRING(TRIM(ro.age), 1, 3) AS UNSIGNED)

            ELSE NULL
        END AS age_y,

        COALESCE(
            NULLIF(TRIM(ro.sex), ''),
            'ไม่ระบุ'
        ) AS sex_name,

        LEFT(
            COALESCE(
                NULLIF(TRIM(ro.memodiag), ''),
                'ไม่ระบุ diagnosis'
            ),
            180
        ) AS dx_name,

        COALESCE(
            NULLIF(TRIM(ro.doctor_name), ''),
            'ไม่ระบุแพทย์'
        ) AS doctor_name

    FROM referout ro

    LEFT JOIN hospcode h
        ON TRIM(h.hospcode) = TRIM(ro.refer_hospcode)

    LEFT JOIN cause_referout cr
        ON TRIM(cr.cause_referout_id) = TRIM(ro.cause_referout_id)

    WHERE ro.refer_date IS NOT NULL
      AND ro.refer_date >= :start_date_out
      AND ro.refer_date < DATE_ADD(:end_date_out, INTERVAL 1 DAY)

    UNION ALL

    /* =========================================================
       REFER IN
       ========================================================= */
    SELECT
        'REFER_IN' AS source_type,
        'Refer In' AS source_name,

        TRIM(rr.referout_no) AS refer_id,
        TRIM(rr.hn) AS hn,
        TRIM(rr.cid) AS cid,

        /* ใช้วันที่ตรงจากฐานข้อมูล */
        DATE(rr.referout_date) AS refer_date_value,

        CASE
            WHEN rr.referout_time IS NULL
                 OR TRIM(rr.referout_time) = ''
                THEN rr.referout_date

            WHEN LENGTH(TRIM(rr.referout_time)) = 5
                THEN TIMESTAMP(
                    DATE(rr.referout_date),
                    TIME(CONCAT(TRIM(rr.referout_time), ':00'))
                )

            ELSE TIMESTAMP(
                DATE(rr.referout_date),
                TIME(TRIM(rr.referout_time))
            )
        END AS refer_datetime_value,

        CASE
            WHEN rr.referout_time IS NULL
                 OR TRIM(rr.referout_time) = ''
                THEN NULL

            WHEN LENGTH(TRIM(rr.referout_time)) = 5
                THEN TIME(CONCAT(TRIM(rr.referout_time), ':00'))

            ELSE TIME(TRIM(rr.referout_time))
        END AS refer_time_value,

        COALESCE(
            NULLIF(TRIM(rr.hcode), ''),
            NULLIF(TRIM(rr.refer_hospcode), ''),
            '-'
        ) AS hospital_code,

        COALESCE(
            NULLIF(TRIM(h.hospname), ''),
            CONCAT(
                'รพ.รหัส ',
                COALESCE(
                    NULLIF(TRIM(rr.hcode), ''),
                    NULLIF(TRIM(rr.refer_hospcode), ''),
                    'ไม่ระบุ'
                )
            )
        ) AS hospital_name,

        COALESCE(
            NULLIF(TRIM(rr.location_name), ''),
            NULLIF(TRIM(rr.station_name), ''),
            'ไม่ระบุแผนก'
        ) AS department_name,

        COALESCE(
            NULLIF(TRIM(rr.cause_referout_etc), ''),
            NULLIF(TRIM(cr.cause_referout_name), ''),
            CONCAT(
                'รหัสเหตุผล ',
                COALESCE(
                    NULLIF(TRIM(rr.cause_referout_id), ''),
                    'ไม่ระบุ'
                )
            )
        ) AS reason_name,

        CASE
            WHEN LOWER(
                COALESCE(
                    NULLIF(TRIM(rr.referout_patient_type), ''),
                    ''
                )
            ) = 'er'
            OR UPPER(COALESCE(rr.station_name, '')) LIKE '%ER%'
            OR UPPER(COALESCE(rr.location_name, '')) LIKE '%ER%'
            OR COALESCE(
                NULLIF(TRIM(rr.level_acute), ''),
                '0'
            ) NOT IN ('0', 'NULL')
                THEN 'ฉุกเฉิน/ER'

            WHEN LOWER(
                COALESCE(
                    NULLIF(TRIM(rr.referout_patient_type), ''),
                    ''
                )
            ) = 'ipd'
            OR UPPER(COALESCE(rr.station_name, '')) LIKE '%WARD%'
            OR COALESCE(rr.location_name, '') LIKE '%หอผู้ป่วย%'
                THEN 'IPD/Ward'

            WHEN LOWER(
                COALESCE(
                    NULLIF(TRIM(rr.referout_patient_type), ''),
                    ''
                )
            ) = 'opd'
                THEN 'OPD'

            ELSE 'ไม่ระบุ'
        END AS urgency_name,

        CASE
            WHEN rr.age IS NULL
                 OR TRIM(rr.age) = ''
                THEN NULL

            WHEN TRIM(rr.age) REGEXP '^[0-9]{1,3}'
                THEN CAST(SUBSTRING(TRIM(rr.age), 1, 3) AS UNSIGNED)

            ELSE NULL
        END AS age_y,

        COALESCE(
            NULLIF(TRIM(rr.sex), ''),
            'ไม่ระบุ'
        ) AS sex_name,

        LEFT(
            COALESCE(
                NULLIF(TRIM(rr.memodiag), ''),
                'ไม่ระบุ diagnosis'
            ),
            180
        ) AS dx_name,

        COALESCE(
            NULLIF(TRIM(rr.doctor_name), ''),
            'ไม่ระบุแพทย์'
        ) AS doctor_name

    FROM referout_reply rr

    LEFT JOIN hospcode h
        ON TRIM(h.hospcode) = COALESCE(
            NULLIF(TRIM(rr.hcode), ''),
            NULLIF(TRIM(rr.refer_hospcode), '')
        )

    LEFT JOIN cause_referout cr
        ON TRIM(cr.cause_referout_id) = TRIM(rr.cause_referout_id)

    WHERE rr.referout_date IS NOT NULL
      AND rr.referout_date >= :start_date_in
      AND rr.referout_date < DATE_ADD(:end_date_in, INTERVAL 1 DAY)
) base
SQL;
}

private function summarySql(): string
{
    $from = $this->fromBaseSql();

    return <<<SQL
SELECT
    COUNT(*) AS refer_count,

    COUNT(DISTINCT NULLIF(base.hn, '')) AS patient_count,

    COALESCE(
        SUM(
            CASE
                WHEN base.source_type = 'REFER_OUT' THEN 1
                ELSE 0
            END
        ),
        0
    ) AS refer_out_count,

    COALESCE(
        SUM(
            CASE
                WHEN base.source_type = 'REFER_IN' THEN 1
                ELSE 0
            END
        ),
        0
    ) AS refer_in_count,

    COALESCE(
        SUM(
            CASE
                WHEN base.urgency_name = 'ฉุกเฉิน/ER' THEN 1
                ELSE 0
            END
        ),
        0
    ) AS emergency_count,

    COALESCE(
        SUM(
            CASE
                WHEN base.urgency_name <> 'ฉุกเฉิน/ER' THEN 1
                ELSE 0
            END
        ),
        0
    ) AS normal_count,

    ROUND(
        COALESCE(AVG(base.age_y), 0),
        2
    ) AS avg_age,

    COALESCE(
        DATE_FORMAT(MIN(base.refer_time_value), '%H:%i:%s'),
        '-'
    ) AS first_refer_time,

    COALESCE(
        DATE_FORMAT(MAX(base.refer_time_value), '%H:%i:%s'),
        '-'
    ) AS last_refer_time

$from
SQL;
}

private function dailySql(): string
{
    $from = $this->fromBaseSql();

    return <<<SQL
SELECT
    DATE_FORMAT(base.refer_date_value, '%Y-%m-%d') AS period_sort,

    DATE_FORMAT(
        DATE_ADD(base.refer_date_value, INTERVAL 543 YEAR),
        '%d/%m/%Y'
    ) AS period_text,

    COUNT(*) AS refer_count,

    COUNT(DISTINCT NULLIF(base.hn, '')) AS patient_count,

    COALESCE(
        SUM(
            CASE
                WHEN base.source_type = 'REFER_OUT' THEN 1
                ELSE 0
            END
        ),
        0
    ) AS refer_out_count,

    COALESCE(
        SUM(
            CASE
                WHEN base.source_type = 'REFER_IN' THEN 1
                ELSE 0
            END
        ),
        0
    ) AS refer_in_count,

    COALESCE(
        SUM(
            CASE
                WHEN base.urgency_name = 'ฉุกเฉิน/ER' THEN 1
                ELSE 0
            END
        ),
        0
    ) AS emergency_count,

    COALESCE(
        SUM(
            CASE
                WHEN base.urgency_name <> 'ฉุกเฉิน/ER' THEN 1
                ELSE 0
            END
        ),
        0
    ) AS normal_count

$from

GROUP BY base.refer_date_value
ORDER BY base.refer_date_value ASC
SQL;
}

private function destinationSql(): string
{
    $from = $this->fromBaseSql();

    return <<<SQL
SELECT
    base.hospital_code,
    base.hospital_name,

    COUNT(*) AS refer_count,

    COUNT(DISTINCT NULLIF(base.hn, '')) AS patient_count,

    COALESCE(
        SUM(
            CASE
                WHEN base.source_type = 'REFER_OUT' THEN 1
                ELSE 0
            END
        ),
        0
    ) AS refer_out_count,

    COALESCE(
        SUM(
            CASE
                WHEN base.source_type = 'REFER_IN' THEN 1
                ELSE 0
            END
        ),
        0
    ) AS refer_in_count

$from

GROUP BY
    base.hospital_code,
    base.hospital_name

ORDER BY
    refer_count DESC,
    base.hospital_name ASC

LIMIT 10
SQL;
}

private function departmentSql(): string
{
    $from = $this->fromBaseSql();

    return <<<SQL
SELECT
    base.department_name,

    COUNT(*) AS refer_count,

    COUNT(DISTINCT NULLIF(base.hn, '')) AS patient_count

$from

GROUP BY base.department_name

ORDER BY
    refer_count DESC,
    base.department_name ASC

LIMIT 10
SQL;
}

private function reasonSql(): string
{
    $from = $this->fromBaseSql();

    return <<<SQL
SELECT
    base.reason_name,

    COUNT(*) AS refer_count,

    COUNT(DISTINCT NULLIF(base.hn, '')) AS patient_count,

    COALESCE(
        SUM(
            CASE
                WHEN base.source_type = 'REFER_OUT' THEN 1
                ELSE 0
            END
        ),
        0
    ) AS refer_out_count,

    COALESCE(
        SUM(
            CASE
                WHEN base.source_type = 'REFER_IN' THEN 1
                ELSE 0
            END
        ),
        0
    ) AS refer_in_count

$from

GROUP BY base.reason_name

ORDER BY
    refer_count DESC,
    base.reason_name ASC

LIMIT 10
SQL;
}





   
    private function urgencySql(): string
    {
        $from = $this->fromBaseSql();

        return <<<SQL
SELECT
    base.urgency_name,

    COUNT(*) AS refer_count,
    COUNT(DISTINCT NULLIF(base.hn, '')) AS patient_count

$from

GROUP BY base.urgency_name
ORDER BY refer_count DESC
SQL;
    }

    private function topDxSql(): string
    {
        $from = $this->fromBaseSql();

        return <<<SQL
SELECT
    x.icd10,
    x.dx_name,

    COUNT(*) AS refer_count,
    COUNT(DISTINCT NULLIF(x.hn, '')) AS patient_count

FROM (
    SELECT
        base.hn,

        '-' AS icd10,

        LEFT(
            COALESCE(
                NULLIF(TRIM(base.dx_name), ''),
                'ไม่ระบุ diagnosis'
            ),
            180
        ) AS dx_name

    $from
) x

GROUP BY
    x.icd10,
    x.dx_name

ORDER BY refer_count DESC
LIMIT 10
SQL;
    }
}
