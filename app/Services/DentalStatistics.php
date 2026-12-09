<?php

namespace App\Services;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

class DentalStatistics
{
    public function read(
        CarbonImmutable $start,
        CarbonImmutable $end,
        ?string $startTime = null,
        ?string $endTime = null
    ): array {
        // All rows reaching PHP are aggregate statistics. Identifiers and exact times stay in SQL.
        $row = DB::connection('pgsql')->selectOne(<<<'SQL'
            WITH params AS (
                SELECT CAST(? AS date) AS start_date, CAST(? AS date) AS end_date,
                    CAST(? AS time) AS start_time, CAST(? AS time) AS end_time
            ),
            activity AS (
                SELECT NULLIF(BTRIM(d.vn::text), '') AS vn,
                    NULLIF(BTRIM(d.hn::text), '') AS hn,
                    NULLIF(BTRIM(d.dn::text), '') AS dn,
                    NULLIF(BTRIM(d.an::text), '') AS an,
                    NULLIF(BTRIM(d.department::text), '') AS department,
                    NULLIF(BTRIM(d.doctor::text), '') AS doctor,
                    d.vstdate, d.vsttime, d.begin_time, d.end_time,
                    d.tmcode, d.fee::numeric AS fee, d.tcount, d.qty_count
                FROM dtmain d CROSS JOIN params p
                WHERE d.vstdate >= p.start_date AND d.vstdate < p.end_date + 1
                    AND (
                        p.start_time IS NULL OR (
                            d.begin_time::time >= p.start_time AND d.begin_time::time < TIME '24:00'
                            AND (p.end_time = TIME '23:59' OR d.begin_time::time < p.end_time + INTERVAL '1 minute')
                        )
                    )
            ),
            kpis AS (
                SELECT COUNT(*) AS procedures, COUNT(DISTINCT vn) AS visits,
                    COUNT(DISTINCT hn) AS patients, COUNT(DISTINCT dn) AS dn_count,
                    COUNT(DISTINCT department) AS departments, COUNT(an) AS ipd_procedures,
                    ROUND(AVG(fee), 2) AS avg_fee_per_procedure,
                    COALESCE(ROUND(SUM(fee), 2), 0) AS fee_total,
                    ROUND(COUNT(*)::numeric / NULLIF(COUNT(DISTINCT vn), 0), 2) AS procedures_per_visit,
                    COALESCE(SUM(tcount), 0) AS teeth_total, COALESCE(SUM(qty_count), 0) AS qty_total
                FROM activity
            ),
            months AS (
                SELECT GENERATE_SERIES(DATE_TRUNC('month', start_date::timestamp),
                    DATE_TRUNC('month', end_date::timestamp), INTERVAL '1 month') AS month
                FROM params
            ),
            monthly_counts AS (
                SELECT DATE_TRUNC('month', vstdate::timestamp) AS month, COUNT(*) AS procedures,
                    COUNT(DISTINCT vn) AS visits, COUNT(DISTINCT hn) AS patients,
                    COALESCE(ROUND(SUM(fee), 2), 0) AS fee_total
                FROM activity GROUP BY 1
            ),
            monthly AS (
                SELECT TO_CHAR(m.month, 'YYYY-MM') AS ym, COALESCE(c.procedures, 0) AS procedures,
                    COALESCE(c.visits, 0) AS visits, COALESCE(c.patients, 0) AS patients,
                    COALESCE(c.fee_total, 0) AS fee_total
                FROM months m LEFT JOIN monthly_counts c ON c.month = m.month
            ),
            procedure_catalog AS (
                SELECT a.*, COALESCE(NULLIF(BTRIM(t.thai_name), ''), NULLIF(BTRIM(t.name), ''), 'ไม่ระบุชื่อหัตถการ') AS proc_name,
                    COALESCE(NULLIF(BTRIM(g.name), ''), 'ไม่ระบุกลุ่ม') AS proc_group
                FROM activity a
                LEFT JOIN dttm t ON t.code = a.tmcode
                LEFT JOIN dttm_group g ON g.dttm_group_id = t.dttm_group_id
            ),
            procedure_ranking AS (
                SELECT tmcode, proc_name, COUNT(*) AS procedures, COUNT(DISTINCT vn) AS visits,
                    COUNT(DISTINCT hn) AS patients, COALESCE(ROUND(SUM(fee), 2), 0) AS fee_total
                FROM procedure_catalog GROUP BY tmcode, proc_name
                ORDER BY procedures DESC, tmcode NULLS LAST, proc_name LIMIT 25
            ),
            procedure_groups AS (
                SELECT proc_group AS label, COUNT(*) AS procedures, COUNT(DISTINCT vn) AS visits,
                    COUNT(DISTINCT hn) AS patients, COALESCE(ROUND(SUM(fee), 2), 0) AS fee_total
                FROM procedure_catalog GROUP BY proc_group
            ),
            main_groups AS (
                SELECT COALESCE(NULLIF(REGEXP_REPLACE(proc_group, '[[:space:]]*[0-9]+[[:space:]]*$', ''), ''), 'ไม่ระบุกลุ่ม') AS label,
                    COUNT(*) AS procedures, COUNT(DISTINCT vn) AS visits,
                    COUNT(DISTINCT hn) AS patients, COALESCE(ROUND(SUM(fee), 2), 0) AS fee_total
                FROM procedure_catalog GROUP BY 1
            ),
            schemes AS (
                SELECT COALESCE(NULLIF(BTRIM(pt.name), ''), 'ไม่ระบุสิทธิ') AS label,
                    COUNT(*) AS procedures, COUNT(DISTINCT a.vn) AS visits,
                    COUNT(DISTINCT a.hn) AS patients, COALESCE(ROUND(SUM(a.fee), 2), 0) AS fee_total
                FROM activity a LEFT JOIN ovst o ON o.vn = a.vn
                LEFT JOIN pttype pt ON pt.pttype = o.pttype
                GROUP BY 1
            ),
            demographic_base AS (
                SELECT CASE WHEN p.sex::text IN ('1', '2') THEN p.sex::text ELSE '' END AS sex, a.vn, a.hn, CASE
                    WHEN p.birthday IS NULL OR p.birthday > a.vstdate THEN NULL
                    ELSE DATE_PART('year', AGE(a.vstdate, p.birthday))::int
                END AS age_year
                FROM activity a JOIN patient p ON p.hn = a.hn
            ),
            demographics AS (
                SELECT sex, CASE
                    WHEN age_year < 5 THEN 1 WHEN age_year < 13 THEN 2 WHEN age_year < 20 THEN 3
                    WHEN age_year < 35 THEN 4 WHEN age_year < 60 THEN 5 WHEN age_year >= 60 THEN 6 ELSE 7
                END AS age_order, COUNT(DISTINCT hn) AS patients, COUNT(DISTINCT vn) AS visits,
                    COUNT(*) AS procedures
                FROM demographic_base GROUP BY sex, age_order
            ),
            provider_totals AS (
                SELECT doctor AS code, COUNT(*) AS procedures, COUNT(DISTINCT vn) AS visits,
                    COUNT(DISTINCT hn) AS patients, COALESCE(ROUND(SUM(fee), 2), 0) AS fee_total
                FROM activity WHERE doctor IS NOT NULL GROUP BY doctor ORDER BY procedures DESC, doctor LIMIT 20
            ),
            providers AS (
                SELECT p.*, COALESCE(d.doctor_name, 'ไม่พบชื่อในทะเบียน') AS doctor_name
                FROM provider_totals p
                LEFT JOIN LATERAL (
                    SELECT MIN(NULLIF(BTRIM(d.name), '')) AS doctor_name
                    FROM doctor d WHERE d.code = p.code
                ) d ON TRUE
            ),
            weekday_counts AS (
                SELECT EXTRACT(DOW FROM vstdate)::int AS dow, COUNT(*) AS procedures,
                    COUNT(DISTINCT vn) AS visits, COUNT(DISTINCT hn) AS patients
                FROM activity GROUP BY 1
            ),
            hourly_counts AS (
                SELECT EXTRACT(HOUR FROM begin_time::time)::int AS hour, COUNT(*) AS procedures,
                    COUNT(DISTINCT vn) AS visits, COUNT(DISTINCT hn) AS patients
                FROM activity WHERE begin_time::time < TIME '24:00' GROUP BY 1
            ),
            service_period_counts AS (
                SELECT CASE
                        WHEN begin_time IS NULL OR begin_time::time >= TIME '24:00' THEN 'unknown'
                        WHEN begin_time::time >= TIME '08:30' AND begin_time::time < TIME '16:30' THEN 'regular'
                        ELSE 'after_hours'
                    END AS period,
                    COUNT(*) AS procedures, COUNT(DISTINCT vn) AS visits, COUNT(DISTINCT hn) AS patients
                FROM activity GROUP BY 1
            ),
            quality AS (
                SELECT COUNT(*) AS total, COUNT(vsttime) AS with_vsttime,
                    COUNT(begin_time) AS with_begin, COUNT(end_time) AS with_end
                FROM activity
            ),
            diagnosis AS (
                SELECT i.code, COALESCE(NULLIF(BTRIM(i.tname), ''), NULLIF(BTRIM(i.name), ''), 'ไม่ระบุชื่อการวินิจฉัย') AS label,
                    NULLIF(BTRIM(i.name), '') AS english_name,
                    COUNT(DISTINCT av.hn) AS patients, COUNT(DISTINCT od.vn) AS visits, COUNT(*) AS diag_rows
                FROM (SELECT vn, MIN(hn) AS hn FROM activity WHERE vn IS NOT NULL GROUP BY vn) av
                JOIN ovstdiag od ON od.vn = av.vn JOIN icd101 i ON i.code = od.icd10
                WHERE od.icd10 ~ '^[A-Za-z]'
                GROUP BY i.code, i.tname, i.name ORDER BY visits DESC, i.code LIMIT 15
            ),
            registry AS (
                SELECT NULLIF(BTRIM(n.dn::text), '') AS dn, NULLIF(BTRIM(n.hn::text), '') AS hn,
                    n.regdate, n.dental_patient_type_id
                FROM dtdn n CROSS JOIN params p
                WHERE n.regdate >= p.start_date AND n.regdate < p.end_date + 1
            ),
            patient_types AS (
                SELECT COALESCE(NULLIF(BTRIM(t.dental_patient_type_name), ''), 'ไม่ระบุประเภท') AS label,
                    COUNT(DISTINCT n.dn) AS dn_count, COUNT(DISTINCT n.hn) AS patients
                FROM registry n LEFT JOIN dental_patient_type t ON t.dental_patient_type_id = n.dental_patient_type_id
                GROUP BY 1
            ),
            registration_counts AS (
                SELECT DATE_TRUNC('month', regdate::timestamp) AS month, COUNT(*) AS new_dn,
                    COUNT(DISTINCT hn) AS new_patients
                FROM registry GROUP BY 1
            ),
            registrations AS (
                SELECT TO_CHAR(m.month, 'YYYY-MM') AS ym, COALESCE(r.new_dn, 0) AS new_dn,
                    COALESCE(r.new_patients, 0) AS new_patients
                FROM months m LEFT JOIN registration_counts r ON r.month = m.month
            )
            SELECT
                (SELECT ROW_TO_JSON(k) FROM kpis k) AS kpis,
                (SELECT JSON_AGG(x ORDER BY x.ym) FROM monthly x) AS monthly,
                (SELECT JSON_AGG(x ORDER BY x.procedures DESC, x.tmcode NULLS LAST, x.proc_name) FROM procedure_ranking x) AS ranking,
                (SELECT JSON_AGG(x ORDER BY x.procedures DESC, x.label) FROM procedure_groups x) AS groups,
                (SELECT JSON_AGG(x ORDER BY x.procedures DESC, x.label) FROM main_groups x) AS main_groups,
                (SELECT JSON_AGG(x ORDER BY x.procedures DESC, x.label) FROM schemes x) AS schemes,
                (SELECT JSON_AGG(x ORDER BY (x.sex = ''), x.sex, x.age_order) FROM demographics x) AS demographics,
                (SELECT JSON_AGG(x ORDER BY x.procedures DESC, x.code) FROM providers x) AS providers,
                (SELECT JSON_AGG(x ORDER BY x.dow) FROM weekday_counts x) AS weekdays,
                (SELECT JSON_AGG(x ORDER BY x.hour) FROM hourly_counts x) AS hours,
                (SELECT JSON_AGG(x ORDER BY x.period) FROM service_period_counts x) AS service_periods,
                (SELECT ROW_TO_JSON(x) FROM quality x) AS quality,
                (SELECT JSON_AGG(x ORDER BY x.visits DESC, x.code) FROM diagnosis x) AS diagnosis,
                (SELECT JSON_AGG(x ORDER BY x.dn_count DESC, x.label) FROM patient_types x) AS patient_types,
                (SELECT JSON_AGG(x ORDER BY x.ym) FROM registrations x) AS registrations
            SQL, [$start->toDateString(), $end->toDateString(), $startTime, $endTime]);

        $data = $this->decode($row);
        $data['metadata'] = $this->metadata();

        return $data;
    }

    private function metadata(): array
    {
        return Cache::remember('mis:dental:dtmain:metadata:v1', 600, function () {
            $row = DB::connection('pgsql')->selectOne(<<<'SQL'
                WITH basis AS (
                    SELECT MIN(vstdate)::date AS min_date, MAX(vstdate)::date AS max_date,
                        COUNT(*) AS total_rows, COUNT(DISTINCT NULLIF(BTRIM(vn::text), '')) AS total_visits,
                        COUNT(DISTINCT NULLIF(BTRIM(hn::text), '')) AS total_patients,
                        COUNT(DISTINCT NULLIF(BTRIM(dn::text), '')) AS total_dn
                    FROM dtmain
                ),
                departments AS (
                    SELECT depcode, department, department_active
                    FROM kskdepartment
                    WHERE department ILIKE '%ทันต%'
                ),
                group_tree AS (
                    SELECT dttm_group_id, name, master_id, group_level
                    FROM dttm_group ORDER BY dttm_group_id LIMIT 100
                )
                SELECT
                    (SELECT ROW_TO_JSON(x) FROM basis x) AS basis,
                    (SELECT JSON_AGG(x ORDER BY x.depcode) FROM departments x) AS departments,
                    (SELECT JSON_AGG(x ORDER BY x.dttm_group_id) FROM group_tree x) AS group_tree
                SQL);

            return $this->decode($row);
        });
    }

    private function decode(object $row): array
    {
        return array_map(
            static fn (?string $value): array => json_decode($value ?? '[]', true, 512, JSON_THROW_ON_ERROR),
            get_object_vars($row)
        );
    }
}
