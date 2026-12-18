<?php

namespace App\Http\Controllers;

use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class HealthMapController extends Controller
{
    /*
     * HOSxP XE PostgreSQL
     */
    private string $connection = 'pgsql';

    /*
     * ค่าเริ่มต้นตาม SQL ที่คุณส่งมา
     * จังหวัดนครสวรรค์ = 60
     * อำเภอแม่วงก์ = 13
     *
     * หากต้องการให้เริ่มต้นเป็นทุกพื้นที่ ให้เปลี่ยนเป็น ''
     */
    private string $defaultChwpart = '60';
    private string $defaultAmppart = '13';

    public function index(Request $request)
    {
        $today = Carbon::now('Asia/Bangkok');

        return view('health-map.index', [
            'startDate' => $request->query(
                'start_date',
                $this->fiscalYearStart($today)->toDateString()
            ),

            'endDate' => $request->query(
                'end_date',
                $today->toDateString()
            ),

            'chwpart' => trim(
                (string) $request->query('chwpart', $this->defaultChwpart)
            ),

            'amppart' => trim(
                (string) $request->query('amppart', $this->defaultAmppart)
            ),
        ]);
    }

    public function data(Request $request)
    {
        try {
            $today = Carbon::now('Asia/Bangkok');

            $startDate = $this->safeDate(
                $request->query('start_date'),
                $this->fiscalYearStart($today)->toDateString()
            );

            $endDate = $this->safeDate(
                $request->query('end_date'),
                $today->toDateString()
            );

            if ($startDate > $endDate) {
                [$startDate, $endDate] = [$endDate, $startDate];
            }
            if (Carbon::parse($startDate)->diffInDays(Carbon::parse($endDate)) > 1827) {
                $startDate = Carbon::parse($endDate)->subDays(1826)->toDateString();
            }

            $sourceType = $this->safeSourceType(
                $request->query('source_type')
            );

            $areaLevel = $this->safeAreaLevel(
                $request->query('area_level')
            );

            /*
             * ส่งค่า '' เสมอเมื่อผู้ใช้ไม่ได้กรอง
             * สำคัญ: ป้องกัน SQL พังแบบ CAST( = '' AS text)
             */
            $bindings = [
                'start_date' => $startDate,
                'end_date' => $endDate,

                'filter_chwpart' => trim(
                    (string) $request->query(
                        'chwpart',
                        $this->defaultChwpart
                    )
                ),

                'filter_amppart' => trim(
                    (string) $request->query(
                        'amppart',
                        $this->defaultAmppart
                    )
                ),

                'disease_keyword' => trim(
                    (string) $request->query('disease_keyword', '')
                ),

                'icd10_regex' => $this->safeIcd10Regex(
                    (string) $request->query('icd10_regex', '')
                ),

                'filter_diagtype' => trim(
                    (string) $request->query('diagtype', '')
                ),
            ];

            /*
             * Cache 3 นาที ลดภาระ ovstdiag + iptdiag
             * ทุก key รวม filter ครบแล้ว จึงไม่ปนกันระหว่างโรค/พื้นที่
             */
            $cacheKey = 'health_map_v1_' . md5(json_encode([
                'connection' => $this->connection,
                'source_type' => $sourceType,
                'area_level' => $areaLevel,
                'bindings' => $bindings,
            ], JSON_UNESCAPED_UNICODE));

            $dashboard = Cache::remember(
                $cacheKey,
                now()->addMinutes(3),
                function () use ($sourceType, $areaLevel, $bindings) {
                    $row = DB::connection($this->connection)->selectOne(
                        $this->dashboardSql($sourceType, $areaLevel),
                        $bindings
                    );

                    $json = $row->dashboard_json ?? '{}';

                    $data = json_decode((string) $json, true);

                    if (!is_array($data)) {
                        return $this->emptyDashboard();
                    }

                    return $this->normalizeDashboard($data);
                }
            );

            return response()->json([
                'ok' => true,

                'filters' => [
                    'start_date' => $startDate,
                    'end_date' => $endDate,

                    'source_type' => $sourceType,
                    'area_level' => $areaLevel,

                    'chwpart' => $bindings['filter_chwpart'],
                    'amppart' => $bindings['filter_amppart'],

                    'disease_keyword' => $bindings['disease_keyword'],
                    'icd10_regex' => $bindings['icd10_regex'],
                    'diagtype' => $bindings['filter_diagtype'],

                    'updated_at' => Carbon::now('Asia/Bangkok')
                        ->format('d/m/Y H:i:s'),
                ],

                /*
                 * ส่งเฉพาะข้อมูล Aggregate
                 * ไม่มี HN / VN / AN / CID / ชื่อผู้ป่วย
                 */
                'summary' => $dashboard['summary'],
                'monthly' => $dashboard['monthly'],
                'top_diseases' => $dashboard['top_diseases'],
                'areas' => $dashboard['areas'],
                'age_groups' => $dashboard['age_groups'],
                'patient_types' => $dashboard['patient_types'],
            ]);
        } catch (\Throwable $e) {
            Log::error('Health map dashboard error', [
                'message' => $e->getMessage(),
                'file' => $e->getFile(),
                'line' => $e->getLine(),
            ]);

            return response()->json([
                'ok' => false,
                'message' => 'เกิดข้อผิดพลาดในการโหลดแผนที่โรคตามพื้นที่',
            ], 500);
        }
    }

    private function safeIcd10Regex(string $raw): string
    {
        $pattern = trim($raw);
        if ($pattern === '') {
            return '';
        }
        if (strlen($pattern) > 80 || !preg_match('/^[\^A-Za-z0-9\[\]\-\|\(\)\.\$]+$/', $pattern)) {
            return '';
        }
        if (@preg_match('/' . str_replace('/', '\/', $pattern) . '/', '') === false) {
            return '';
        }

        return $pattern;
    }

    private function fiscalYearStart(Carbon $date): Carbon
    {
        $year = $date->month >= 10
            ? $date->year
            : $date->year - 1;

        return Carbon::create($year, 10, 1, 0, 0, 0, 'Asia/Bangkok');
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

    private function safeSourceType(?string $sourceType): string
    {
        $sourceType = strtoupper(trim((string) $sourceType));

        return in_array($sourceType, ['ALL', 'OPD', 'IPD'], true)
            ? $sourceType
            : 'ALL';
    }

    private function safeAreaLevel(?string $areaLevel): string
    {
        $areaLevel = strtolower(trim((string) $areaLevel));

        return in_array($areaLevel, ['tambon', 'village'], true)
            ? $areaLevel
            : 'tambon';
    }

    private function emptyDashboard(): array
    {
        return [
            'summary' => [
                'patient_count' => 0,
                'visit_count' => 0,
                'diagnosis_count' => 0,
                'disease_count' => 0,
                'area_count' => 0,
                'first_service_date' => '-',
                'last_service_date' => '-',
            ],

            'monthly' => [],
            'top_diseases' => [],
            'areas' => [],
            'age_groups' => [],
            'patient_types' => [],
        ];
    }

    private function normalizeDashboard(array $data): array
    {
        $empty = $this->emptyDashboard();

        $summary = array_merge($empty['summary'], $data['summary'] ?? []);

        foreach ([
            'patient_count',
            'visit_count',
            'diagnosis_count',
            'disease_count',
            'area_count',
        ] as $key) {
            $summary[$key] = (int) ($summary[$key] ?? 0);
        }

        return [
            'summary' => $summary,

            'monthly' => array_values($data['monthly'] ?? []),
            'top_diseases' => array_values($data['top_diseases'] ?? []),
            'areas' => array_values($data['areas'] ?? []),
            'age_groups' => array_values($data['age_groups'] ?? []),
            'patient_types' => array_values($data['patient_types'] ?? []),
        ];
    }

    /*
     |--------------------------------------------------------------------------
     | พื้นที่ที่นำไป Group
     |--------------------------------------------------------------------------
     |
     | tambon  = สำหรับ Choropleth Map ระดับตำบล
     | village = สำหรับ Choropleth / Shape ระดับหมู่บ้าน
     |
     | ฝั่ง PHP เลือกได้เฉพาะ 2 ค่า จึงปลอดภัยจาก SQL Injection
     */

    private function areaSqlParts(string $areaLevel): array
    {
        return match ($areaLevel) {
            'village' => [
                'code' => 'village_code',
                'name' => 'village_name',
                'parent' => 'tambon_name',
            ],

            default => [
                'code' => 'tambon_code',
                'name' => 'tambon_name',
                'parent' => 'amphur_name',
            ],
        };
    }

    private function sourceWhereSql(string $sourceType): string
    {
        return match ($sourceType) {
            'OPD' => "WHERE source_type = 'OPD'",
            'IPD' => "WHERE source_type = 'IPD'",
            default => '',
        };
    }

    /*
     |--------------------------------------------------------------------------
     | SQL Dashboard
     |--------------------------------------------------------------------------
     |
     | ใช้ SQL ที่คุณส่งมาเป็นฐาน:
     | - OPD : ovst + ovstdiag
     | - IPD : ipt + iptdiag
     | - พื้นที่ : patient + dbaddress
     | - โรค : icd10
     |
     | ตัว SQL Aggregate ทุกอย่างบน PostgreSQL ก่อนส่ง API
     | จึงไม่มีข้อมูลบุคคลรายคนออกจาก Endpoint
     |
     | filtered_base เป็น MATERIALIZED เพื่อให้ PostgreSQL สร้างชุดข้อมูล
     | หลังกรองเพียงครั้งเดียว แล้วให้ทุก CTE ด้านล่างใช้งานร่วมกัน
     */

    private function dashboardSql(
        string $sourceType,
        string $areaLevel
    ): string {
        $area = $this->areaSqlParts($areaLevel);
        $sourceWhere = $this->sourceWhereSql($sourceType);

        return <<<SQL
WITH params AS (
    SELECT
        CAST(:start_date AS date) AS start_date,
        CAST(:end_date AS date) AS end_date,

        NULLIF(TRIM(CAST(:filter_chwpart AS text)), '') AS filter_chwpart,
        NULLIF(TRIM(CAST(:filter_amppart AS text)), '') AS filter_amppart,

        NULLIF(TRIM(CAST(:disease_keyword AS text)), '') AS disease_keyword,
        NULLIF(TRIM(CAST(:icd10_regex AS text)), '') AS icd10_regex,
        NULLIF(TRIM(CAST(:filter_diagtype AS text)), '') AS filter_diagtype
),

/* =========================================================
   OPD
   ========================================================= */
opd_base AS (
    SELECT DISTINCT
        o.vstdate::date AS service_date,
        DATE_TRUNC('month', o.vstdate)::date AS service_month,

        'OPD'::text AS source_type,

        TRIM(o.hn::text) AS hn,
        TRIM(o.vn::text) AS visit_id,

        TRIM(od.icd10::text) AS disease_code,

        COALESCE(
            NULLIF(TRIM(i.name::text), ''),
            NULLIF(TRIM(i.name::text), ''),
            'ไม่ระบุชื่อโรค'
        ) AS disease_name,

        COALESCE(
            NULLIF(TRIM(od.diagtype::text), ''),
            'ไม่ระบุประเภท Diagnosis'
        ) AS diagnosis_type,

        COALESCE(
            NULLIF(TRIM(p.sex::text), ''),
            'ไม่ระบุ'
        ) AS sex,

        CASE
            WHEN p.birthday IS NULL THEN NULL
            ELSE EXTRACT(
                YEAR FROM AGE(
                    o.vstdate::date,
                    p.birthday::date
                )
            )::int
        END AS age_y,

        LPAD(
            COALESCE(NULLIF(TRIM(p.chwpart::text), ''), '00'),
            2,
            '0'
        ) AS province_part,

        LPAD(
            COALESCE(NULLIF(TRIM(p.amppart::text), ''), '00'),
            2,
            '0'
        ) AS amphur_part,

        LPAD(
            COALESCE(NULLIF(TRIM(p.tmbpart::text), ''), '00'),
            2,
            '0'
        ) AS tambon_part,

        LPAD(
            COALESCE(NULLIF(TRIM(p.moopart::text), ''), '00'),
            2,
            '0'
        ) AS village_part,

        NULLIF(TRIM(d.province::text), '') AS province_name_db,
        NULLIF(TRIM(d.amphur::text), '') AS amphur_name_db,
        NULLIF(TRIM(d.district::text), '') AS district_name_db

    FROM ovst o

    INNER JOIN patient p
        ON p.hn = o.hn

    INNER JOIN ovstdiag od
        ON od.vn = o.vn

    LEFT JOIN icd101 i
        ON TRIM(i.code::text) = TRIM(od.icd10::text)

    LEFT JOIN dbaddress d
        ON TRIM(d.iddistrict::text) =
           (
               LPAD(
                   COALESCE(NULLIF(TRIM(p.chwpart::text), ''), '00'),
                   2,
                   '0'
               ) ||
               LPAD(
                   COALESCE(NULLIF(TRIM(p.amppart::text), ''), '00'),
                   2,
                   '0'
               ) ||
               LPAD(
                   COALESCE(NULLIF(TRIM(p.tmbpart::text), ''), '00'),
                   2,
                   '0'
               )
           )

    CROSS JOIN params prm

    WHERE o.vstdate::date BETWEEN prm.start_date AND prm.end_date

      AND NULLIF(TRIM(p.tmbpart::text), '') IS NOT NULL
      AND NULLIF(TRIM(od.icd10::text), '') IS NOT NULL

      /*
       * ตัดรหัสที่ไม่ใช่โรค เช่น 9354
       * จงใจรับเฉพาะกลุ่ม ICD-10 ตัวอักษร A-U ตาม SQL ที่คุณกำหนด
       */
      AND UPPER(TRIM(od.icd10::text)) ~
          '^[A-TU][0-9]{2}([0-9A-Z]{0,4}|[.][0-9A-Z]{1,4})?$'

      AND (
          prm.filter_chwpart IS NULL
          OR LPAD(TRIM(p.chwpart::text), 2, '0')
             = LPAD(prm.filter_chwpart, 2, '0')
      )

      AND (
          prm.filter_amppart IS NULL
          OR LPAD(TRIM(p.amppart::text), 2, '0')
             = LPAD(prm.filter_amppart, 2, '0')
      )

      AND (
          prm.icd10_regex IS NULL
          OR UPPER(TRIM(od.icd10::text))
             ~ UPPER(prm.icd10_regex)
      )

      AND (
          prm.disease_keyword IS NULL
          OR COALESCE(i.name::text, '')
             ILIKE '%' || prm.disease_keyword || '%'
          OR COALESCE(i.name::text, '')
             ILIKE '%' || prm.disease_keyword || '%'
          OR TRIM(od.icd10::text)
             ILIKE '%' || prm.disease_keyword || '%'
      )

      AND (
          prm.filter_diagtype IS NULL
          OR TRIM(od.diagtype::text) = prm.filter_diagtype
      )
),

/* =========================================================
   IPD
   ========================================================= */
ipd_base AS (
    SELECT DISTINCT
        ip.regdate::date AS service_date,
        DATE_TRUNC('month', ip.regdate)::date AS service_month,

        'IPD'::text AS source_type,

        TRIM(ip.hn::text) AS hn,
        TRIM(ip.an::text) AS visit_id,

        TRIM(ipd.icd10::text) AS disease_code,

        COALESCE(
            NULLIF(TRIM(i.name::text), ''),
            NULLIF(TRIM(i.name::text), ''),
            'ไม่ระบุชื่อโรค'
        ) AS disease_name,

        COALESCE(
            NULLIF(TRIM(ipd.diagtype::text), ''),
            'ไม่ระบุประเภท Diagnosis'
        ) AS diagnosis_type,

        COALESCE(
            NULLIF(TRIM(p.sex::text), ''),
            'ไม่ระบุ'
        ) AS sex,

        CASE
            WHEN p.birthday IS NULL THEN NULL
            ELSE EXTRACT(
                YEAR FROM AGE(
                    ip.regdate::date,
                    p.birthday::date
                )
            )::int
        END AS age_y,

        LPAD(
            COALESCE(NULLIF(TRIM(p.chwpart::text), ''), '00'),
            2,
            '0'
        ) AS province_part,

        LPAD(
            COALESCE(NULLIF(TRIM(p.amppart::text), ''), '00'),
            2,
            '0'
        ) AS amphur_part,

        LPAD(
            COALESCE(NULLIF(TRIM(p.tmbpart::text), ''), '00'),
            2,
            '0'
        ) AS tambon_part,

        LPAD(
            COALESCE(NULLIF(TRIM(p.moopart::text), ''), '00'),
            2,
            '0'
        ) AS village_part,

        NULLIF(TRIM(d.province::text), '') AS province_name_db,
        NULLIF(TRIM(d.amphur::text), '') AS amphur_name_db,
        NULLIF(TRIM(d.district::text), '') AS district_name_db

    FROM ipt ip

    INNER JOIN patient p
        ON p.hn = ip.hn

    INNER JOIN iptdiag ipd
        ON ipd.an = ip.an

    LEFT JOIN icd10 i
        ON TRIM(i.code::text) = TRIM(ipd.icd10::text)

    LEFT JOIN dbaddress d
        ON TRIM(d.iddistrict::text) =
           (
               LPAD(
                   COALESCE(NULLIF(TRIM(p.chwpart::text), ''), '00'),
                   2,
                   '0'
               ) ||
               LPAD(
                   COALESCE(NULLIF(TRIM(p.amppart::text), ''), '00'),
                   2,
                   '0'
               ) ||
               LPAD(
                   COALESCE(NULLIF(TRIM(p.tmbpart::text), ''), '00'),
                   2,
                   '0'
               )
           )

    CROSS JOIN params prm

    WHERE ip.regdate::date BETWEEN prm.start_date AND prm.end_date

      AND NULLIF(TRIM(p.tmbpart::text), '') IS NOT NULL
      AND NULLIF(TRIM(ipd.icd10::text), '') IS NOT NULL

      AND (
          prm.filter_chwpart IS NULL
          OR LPAD(TRIM(p.chwpart::text), 2, '0')
             = LPAD(prm.filter_chwpart, 2, '0')
      )

      AND (
          prm.filter_amppart IS NULL
          OR LPAD(TRIM(p.amppart::text), 2, '0')
             = LPAD(prm.filter_amppart, 2, '0')
      )

      AND (
          prm.icd10_regex IS NULL
          OR UPPER(TRIM(ipd.icd10::text))
             ~ UPPER(prm.icd10_regex)
      )

      AND (
          prm.disease_keyword IS NULL
          OR COALESCE(i.name::text, '')
             ILIKE '%' || prm.disease_keyword || '%'
          OR COALESCE(i.name::text, '')
             ILIKE '%' || prm.disease_keyword || '%'
          OR TRIM(ipd.icd10::text)
             ILIKE '%' || prm.disease_keyword || '%'
      )

      AND (
          prm.filter_diagtype IS NULL
          OR TRIM(ipd.diagtype::text) = prm.filter_diagtype
      )
),

/* =========================================================
   รวม OPD + IPD และสร้างชื่อพื้นที่
   ========================================================= */
base AS (
    SELECT * FROM opd_base

    UNION ALL

    SELECT * FROM ipd_base
),

enriched_base AS (
    SELECT
        b.*,

        b.province_part AS province_code,

        COALESCE(
            b.province_name_db,
            'จังหวัดรหัส ' || b.province_part
        ) AS province_name,

        b.province_part || b.amphur_part AS amphur_code,

        COALESCE(
            b.amphur_name_db,
            'อำเภอรหัส ' ||
            b.province_part ||
            b.amphur_part
        ) AS amphur_name,

        b.province_part || b.amphur_part || b.tambon_part AS tambon_code,

        COALESCE(
            b.district_name_db,
            'ตำบลรหัส ' ||
            b.province_part ||
            b.amphur_part ||
            b.tambon_part
        ) AS tambon_name,

        b.province_part ||
        b.amphur_part ||
        b.tambon_part ||
        b.village_part AS village_code,

        'หมู่ ' ||
        CASE
            WHEN b.village_part = '00' THEN 'ไม่ระบุ'
            ELSE b.village_part
        END ||
        ' / ' ||
        COALESCE(
            b.district_name_db,
            'ตำบลรหัส ' ||
            b.province_part ||
            b.amphur_part ||
            b.tambon_part
        ) AS village_name

    FROM base b
),

filtered_base AS MATERIALIZED (
    SELECT *
    FROM enriched_base
    $sourceWhere
),

area_base AS MATERIALIZED (
    SELECT
        fb.*,

        {$area['code']} AS area_code,
        {$area['name']} AS area_name,
        {$area['parent']} AS parent_name

    FROM filtered_base fb
),

summary AS (
    SELECT
        COUNT(DISTINCT NULLIF(hn, '')) AS patient_count,

        COUNT(
            DISTINCT (
                source_type ||
                ':' ||
                COALESCE(visit_id, '')
            )
        ) AS visit_count,

        COUNT(*) AS diagnosis_count,

        COUNT(DISTINCT disease_code) AS disease_count,

        COUNT(DISTINCT area_code) AS area_count,

        COALESCE(
            TO_CHAR(
                (MIN(service_date) + INTERVAL '543 years')::date,
                'DD/MM/YYYY'
            ),
            '-'
        ) AS first_service_date,

        COALESCE(
            TO_CHAR(
                (MAX(service_date) + INTERVAL '543 years')::date,
                'DD/MM/YYYY'
            ),
            '-'
        ) AS last_service_date

    FROM area_base
),

monthly AS (
    SELECT
        service_month::text AS period_sort,

        EXTRACT(MONTH FROM service_month)::int AS month_no,

        COUNT(DISTINCT NULLIF(hn, '')) AS patient_count,

        COUNT(
            DISTINCT (
                source_type ||
                ':' ||
                COALESCE(visit_id, '')
            )
        ) AS visit_count,

        COUNT(*) AS diagnosis_count

    FROM area_base

    GROUP BY service_month

    ORDER BY service_month
),

top_diseases AS (
    SELECT
        disease_code,
        disease_name,

        COUNT(DISTINCT NULLIF(hn, '')) AS patient_count,

        COUNT(
            DISTINCT (
                source_type ||
                ':' ||
                COALESCE(visit_id, '')
            )
        ) AS visit_count,

        COUNT(*) AS diagnosis_count

    FROM area_base

    GROUP BY
        disease_code,
        disease_name

    ORDER BY
        patient_count DESC,
        visit_count DESC,
        diagnosis_count DESC,
        disease_code ASC

    LIMIT 15
),

area_totals AS (
    SELECT
        area_code,
        area_name,
        parent_name,

        COUNT(DISTINCT NULLIF(hn, '')) AS patient_count,

        COUNT(
            DISTINCT (
                source_type ||
                ':' ||
                COALESCE(visit_id, '')
            )
        ) AS visit_count,

        COUNT(*) AS diagnosis_count,

        COUNT(DISTINCT disease_code) AS disease_count

    FROM area_base

    GROUP BY
        area_code,
        area_name,
        parent_name
),

area_disease AS (
    SELECT
        area_code,
        disease_code,
        disease_name,

        COUNT(DISTINCT NULLIF(hn, '')) AS patient_count,

        COUNT(*) AS diagnosis_count

    FROM area_base

    GROUP BY
        area_code,
        disease_code,
        disease_name
),

area_top_disease AS (
    SELECT
        ranked.area_code,
        ranked.disease_code,
        ranked.disease_name,
        ranked.patient_count AS top_disease_patient_count

    FROM (
        SELECT
            ad.*,

            ROW_NUMBER() OVER (
                PARTITION BY ad.area_code
                ORDER BY
                    ad.patient_count DESC,
                    ad.diagnosis_count DESC,
                    ad.disease_code ASC
            ) AS rn

        FROM area_disease ad
    ) ranked

    WHERE ranked.rn = 1
),

areas AS (
    SELECT
        at.area_code,
        at.area_name,
        at.parent_name,

        at.patient_count,
        at.visit_count,
        at.diagnosis_count,
        at.disease_count,

        COALESCE(atd.disease_code, '-') AS top_disease_code,

        COALESCE(
            atd.disease_name,
            'ไม่ระบุโรค'
        ) AS top_disease_name,

        COALESCE(
            atd.top_disease_patient_count,
            0
        ) AS top_disease_patient_count

    FROM area_totals at

    LEFT JOIN area_top_disease atd
        ON atd.area_code = at.area_code

    ORDER BY
        at.patient_count DESC,
        at.visit_count DESC,
        at.area_name ASC
),

age_groups AS (
    SELECT
        CASE
            WHEN age_y IS NULL THEN 'ไม่ระบุอายุ'
            WHEN age_y < 15 THEN '0-14 ปี'
            WHEN age_y BETWEEN 15 AND 34 THEN '15-34 ปี'
            WHEN age_y BETWEEN 35 AND 59 THEN '35-59 ปี'
            WHEN age_y >= 60 THEN '60 ปีขึ้นไป'
            ELSE 'ไม่ระบุอายุ'
        END AS age_group,

        CASE
            WHEN age_y IS NULL THEN 99
            WHEN age_y < 15 THEN 1
            WHEN age_y BETWEEN 15 AND 34 THEN 2
            WHEN age_y BETWEEN 35 AND 59 THEN 3
            WHEN age_y >= 60 THEN 4
            ELSE 99
        END AS age_group_sort,

        COUNT(DISTINCT NULLIF(hn, '')) AS patient_count

    FROM area_base

    GROUP BY
        age_group,
        age_group_sort

    ORDER BY age_group_sort
),

patient_types AS (
    SELECT
        source_type,

        COUNT(DISTINCT NULLIF(hn, '')) AS patient_count,

        COUNT(
            DISTINCT (
                source_type ||
                ':' ||
                COALESCE(visit_id, '')
            )
        ) AS visit_count,

        COUNT(*) AS diagnosis_count

    FROM area_base

    GROUP BY source_type

    ORDER BY source_type
)

SELECT jsonb_build_object(
    'summary',
    COALESCE(
        (SELECT TO_JSONB(s) FROM summary s),
        '{}'::jsonb
    ),

    'monthly',
    COALESCE(
        (
            SELECT JSONB_AGG(
                TO_JSONB(m)
                ORDER BY m.period_sort
            )
            FROM monthly m
        ),
        '[]'::jsonb
    ),

    'top_diseases',
    COALESCE(
        (
            SELECT JSONB_AGG(
                TO_JSONB(td)
                ORDER BY
                    td.patient_count DESC,
                    td.visit_count DESC,
                    td.disease_code ASC
            )
            FROM top_diseases td
        ),
        '[]'::jsonb
    ),

    'areas',
    COALESCE(
        (
            SELECT JSONB_AGG(
                TO_JSONB(a)
                ORDER BY
                    a.patient_count DESC,
                    a.visit_count DESC,
                    a.area_name ASC
            )
            FROM areas a
        ),
        '[]'::jsonb
    ),

    'age_groups',
    COALESCE(
        (
            SELECT JSONB_AGG(
                TO_JSONB(ag)
                ORDER BY ag.age_group_sort
            )
            FROM age_groups ag
        ),
        '[]'::jsonb
    ),

    'patient_types',
    COALESCE(
        (
            SELECT JSONB_AGG(
                TO_JSONB(pt)
                ORDER BY pt.source_type
            )
            FROM patient_types pt
        ),
        '[]'::jsonb
    )
) AS dashboard_json
SQL;
    }
}
