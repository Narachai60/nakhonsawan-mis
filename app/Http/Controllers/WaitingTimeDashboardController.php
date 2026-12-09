<?php

namespace App\Http\Controllers;

use App\Services\WaitingTimeWorkbook;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class WaitingTimeDashboardController extends Controller
{
    /*
     * ถ้า .env ใช้ DB_CONNECTION=pgsql ให้คงไว้แบบนี้
     * ถ้าใช้ connection แยก เช่น pgsql_hosxp ให้แก้เป็น:
     * private string $connection = 'pgsql_hosxp';asfasf
     */
    private string $connection = 'pgsql';

    public function index(Request $request)
    {
        $today = Carbon::now('Asia/Bangkok');
        $defaultStartDate = $today->copy()->subMonthNoOverflow()->startOfMonth()->toDateString();

        return view('waiting-time.dashboard', [
            'startDate' => $request->query('start_date', $defaultStartDate),
            'endDate' => $request->query('end_date', $today->toDateString()),
            'visitGroup' => $this->visitGroup($request),
            'excludeLab' => $request->boolean('exclude_lab'),
        ]);
    }

    private function visitGroup(Request $request): string
    {
        $group = $request->query('visit_group', 'walk_in');
        abort_unless(in_array($group, ['all', 'walk_in', 'appointed'], true), 422, 'กลุ่มผู้ป่วยไม่ถูกต้อง');

        return $group;
    }

    public function data(Request $request)
    {
        $group = $this->visitGroup($request);
        try {
            return response()->json($this->snapshot($request, $group));
        } catch (\Throwable $e) {
            Log::error('Waiting time dashboard error', [
                'message' => $e->getMessage(),
                'file' => $e->getFile(),
                'line' => $e->getLine(),
            ]);

            return response()->json([
                'ok' => false,
                'message' => 'เกิดข้อผิดพลาดในการโหลดข้อมูล',
            ], 500);
        }
    }

    public function export(Request $request, WaitingTimeWorkbook $workbook)
    {
        $group = $this->visitGroup($request);
        $path = null;
        try {
            $report = $this->snapshot($request, $group);
            $directory = storage_path('app');
            if (!is_dir($directory) && !mkdir($directory, 0700, true) && !is_dir($directory)) {
                throw new \RuntimeException('Cannot prepare waiting-time export directory.');
            }
            $path = tempnam($directory, 'queue_');
            if ($path === false) {
                throw new \RuntimeException('Cannot prepare waiting-time export file.');
            }
            $workbook->write($report, $path);
            $start = $report['filters']['start_date'];
            $end = $report['filters']['end_date'];
            $labSuffix = $report['filters']['exclude_lab'] ? '_no-lab' : '';

            return response()->download($path, "waiting-time_{$group}{$labSuffix}_{$start}_{$end}.xlsx", [
                'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
                'Cache-Control' => 'private, no-store',
                'X-Content-Type-Options' => 'nosniff',
            ])->deleteFileAfterSend(true);
        } catch (\Throwable $e) {
            if (is_string($path) && is_file($path)) {
                unlink($path);
            }
            Log::error('Waiting time Excel export failed', ['exception' => get_class($e), 'code' => (string) $e->getCode()]);

            return response()->json(['ok' => false, 'message' => 'ดาวน์โหลด Excel ไม่สำเร็จ กรุณาลองใหม่'], 500);
        }
    }

    private function snapshot(Request $request, string $group): array
    {
        $today = Carbon::now('Asia/Bangkok')->toDateString();
        $startDate = $this->safeDate($request->query('start_date'), $today);
        $endDate = $this->safeDate($request->query('end_date'), $today);
        if ($startDate > $endDate) {
            [$startDate, $endDate] = [$endDate, $startDate];
        }

        $excludeLab = $request->boolean('exclude_lab');
        $labScope = $excludeLab ? 'no_lab' : 'all_lab';
        $cacheKey = "queue_wait_v7:{$group}:{$labScope}:{$startDate}:{$endDate}";
        $ttl = $endDate < $today ? 300 : 60;

        return Cache::store('file')->remember($cacheKey, $ttl, function () use ($startDate, $endDate, $group, $excludeLab) {
            return $this->readReport($startDate, $endDate, $group, $excludeLab);
        });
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

    private function readReport(string $startDate, string $endDate, string $group, bool $excludeLab): array
    {
        $db = DB::connection($this->connection);
        // Older installations store dates and times as text. Use native columns when available.
        $types = $db->selectOne(<<<'SQL'
SELECT count(*) FILTER (WHERE attname = 'vstdate' AND atttypid = 'date'::regtype) AS native_date,
       count(*) FILTER (WHERE attname = 'vsttime' AND atttypid = 'time'::regtype) AS native_open_time,
       count(*) FILTER (WHERE attname ~ '^service([1-9]|1[0-9]|20)$' AND atttypid = 'time'::regtype) AS native_service_times
FROM pg_attribute
WHERE attrelid = 'service_time'::regclass AND attnum > 0 AND NOT attisdropped
SQL
        );

        $rows = $db->select($this->reportSql($types, $group, $excludeLab), [
            'start_date' => $startDate,
            'end_date' => $endDate,
        ]);
        $report = ['summary' => null, 'daily' => [], 'monthly' => [], 'yearly' => []];
        foreach ($rows as $record) {
            $row = (array) $record;
            $period = $row['period'];
            unset($row['period']);
            if ($period !== 'daily') {
                unset($row['doctor_count']);
            }
            if ($period === 'summary') {
                unset($row['period_sort'], $row['period_text']);
                $report['summary'] = $this->normalizeSummary($row);
            } else {
                $report[$period][] = $row;
            }
        }

        if ($report['summary'] === null) {
            throw new \UnexpectedValueException('Missing waiting-time aggregate.');
        }

        return [
            'ok' => true,
            'filters' => [
                'visit_group' => $group,
                'exclude_lab' => $excludeLab,
                'start_date' => $startDate,
                'end_date' => $endDate,
                'updated_at' => Carbon::now('Asia/Bangkok')->format('d/m/Y H:i:s'),
            ],
        ] + $report;
    }

    private function normalizeSummary(array $row): array
    {
        $keys = [
            'visit_count',
            'patient_count',
            'avg_wait_visit_to_screen_min',
            'avg_wait_screen_to_doctor_min',
            'avg_wait_doctor_to_rx_min',
            'avg_total_wait_min',
            'median_total_wait_min',
            'p90_total_wait_min',
            'p95_total_wait_min',
            'min_total_wait_min',
            'max_total_wait_min',
            'wait_0_60_count',
            'wait_61_90_count',
            'wait_91_120_count',
            'wait_over_120_count',
            'within_60_percent',
            'within_90_percent',
            'within_120_percent',
            'over_120_percent',
        ];

        foreach ($keys as $key) {
            if (!isset($row[$key]) || $row[$key] === null || $row[$key] === '') {
                $row[$key] = 0;
            }
        }

        $row['avg_total_wait_text'] = $this->minutesText($row['avg_total_wait_min']);
        $row['median_total_wait_text'] = $this->minutesText($row['median_total_wait_min']);
        $row['p90_total_wait_text'] = $this->minutesText($row['p90_total_wait_min']);
        $row['max_total_wait_text'] = $this->minutesText($row['max_total_wait_min']);

        $row['first_visit_time'] = $row['first_visit_time'] ?? '-';
        $row['last_rx_time'] = $row['last_rx_time'] ?? '-';

        return $row;
    }

    private function minutesText($minutes): string
    {
        $minutes = (float) ($minutes ?? 0);
        $total = (int) floor($minutes);

        $hours = intdiv($total, 60);
        $mins = $total % 60;

        return $hours . ' ชม. ' . $mins . ' นาที';
    }

    private function reportSql(object $types, string $group, bool $excludeLab = false): string
    {
        $date = (int) $types->native_date === 1 ? 'st.vstdate' : <<<'SQL'
CASE
    WHEN st.vstdate::text ~ '^[0-9]{4}-[0-9]{2}-[0-9]{2}$' THEN st.vstdate::date
    WHEN st.vstdate::text ~ '^[0-9]{1,2}/[0-9]{1,2}/[0-9]{4}$' THEN make_date(
        split_part(st.vstdate::text, '/', 3)::int - CASE WHEN split_part(st.vstdate::text, '/', 3)::int > 2400 THEN 543 ELSE 0 END,
        split_part(st.vstdate::text, '/', 2)::int, split_part(st.vstdate::text, '/', 1)::int)
END
SQL;

        // The original report measures whole seconds, including when HOSxP records fractions.
        $openTime = (int) $types->native_open_time === 1
            ? "split_part(st.vsttime::text, '.', 1)::time"
            : "substring(st.vsttime::text from '([0-9]{1,2}:[0-9]{2}:[0-9]{2})')::time";
        $serviceTime = (int) $types->native_service_times === 20
            ? "split_part(slot.recorded_time, '.', 1)::time"
            : "substring(slot.recorded_time from '([0-9]{1,2}:[0-9]{2}:[0-9]{2})')::time";

        $slots = [];
        for ($i = 1; $i <= 20; $i++) {
            $slots[] = "(e.service{$i}_dep::text, e.service{$i}::text)";
        }
        $slotValues = implode(",\n            ", $slots);
        $appointment = $group === 'appointed' ? 'EXISTS' : 'NOT EXISTS';
        $appointmentFilter = $group === 'all' ? '' : <<<SQL
      AND {$appointment} (
          SELECT 1 FROM oapp a
          WHERE a.hn = v.hn AND a.nextdate::date = v.visit_date
            AND a.nextdate::date BETWEEN v.first_date AND v.last_date
            AND nullif(btrim(a.hn::text), '') IS NOT NULL
      )
SQL;
        $labFilter = $excludeLab
            ? 'AND NOT EXISTS (SELECT 1 FROM lab_head l WHERE l.vn = v.vn)'
            : '';

        return <<<SQL
WITH bounds AS (
    SELECT CAST(:start_date AS date) AS first_date, CAST(:end_date AS date) AS last_date
), visits AS (
    SELECT st.*, {$date} AS visit_date, {$openTime} AS open_time, b.first_date, b.last_date
    FROM service_time st CROSS JOIN bounds b
    WHERE {$date} BETWEEN b.first_date AND b.last_date
), eligible AS (
    SELECT v.*
    FROM visits v
    WHERE v.open_time BETWEEN time '08:30' AND time '16:30'
      AND extract(isodow FROM v.visit_date) < 6
      AND NOT EXISTS (SELECT 1 FROM holiday h WHERE h.holiday_date::date = v.visit_date)
      AND NOT EXISTS (SELECT 1 FROM ipt i WHERE i.vn = v.vn)
      AND NOT EXISTS (
          SELECT 1 FROM oapp a
          WHERE a.hn = v.hn AND a.nextdate::date = v.visit_date
            AND a.nextdate::date BETWEEN v.first_date AND v.last_date
            AND nullif(btrim(a.hn::text), '') IS NOT NULL
            AND a.clinic::text = '047'
      )
{$appointmentFilter}
      {$labFilter}
), points AS (
    SELECT e.vn, e.hn, e.visit_date, e.open_time,
           lpad(trim(slot.department), 3, '0') AS depcode, {$serviceTime} AS service_time
    FROM eligible e
    CROSS JOIN LATERAL (VALUES
            {$slotValues}
    ) AS slot(department, recorded_time)
    WHERE slot.recorded_time IS NOT NULL AND lpad(trim(slot.department), 3, '0') IN ('031', '009', '010')
), timestamps AS (
    SELECT vn, hn, visit_date, open_time, depcode,
           (visit_date + CASE WHEN service_time < open_time THEN 1 ELSE 0 END) + service_time AS service_ts
    FROM points
), visit_times AS (
    SELECT vn, hn, visit_date, visit_date + open_time AS open_ts,
           min(service_ts) FILTER (WHERE depcode = '031') AS screen_ts,
           min(service_ts) FILTER (WHERE depcode = '009') AS doctor_ts,
           max(service_ts) FILTER (WHERE depcode = '010') AS rx_ts
    FROM timestamps
    GROUP BY vn, hn, visit_date, open_time
), measured AS (
    SELECT vn, hn, visit_date, date_trunc('month', visit_date)::date AS month_start,
           date_trunc('year', visit_date)::date AS year_start, open_ts, rx_ts,
           round(extract(epoch FROM screen_ts - open_ts)::numeric / 60, 2) AS screen_min,
           round(extract(epoch FROM doctor_ts - screen_ts)::numeric / 60, 2) AS doctor_min,
           round(extract(epoch FROM rx_ts - doctor_ts)::numeric / 60, 2) AS rx_min,
           round(extract(epoch FROM rx_ts - open_ts)::numeric / 60, 2) AS total_min
    FROM visit_times
    WHERE screen_ts >= open_ts AND doctor_ts >= screen_ts AND rx_ts >= doctor_ts
      AND rx_ts::time BETWEEN time '08:30' AND time '16:30'
), daily_doctors AS (
    SELECT m.visit_date, count(DISTINCT d.code) AS doctor_count
    FROM (SELECT DISTINCT visit_date, vn FROM measured) m
    JOIN ovst o ON o.vn = m.vn
    JOIN doctor d ON d.code = o.doctor
    WHERE nullif(btrim(d.name), '') IS NOT NULL
      AND nullif(btrim(d.code::text), '') IS NOT NULL
    GROUP BY m.visit_date
), stats AS (
    SELECT CASE WHEN grouping(visit_date) = 0 THEN 'daily'
                WHEN grouping(month_start) = 0 THEN 'monthly'
                WHEN grouping(year_start) = 0 THEN 'yearly' ELSE 'summary' END AS period,
           coalesce(visit_date, month_start, year_start) AS period_start,
           count(DISTINCT vn) AS visit_count, count(DISTINCT hn) AS patient_count,
           count(*) AS samples, avg(screen_min) AS avg_screen, avg(doctor_min) AS avg_doctor,
           avg(rx_min) AS avg_rx, avg(total_min) AS avg_total,
           percentile_cont(ARRAY[0.50,0.90,0.95]) WITHIN GROUP (ORDER BY total_min) AS percentiles,
           min(total_min) AS min_wait, max(total_min) AS max_wait,
           count(*) FILTER (WHERE total_min <= 60) AS n60,
           count(*) FILTER (WHERE total_min > 60 AND total_min <= 90) AS n90,
           count(*) FILTER (WHERE total_min > 90 AND total_min <= 120) AS n120,
           count(*) FILTER (WHERE total_min > 120) AS n_over,
           min(open_ts) AS first_open, max(rx_ts) AS last_rx
    FROM measured
    GROUP BY GROUPING SETS ((visit_date), (month_start), (year_start), ())
)
SELECT period, period_start::text AS period_sort,
       CASE period WHEN 'daily' THEN to_char(period_start + interval '543 years', 'DD/MM/YYYY')
                   WHEN 'monthly' THEN to_char(period_start + interval '543 years', 'MM/YYYY')
                   WHEN 'yearly' THEN (extract(year FROM period_start)::int + 543)::text END AS period_text,
       visit_count, patient_count,
       round(coalesce(avg_screen, 0), 2) AS avg_wait_visit_to_screen_min,
       round(coalesce(avg_doctor, 0), 2) AS avg_wait_screen_to_doctor_min,
       round(coalesce(avg_rx, 0), 2) AS avg_wait_doctor_to_rx_min,
       round(coalesce(avg_total, 0), 2) AS avg_total_wait_min,
       round(coalesce(percentiles[1]::numeric, 0), 2) AS median_total_wait_min,
       round(coalesce(percentiles[2]::numeric, 0), 2) AS p90_total_wait_min,
       round(coalesce(percentiles[3]::numeric, 0), 2) AS p95_total_wait_min,
       round(coalesce(min_wait, 0), 2) AS min_total_wait_min,
       round(coalesce(max_wait, 0), 2) AS max_total_wait_min,
       n60 AS wait_0_60_count, n90 AS wait_61_90_count, n120 AS wait_91_120_count, n_over AS wait_over_120_count,
       round(coalesce(n60::numeric * 100 / nullif(samples, 0), 0), 2) AS within_60_percent,
       round(coalesce((n60+n90)::numeric * 100 / nullif(samples, 0), 0), 2) AS within_90_percent,
       round(coalesce((n60+n90+n120)::numeric * 100 / nullif(samples, 0), 0), 2) AS within_120_percent,
       round(coalesce(n_over::numeric * 100 / nullif(samples, 0), 0), 2) AS over_120_percent,
       (floor(avg_total)::int / 60)::text || ' ชม. ' || (floor(avg_total)::int % 60)::text || ' นาที' AS avg_total_wait_text,
       coalesce(to_char(first_open, CASE WHEN period IN ('daily', 'summary') THEN 'HH24:MI:SS' ELSE 'DD/MM/YYYY HH24:MI' END), '-') AS first_visit_time,
       coalesce(to_char(last_rx, CASE WHEN period IN ('daily', 'summary') THEN 'HH24:MI:SS' ELSE 'DD/MM/YYYY HH24:MI' END), '-') AS last_rx_time,
       CASE WHEN period = 'daily' THEN coalesce(d.doctor_count, 0) END AS doctor_count
FROM stats s
LEFT JOIN daily_doctors d ON s.period = 'daily' AND d.visit_date = s.period_start
ORDER BY period, period_start
SQL;
    }
}
