<?php

declare(strict_types=1);

namespace App\Services;

use DateTimeImmutable;
use DateTimeZone;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

class QueueFlowErService
{
    private array $config;

    private string $connection;

    private string $timezone;

    private int $maxSegmentMinutes;

    private int $maxTriageMinutes;

    private int $tokenTtlSeconds;

    /**
     * In-memory cache of table columns keyed by connection:table for the current request.
     *
     * @var array<string, array<string>>
     */
    private array $schemaMemory = [];

    public function __construct(?array $config = null)
    {
        if ($config !== null) {
            $this->config = $config;
        } elseif (function_exists('config')) {
            $loaded = config('queue_flow');
            $this->config = is_array($loaded) ? $loaded : $this->loadDefaultConfigFile();
        } else {
            $this->config = $this->loadDefaultConfigFile();
        }

        $er = $this->getErConfig();
        $this->connection = (string) ($this->config['connection'] ?? 'pgsql');
        $this->timezone = (string) ($this->config['timezone'] ?? 'Asia/Bangkok');
        $this->maxSegmentMinutes = max(60, (int) ($er['max_segment_minutes'] ?? 720));
        $this->maxTriageMinutes = max(10, (int) ($er['max_triage_minutes'] ?? 180));
        $this->tokenTtlSeconds = max(60, (int) ($er['token_ttl_seconds'] ?? 1800));
    }

    private function loadDefaultConfigFile(): array
    {
        $path = dirname(__DIR__, 2) . '/config/queue_flow.php';
        if (is_file($path)) {
            $loaded = require $path;
            if (is_array($loaded)) {
                return $loaded;
            }
        }

        return [
            'connection' => 'pgsql',
            'timezone' => 'Asia/Bangkok',
            'default_range_days' => 7,
            'er' => $this->defaultErConfig(),
        ];
    }

    private function defaultErConfig(): array
    {
        return [
            'triage_target_minutes' => 4,
            'formula_20_70_30' => [
                'door_to_doctor' => 20,
                'treatment' => 70,
                'disposition' => 30,
                'total_los' => 120,
            ],
            'observe_target_minutes' => 240,
            'esi_targets' => [
                1 => ['label' => 'ระดับ 1 วิกฤต (สีแดง)', 'short_label' => 'ESI 1 แดง', 'wait_min' => 0, 'legacy_wait_min' => 4, 'color' => '#dc2626'],
                2 => ['label' => 'ระดับ 2 ฉุกเฉินเร่งด่วน (สีชมพู/ส้ม)', 'short_label' => 'ESI 2 ชมพู', 'wait_min' => 10, 'legacy_wait_min' => 10, 'color' => '#ec4899'],
                3 => ['label' => 'ระดับ 3 เร่งด่วน (สีเหลือง)', 'short_label' => 'ESI 3 เหลือง', 'wait_min' => 20, 'legacy_wait_min' => 30, 'color' => '#eab308'],
                4 => ['label' => 'ระดับ 4 ไม่รุนแรง (สีเขียว)', 'short_label' => 'ESI 4 เขียว', 'wait_min' => 60, 'legacy_wait_min' => 60, 'color' => '#16a34a'],
                5 => ['label' => 'ระดับ 5 ไม่ฉุกเฉิน (สีขาว)', 'short_label' => 'ESI 5 ขาว', 'wait_min' => 120, 'legacy_wait_min' => 120, 'color' => '#64748b'],
            ],
            'fast_track_targets' => [
                'stroke_ct' => 25,
                'stroke_needle' => 60,
                'stemi_ekg' => 10,
                'stemi_needle' => 30,
                'stemi_balloon' => 90,
                'sepsis_abx' => 60,
            ],
            'shifts' => [
                'morning' => ['label' => 'เวรเช้า (08:00–16:00)', 'hours' => '08:00–16:00', 'start' => 8, 'end' => 16],
                'afternoon' => ['label' => 'เวรบ่าย (16:00–00:00)', 'hours' => '16:00–00:00', 'start' => 16, 'end' => 24],
                'night' => ['label' => 'เวรดึก (00:00–08:00)', 'hours' => '00:00–08:00', 'start' => 0, 'end' => 8],
            ],
            'max_segment_minutes' => 720,
            'max_triage_minutes' => 180,
            'cache_ttl_today' => 60,
            'cache_ttl_past' => 300,
            'schema_cache_ttl' => 900,
            'token_ttl_seconds' => 1800,
            'sources' => [],
        ];
    }

    public function getErConfig(): array
    {
        $configured = $this->config['er'] ?? [];

        return array_replace_recursive($this->defaultErConfig(), is_array($configured) ? $configured : []);
    }

    public function normalizeFilters(array $input, ?DateTimeImmutable $now = null): array
    {
        $tz = new DateTimeZone($this->timezone);
        $now = $now ?? new DateTimeImmutable('now', $tz);
        $today = $now->format('Y-m-d');
        $rangeDays = max(1, (int) ($this->config['default_range_days'] ?? 7));
        $defaultStart = $now->modify('-' . ($rangeDays - 1) . ' days')->format('Y-m-d');

        $startDate = $this->safeDate($input['start_date'] ?? null, $defaultStart);
        $endDate = $this->safeDate($input['end_date'] ?? null, $today);
        if ($startDate > $endDate) {
            [$startDate, $endDate] = [$endDate, $startDate];
        }

        $startObj = new DateTimeImmutable($startDate, $tz);
        $endObj = new DateTimeImmutable($endDate, $tz);
        if ((int) $startObj->diff($endObj)->days > 365) {
            $startDate = $endObj->modify('-365 days')->format('Y-m-d');
            $startObj = new DateTimeImmutable($startDate, $tz);
        }
        $days = (int) $startObj->diff($endObj)->days + 1;

        $esiScope = strtolower(trim((string) ($input['esi_scope'] ?? 'all')));
        if (!in_array($esiScope, ['all', 'urgent_1_3', 'observe', '1', '2', '3', '4', '5'], true)) {
            $esiScope = 'all';
        }

        $shift = strtolower(trim((string) ($input['shift'] ?? 'all')));
        if (!in_array($shift, ['all', 'morning', 'afternoon', 'night'], true)) {
            $shift = 'all';
        }

        $disposition = strtolower(trim((string) ($input['disposition'] ?? 'all')));
        if (!in_array($disposition, ['all', 'home', 'admit', 'refer', 'other'], true)) {
            $disposition = 'all';
        }

        $useFallback = array_key_exists('use_fallback', $input)
            ? $this->toBool($input['use_fallback'])
            : true;

        return [
            'start_date' => $startDate,
            'end_date' => $endDate,
            'days' => $days,
            'esi_scope' => $esiScope,
            'shift' => $shift,
            'disposition' => $disposition,
            'use_fallback' => $useFallback,
            'max_segment_minutes' => $this->maxSegmentMinutes,
        ];
    }

    public function getAnalyticsReport(array $rawFilters, bool $bypassCache = false): array
    {
        $tz = new DateTimeZone($this->timezone);
        $now = new DateTimeImmutable('now', $tz);
        $today = $now->format('Y-m-d');
        $filters = $this->normalizeFilters($rawFilters, $now);
        $erCfg = $this->getErConfig();

        $cacheKey = 'queue_flow_er_v1:' . md5(json_encode($filters));
        $ttl = $filters['end_date'] < $today
            ? (int) ($erCfg['cache_ttl_past'] ?? 300)
            : (int) ($erCfg['cache_ttl_today'] ?? 60);

        $runner = function () use ($filters, $now): array {
            $fetched = $this->fetchRawRows($filters);

            return $this->buildReport($fetched['rows'], $filters, $fetched['schema'], $now);
        };

        if ($bypassCache && class_exists(Cache::class)) {
            $fresh = $runner();
            Cache::store('file')->put($cacheKey, $fresh, $ttl);

            return $fresh;
        }

        if (class_exists(Cache::class)) {
            return Cache::store('file')->remember($cacheKey, $ttl, $runner);
        }

        return $runner();
    }

    public function getVisits(array $rawFilters): array
    {
        $tz = new DateTimeZone($this->timezone);
        $now = new DateTimeImmutable('now', $tz);
        $filters = $this->normalizeFilters($rawFilters, $now);

        $rawCacheKey = 'queue_flow_er_raw_v1:' . md5($filters['start_date'] . '|' . $filters['end_date']);
        $today = $now->format('Y-m-d');
        $erCfg = $this->getErConfig();
        $ttl = $filters['end_date'] < $today
            ? (int) ($erCfg['cache_ttl_past'] ?? 300)
            : (int) ($erCfg['cache_ttl_today'] ?? 60);

        $fetched = class_exists(Cache::class)
            ? Cache::store('file')->remember($rawCacheKey, $ttl, fn (): array => $this->fetchRawRows($filters))
            : $this->fetchRawRows($filters);

        return $this->buildVisitsPage($fetched['rows'], $filters, $rawFilters, $now);
    }

    public function getVisitTimeline(string $visitToken): ?array
    {
        $clean = strtolower(trim($visitToken));
        if (!preg_match('/^[a-f0-9]{64}$/', $clean)) {
            return null;
        }
        if (!class_exists(Cache::class)) {
            return null;
        }

        $entry = Cache::store('file')->get('qfe_vtok:' . $clean);
        if (!is_array($entry) || empty($entry['payload']) || !is_array($entry['payload'])) {
            return null;
        }

        $expected = hash_hmac('sha256', 'qfe_v1|' . ($entry['vstdate'] ?? '') . '|' . ($entry['sig'] ?? ''), $this->visitTokenSecret());
        if (!hash_equals($expected, $clean)) {
            return null;
        }

        return $entry['payload'];
    }

    /**
     * Schema-aware read-only fetch against HOSxP XE v4 PostgreSQL.
     * Strictly ASCII-only SQL. Never returns raw hn, cid, fname, lname, birthday, or update_staff.
     *
     * @return array{rows: array<int, array<string, mixed>>, schema: array<string, mixed>}
     */
    public function fetchRawRows(array $filters): array
    {
        $erCols = $this->getTableColumns('er_regist');
        $ovstCols = $this->getTableColumns('ovst');
        $eetCols = $this->getTableColumns('er_emergency_type');
        $elsCols = $this->getTableColumns('er_leave_status');
        $iptCols = $this->getTableColumns('ipt');
        $referCols = $this->getTableColumns('referout');
        $ostCols = $this->getTableColumns('ovst_service_time');
        $labCols = $this->getTableColumns('lab_head');
        $xrayCols = $this->getTableColumns('xray_head');
        $xrayReportCols = $this->getTableColumns('xray_report');

        $hasErCol = static fn (string $c): bool => in_array(strtolower($c), $erCols, true);
        $hasXrCol = static fn (string $c): bool => in_array(strtolower($c), $xrayReportCols, true);
        $hasXhCol = static fn (string $c): bool => in_array(strtolower($c), $xrayCols, true);
        $hasOst = in_array('vn', $ostCols, true)
            && in_array('ovst_service_time_type_code', $ostCols, true)
            && in_array('service_begin_datetime', $ostCols, true);
        $hasOstEnd = $hasOst && in_array('service_end_datetime', $ostCols, true);
        $hasEet = in_array('er_emergency_type', $eetCols, true) && in_array('name', $eetCols, true);
        $elsNameCol = in_array('er_leave_status_name', $elsCols, true)
            ? 'er_leave_status_name'
            : (in_array('name', $elsCols, true) ? 'name' : null);
        $hasEls = $hasErCol('er_leave_status_id')
            && in_array('er_leave_status_id', $elsCols, true)
            && $elsNameCol !== null;
        $hasIpt = in_array('vn', $iptCols, true);
        $hasRefer = in_array('vn', $referCols, true);
        $hasLab = in_array('vn', $labCols, true)
            && in_array('order_date', $labCols, true)
            && in_array('order_time', $labCols, true)
            && in_array('report_date', $labCols, true)
            && in_array('report_time', $labCols, true);
        $hasXrayReportStart = $hasXrCol('vn') && (
            ($hasXrCol('request_date') && $hasXrCol('request_time'))
            || $hasXrCol('order_datetime')
        );
        $hasXrayReportEnd = $hasXrCol('vn') && (
            ($hasXrCol('confirm_radiology_date') && $hasXrCol('confirm_radiology_time'))
            || ($hasXrCol('confirm_read_date') && $hasXrCol('confirm_read_time'))
            || ($hasXrCol('report_date') && $hasXrCol('report_time'))
            || ($hasXrCol('accept_date') && $hasXrCol('accept_time'))
        );
        $hasXrayReport = $hasXrayReportStart && $hasXrayReportEnd;
        $hasXrayHead = $hasXhCol('vn')
            && ($hasXhCol('order_date_time') || ($hasXhCol('order_date') && $hasXhCol('order_time')))
            && $hasXhCol('report_date')
            && $hasXhCol('report_time');
        $hasXray = $hasXrayReport || $hasXrayHead;

        $ctes = [
            'params AS (SELECT CAST(:start_date AS date) AS start_date, CAST(:end_date AS date) AS end_date)',
        ];

        if ($hasOst) {
            $endExpr = $hasOstEnd
                ? 'MAX(ost.service_end_datetime::timestamp)'
                : 'NULL::timestamp';
            $ctes[] = "ost_er AS (
                SELECT ost.vn,
                       MIN(ost.service_begin_datetime::timestamp) AS ost_begin_dt,
                       {$endExpr} AS ost_end_dt
                FROM ovst_service_time ost
                INNER JOIN ovst o_ost ON o_ost.vn = ost.vn
                CROSS JOIN params pa
                WHERE o_ost.vstdate::date BETWEEN pa.start_date AND pa.end_date
                  AND UPPER(BTRIM(COALESCE(ost.ovst_service_time_type_code::text, ''))) = 'OPD-ER'
                GROUP BY ost.vn
            )";
        }

        if ($hasLab) {
            $ctes[] = "lab_agg AS (
                SELECT lh.vn,
                       MIN(CASE WHEN lh.order_date IS NOT NULL AND substring(lh.order_time::text FROM '([0-9]{1,2}:[0-9]{2}:[0-9]{2})') IS NOT NULL
                                THEN lh.order_date::date + substring(lh.order_time::text FROM '([0-9]{1,2}:[0-9]{2}:[0-9]{2})')::time END) AS lab_order_dt,
                       MAX(CASE WHEN lh.report_date IS NOT NULL AND substring(lh.report_time::text FROM '([0-9]{1,2}:[0-9]{2}:[0-9]{2})') IS NOT NULL
                                THEN lh.report_date::date + substring(lh.report_time::text FROM '([0-9]{1,2}:[0-9]{2}:[0-9]{2})')::time END) AS lab_report_dt
                FROM lab_head lh
                INNER JOIN ovst o_lab ON o_lab.vn = lh.vn
                CROSS JOIN params pa
                WHERE o_lab.vstdate::date BETWEEN pa.start_date AND pa.end_date
                GROUP BY lh.vn
            )";
        }

        if ($hasXrayReport) {
            $xrDateTimeExpr = static function (string $dCol, string $tCol): string {
                return "CASE WHEN xr.{$dCol} IS NOT NULL AND substring(xr.{$tCol}::text FROM '([0-9]{1,2}:[0-9]{2}:[0-9]{2})') IS NOT NULL "
                    . "THEN xr.{$dCol}::date + substring(xr.{$tCol}::text FROM '([0-9]{1,2}:[0-9]{2}:[0-9]{2})')::time END";
            };
            $xrStartParts = [];
            if ($hasXrCol('request_date') && $hasXrCol('request_time')) {
                $xrStartParts[] = $xrDateTimeExpr('request_date', 'request_time');
            }
            if ($hasXrCol('order_datetime')) {
                $xrStartParts[] = 'xr.order_datetime::timestamp';
            }
            $xrEndParts = [];
            if ($hasXrCol('confirm_radiology_date') && $hasXrCol('confirm_radiology_time')) {
                $xrEndParts[] = $xrDateTimeExpr('confirm_radiology_date', 'confirm_radiology_time');
            }
            if ($hasXrCol('confirm_read_date') && $hasXrCol('confirm_read_time')) {
                $xrEndParts[] = $xrDateTimeExpr('confirm_read_date', 'confirm_read_time');
            }
            if ($hasXrCol('report_date') && $hasXrCol('report_time')) {
                $xrEndParts[] = $xrDateTimeExpr('report_date', 'report_time');
            }
            if ($hasXrCol('accept_date') && $hasXrCol('accept_time')) {
                $xrEndParts[] = $xrDateTimeExpr('accept_date', 'accept_time');
            }
            $xrStartSql = count($xrStartParts) > 1 ? 'COALESCE(' . implode(', ', $xrStartParts) . ')' : $xrStartParts[0];
            $xrEndSql = count($xrEndParts) > 1 ? 'COALESCE(' . implode(', ', $xrEndParts) . ')' : $xrEndParts[0];

            $ctes[] = "xray_agg AS (
                SELECT xr.vn,
                       MIN({$xrStartSql}) AS xray_order_dt,
                       MAX({$xrEndSql}) AS xray_report_dt
                FROM xray_report xr
                INNER JOIN ovst o_xr ON o_xr.vn = xr.vn
                CROSS JOIN params pa
                WHERE o_xr.vstdate::date BETWEEN pa.start_date AND pa.end_date
                GROUP BY xr.vn
            )";
        } elseif ($hasXrayHead) {
            $xhStartParts = [];
            if ($hasXhCol('order_date_time')) {
                $xhStartParts[] = 'xh.order_date_time::timestamp';
            }
            if ($hasXhCol('order_date') && $hasXhCol('order_time')) {
                $xhStartParts[] = "CASE WHEN xh.order_date IS NOT NULL AND substring(xh.order_time::text FROM '([0-9]{1,2}:[0-9]{2}:[0-9]{2})') IS NOT NULL "
                    . "THEN xh.order_date::date + substring(xh.order_time::text FROM '([0-9]{1,2}:[0-9]{2}:[0-9]{2})')::time END";
            }
            $xhStartSql = count($xhStartParts) > 1 ? 'COALESCE(' . implode(', ', $xhStartParts) . ')' : $xhStartParts[0];
            $ctes[] = "xray_agg AS (
                SELECT xh.vn,
                       MIN({$xhStartSql}) AS xray_order_dt,
                       MAX(CASE WHEN xh.report_date IS NOT NULL AND substring(xh.report_time::text FROM '([0-9]{1,2}:[0-9]{2}:[0-9]{2})') IS NOT NULL
                                THEN xh.report_date::date + substring(xh.report_time::text FROM '([0-9]{1,2}:[0-9]{2}:[0-9]{2})')::time END) AS xray_report_dt
                FROM xray_head xh
                INNER JOIN ovst o_xr ON o_xr.vn = xh.vn
                CROSS JOIN params pa
                WHERE o_xr.vstdate::date BETWEEN pa.start_date AND pa.end_date
                GROUP BY xh.vn
            )";
        }

        $optEr = static fn (string $col, string $alias, bool $asText = true): string => $hasErCol($col)
            ? ('er.' . $col . ($asText ? '::text' : '') . ' AS ' . $alias)
            : ('NULL AS ' . $alias);

        $hasHn = in_array('hn', $ovstCols, true);
        $hasOqueue = in_array('oqueue', $ovstCols, true);
        $hasVsttime = in_array('vsttime', $ovstCols, true);

        $selects = [
            'er.vn',
            $hasHn ? "DENSE_RANK() OVER (ORDER BY COALESCE(NULLIF(BTRIM(o.hn::text), ''), o.vn::text)) AS patient_bucket" : 'NULL AS patient_bucket',
            $hasOqueue ? 'o.oqueue' : 'NULL AS oqueue',
            'o.vstdate::date AS vstdate',
            $hasVsttime ? 'o.vsttime::text AS vsttime' : 'NULL AS vsttime',
            $optEr('enter_er_time', 'enter_er_time'),
            $optEr('triage_datetime', 'triage_datetime'),
            $optEr('time_to_triage_second', 'time_to_triage_second', false),
            $optEr('doctor_tx_time', 'doctor_tx_time'),
            $optEr('disposition_decision_datetime', 'disposition_decision_datetime'),
            $optEr('finish_time', 'finish_time'),
            $optEr('leave_datetime', 'leave_datetime'),
            $optEr('er_emergency_type', 'er_emergency_type'),
            $hasEet ? 'eet.name::text AS er_emergency_type_name' : 'NULL AS er_emergency_type_name',
            $optEr('observe', 'observe_flag'),
            $optEr('er_leave_status_id', 'er_leave_status_id'),
            $hasEls ? "els.{$elsNameCol}::text AS er_leave_status_name" : 'NULL AS er_leave_status_name',
            $optEr('brain_imaging_start_datetime', 'brain_imaging_start_datetime'),
            $optEr('stroke_needle_datetime', 'stroke_needle_datetime'),
            $optEr('ecg_performed_datetime', 'ecg_performed_datetime'),
            $optEr('stemi_balloon_datetime', 'stemi_balloon_datetime'),
            $optEr('sepsis_recognition_datetime', 'sepsis_recognition_datetime'),
            $optEr('antibiotics_datetime', 'antibiotics_datetime'),
            $hasIpt ? 'CASE WHEN EXISTS (SELECT 1 FROM ipt i WHERE i.vn = o.vn) THEN 1 ELSE 0 END AS admit_flag' : '0 AS admit_flag',
            $hasRefer ? 'CASE WHEN EXISTS (SELECT 1 FROM referout ro WHERE ro.vn = o.vn) THEN 1 ELSE 0 END AS refer_flag' : '0 AS refer_flag',
            $hasOst ? 'ost_er.ost_begin_dt::text AS ost_er_begin_dt' : 'NULL AS ost_er_begin_dt',
            $hasOst ? 'ost_er.ost_end_dt::text AS ost_er_end_dt' : 'NULL AS ost_er_end_dt',
            $hasLab ? 'lab_agg.lab_order_dt::text AS lab_order_dt' : 'NULL AS lab_order_dt',
            $hasLab ? 'lab_agg.lab_report_dt::text AS lab_report_dt' : 'NULL AS lab_report_dt',
            $hasXray ? 'xray_agg.xray_order_dt::text AS xray_order_dt' : 'NULL AS xray_order_dt',
            $hasXray ? 'xray_agg.xray_report_dt::text AS xray_report_dt' : 'NULL AS xray_report_dt',
        ];

        $joins = [
            'FROM er_regist er',
            'INNER JOIN ovst o ON o.vn = er.vn',
        ];
        if ($hasEet && $hasErCol('er_emergency_type')) {
            $joins[] = 'LEFT JOIN er_emergency_type eet ON er.er_emergency_type = eet.er_emergency_type';
        }
        if ($hasEls) {
            $joins[] = 'LEFT JOIN er_leave_status els ON er.er_leave_status_id = els.er_leave_status_id';
        }
        if ($hasOst) {
            $joins[] = 'LEFT JOIN ost_er ON ost_er.vn = o.vn';
        }
        if ($hasLab) {
            $joins[] = 'LEFT JOIN lab_agg ON lab_agg.vn = o.vn';
        }
        if ($hasXray) {
            $joins[] = 'LEFT JOIN xray_agg ON xray_agg.vn = o.vn';
        }
        $joins[] = 'CROSS JOIN params pa';

        $sql = 'WITH ' . implode(",\n", $ctes) . "\nSELECT\n    "
            . implode(",\n    ", $selects) . "\n"
            . implode("\n", $joins)
            . "\nWHERE o.vstdate::date BETWEEN pa.start_date AND pa.end_date\n"
            . "  AND NULLIF(BTRIM(o.vn::text), '') IS NOT NULL\n"
            . 'ORDER BY o.vstdate DESC, o.vsttime DESC';

        $raw = DB::connection($this->connection)->select($sql, [
            'start_date' => $filters['start_date'],
            'end_date' => $filters['end_date'],
        ]);

        $rows = array_map(static fn ($r): array => (array) $r, $raw);

        $schemaInfo = [
            'source' => 'hosxp_pg',
            'er_regist_columns' => $erCols,
            'available_optional_fields' => [
                'triage_datetime' => $hasErCol('triage_datetime'),
                'time_to_triage_second' => $hasErCol('time_to_triage_second'),
                'doctor_tx_time' => $hasErCol('doctor_tx_time'),
                'disposition_decision_datetime' => $hasErCol('disposition_decision_datetime'),
                'finish_time' => $hasErCol('finish_time'),
                'leave_datetime' => $hasErCol('leave_datetime'),
                'observe' => $hasErCol('observe'),
                'er_leave_status' => $hasEls,
                'ovst_service_time_fallback' => $hasOst,
                'referout' => $hasRefer,
                'lab_head' => $hasLab,
                'xray_head' => $hasXray,
                'xray_report' => $hasXrayReport,
                'stroke_ct' => $hasErCol('brain_imaging_start_datetime'),
                'stroke_needle' => $hasErCol('stroke_needle_datetime'),
                'stemi_ekg' => $hasErCol('ecg_performed_datetime'),
                'stemi_balloon' => $hasErCol('stemi_balloon_datetime'),
                'sepsis_abx' => $hasErCol('antibiotics_datetime'),
            ],
            'fallback_table' => 'ovst_service_time (OPD-ER)',
            'fallback_enabled' => (bool) ($filters['use_fallback'] ?? true),
        ];

        return [
            'rows' => $rows,
            'schema' => $schemaInfo,
        ];
    }

    /**
     * Pure computation entry point (no DB required) for unit tests and report generation.
     *
     * @param array<int, array<string, mixed>> $rawRows
     * @param array<string, mixed> $filters
     * @param array<string, mixed> $schemaInfo
     * @return array<string, mixed>
     */
    public function buildReport(
        array $rawRows,
        array $filters,
        array $schemaInfo = [],
        ?DateTimeImmutable $now = null
    ): array {
        $tz = new DateTimeZone($this->timezone);
        $now = $now ?? new DateTimeImmutable('now', $tz);
        $normFilters = $this->normalizeFilters($filters, $now);
        $erCfg = $this->getErConfig();
        $formula = $erCfg['formula_20_70_30'];
        $triageTarget = (int) ($erCfg['triage_target_minutes'] ?? 4);
        $observeTarget = (int) ($erCfg['observe_target_minutes'] ?? 240);
        $esiTargets = $erCfg['esi_targets'];
        $shiftDefs = $erCfg['shifts'];
        $useFallback = (bool) $normFilters['use_fallback'];

        $normalized = [];
        foreach ($rawRows as $row) {
            $item = $this->normalizeVisitRow((array) $row, $useFallback);
            if ($this->matchesFilters($item, $normFilters)) {
                $normalized[] = $item;
            }
        }

        $totalVisits = count($normalized);
        $patientKeys = [];
        $hasPatientBucket = false;
        foreach ($normalized as $v) {
            if ($v['_patient_key'] !== '') {
                $hasPatientBucket = true;
                $patientKeys[$v['_patient_key']] = true;
            }
        }
        $uniquePatients = $hasPatientBucket ? count($patientKeys) : $totalVisits;

        $triageVals = [];
        $doorVals = [];
        $treatVals = [];
        $dispVals = [];
        $docLeaveVals = [];
        $losVals = [];
        $observeLosVals = [];
        $labVals = [];
        $xrayVals = [];

        $arrivalRec = 0;
        $triageRec = 0;
        $doctorRec = 0;
        $decisionRec = 0;
        $leaveRec = 0;
        $esiRec = 0;
        $fallbackDoctorCount = 0;
        $fallbackLeaveCount = 0;
        $fallbackVisits = 0;
        $observeTotal = 0;
        $triageZeroPlaceholderCount = 0;
        $incompleteVisits = 0;
        $missingFieldDefs = self::missingFieldDefs();
        $missingFieldCounts = array_fill_keys(array_keys($missingFieldDefs), 0);

        $dispCounts = ['home' => 0, 'admit' => 0, 'refer' => 0, 'other' => 0];

        $esiBuckets = [];
        foreach ([1, 2, 3, 4, 5, 0] as $lvl) {
            $esiBuckets[$lvl] = [
                'visits' => 0,
                'wait' => [],
                'los' => [],
                'admit' => 0,
                'refer' => 0,
                'observe' => 0,
            ];
        }

        $shiftBuckets = [];
        foreach (['morning', 'afternoon', 'night'] as $sKey) {
            $shiftBuckets[$sKey] = [
                'visits' => 0,
                'urgent' => 0,
                'observe' => 0,
                'admit' => 0,
                'refer' => 0,
                'wait' => [],
                'los' => [],
            ];
        }

        $hourBuckets = [];
        for ($h = 0; $h < 24; $h++) {
            $hourBuckets[$h] = ['visits' => 0, 'urgent' => 0, 'wait' => [], 'los' => []];
        }
        $matrixBuckets = [];

        $ftVals = [
            'stroke_ct' => [],
            'stroke_needle' => [],
            'stemi_ekg' => [],
            'stemi_balloon' => [],
            'sepsis_door_abx' => [],
            'sepsis_rec_abx' => [],
        ];

        $losBandDefs = [
            ['key' => '0_30', 'label' => '≤ 30 น.', 'min' => 0, 'max' => 30, 'color' => '#16a34a'],
            ['key' => '31_60', 'label' => '31–60 น.', 'min' => 31, 'max' => 60, 'color' => '#22c55e'],
            ['key' => '61_90', 'label' => '61–90 น.', 'min' => 61, 'max' => 90, 'color' => '#0ea5e9'],
            ['key' => '91_120', 'label' => '91–120 น.', 'min' => 91, 'max' => 120, 'color' => '#2563eb'],
            ['key' => '121_180', 'label' => '121–180 น.', 'min' => 121, 'max' => 180, 'color' => '#f59e0b'],
            ['key' => '181_240', 'label' => '181–240 น.', 'min' => 181, 'max' => 240, 'color' => '#ea580c'],
            ['key' => 'over_240', 'label' => '> 240 น.', 'min' => 241, 'max' => null, 'color' => '#dc2626'],
        ];
        $losBandCounts = array_fill_keys(array_column($losBandDefs, 'key'), 0);

        foreach ($normalized as $v) {
            if (!empty($v['has_enter_er_time'])) {
                $arrivalRec++;
            }
            if (!empty($v['triage_zero_placeholder'])) {
                $triageZeroPlaceholderCount++;
            }
            if ($v['triage_min'] !== null) {
                $triageRec++;
                $triageVals[] = $v['triage_min'];
            }
            if (!empty($v['missing_fields'])) {
                $incompleteVisits++;
                foreach ($v['missing_fields'] as $mf) {
                    $mk = (string) ($mf['key'] ?? '');
                    if (isset($missingFieldCounts[$mk])) {
                        $missingFieldCounts[$mk]++;
                    }
                }
            }
            if ($v['doctor_ts'] !== null) {
                $doctorRec++;
            }
            if ($v['has_decision_timestamp']) {
                $decisionRec++;
            }
            if ($v['leave_ts'] !== null) {
                $leaveRec++;
            }
            if ($v['esi_level'] >= 1 && $v['esi_level'] <= 5) {
                $esiRec++;
            }
            if ($v['doctor_source'] === 'ovst_service_time') {
                $fallbackDoctorCount++;
            }
            if ($v['leave_source'] === 'ovst_service_time') {
                $fallbackLeaveCount++;
            }
            if ($v['used_fallback']) {
                $fallbackVisits++;
            }

            if ($v['door_to_doctor_min'] !== null) {
                $doorVals[] = $v['door_to_doctor_min'];
            }
            if ($v['treatment_min'] !== null) {
                $treatVals[] = $v['treatment_min'];
            }
            if ($v['disposition_min'] !== null) {
                $dispVals[] = $v['disposition_min'];
            }
            if ($v['doctor_to_leave_min'] !== null) {
                $docLeaveVals[] = $v['doctor_to_leave_min'];
            }
            if ($v['total_los_min'] !== null) {
                $losVals[] = $v['total_los_min'];
                $bandKey = $this->classifyLosBand($v['total_los_min']);
                $losBandCounts[$bandKey]++;
            }
            if ($v['is_observe']) {
                $observeTotal++;
                if ($v['total_los_min'] !== null) {
                    $observeLosVals[] = $v['total_los_min'];
                }
            }
            if ($v['lab_min'] !== null) {
                $labVals[] = $v['lab_min'];
            }
            if ($v['xray_min'] !== null) {
                $xrayVals[] = $v['xray_min'];
            }

            $dKey = $v['disposition_code'];
            if (isset($dispCounts[$dKey])) {
                $dispCounts[$dKey]++;
            } else {
                $dispCounts['other']++;
            }

            $lvl = $v['esi_level'];
            $esiBuckets[$lvl]['visits']++;
            if ($v['door_to_doctor_min'] !== null) {
                $esiBuckets[$lvl]['wait'][] = $v['door_to_doctor_min'];
            }
            if ($v['total_los_min'] !== null) {
                $esiBuckets[$lvl]['los'][] = $v['total_los_min'];
            }
            if ($dKey === 'admit') {
                $esiBuckets[$lvl]['admit']++;
            } elseif ($dKey === 'refer') {
                $esiBuckets[$lvl]['refer']++;
            }
            if ($v['is_observe']) {
                $esiBuckets[$lvl]['observe']++;
            }

            $sKey = $v['shift_key'];
            $shiftBuckets[$sKey]['visits']++;
            $isUrgent = ($lvl >= 1 && $lvl <= 3);
            if ($isUrgent) {
                $shiftBuckets[$sKey]['urgent']++;
            }
            if ($v['is_observe']) {
                $shiftBuckets[$sKey]['observe']++;
            }
            if ($dKey === 'admit') {
                $shiftBuckets[$sKey]['admit']++;
            } elseif ($dKey === 'refer') {
                $shiftBuckets[$sKey]['refer']++;
            }
            if ($v['door_to_doctor_min'] !== null) {
                $shiftBuckets[$sKey]['wait'][] = $v['door_to_doctor_min'];
            }
            if ($v['total_los_min'] !== null) {
                $shiftBuckets[$sKey]['los'][] = $v['total_los_min'];
            }

            $h = $v['arrival_hour'];
            if ($h !== null && $h >= 0 && $h <= 23) {
                $hourBuckets[$h]['visits']++;
                if ($isUrgent) {
                    $hourBuckets[$h]['urgent']++;
                }
                if ($v['door_to_doctor_min'] !== null) {
                    $hourBuckets[$h]['wait'][] = $v['door_to_doctor_min'];
                }
                if ($v['total_los_min'] !== null) {
                    $hourBuckets[$h]['los'][] = $v['total_los_min'];
                }

                $dateStr = $v['vstdate'];
                if (!isset($matrixBuckets[$dateStr])) {
                    $matrixBuckets[$dateStr] = [];
                    for ($ih = 0; $ih < 24; $ih++) {
                        $matrixBuckets[$dateStr][$ih] = ['count' => 0, 'urgent' => 0, 'wait' => [], 'los' => []];
                    }
                }
                $matrixBuckets[$dateStr][$h]['count']++;
                if ($isUrgent) {
                    $matrixBuckets[$dateStr][$h]['urgent']++;
                }
                if ($v['door_to_doctor_min'] !== null) {
                    $matrixBuckets[$dateStr][$h]['wait'][] = $v['door_to_doctor_min'];
                }
                if ($v['total_los_min'] !== null) {
                    $matrixBuckets[$dateStr][$h]['los'][] = $v['total_los_min'];
                }
            }

            foreach (array_keys($ftVals) as $ftKey) {
                if ($v['fast_track'][$ftKey] !== null) {
                    $ftVals[$ftKey][] = $v['fast_track'][$ftKey];
                }
            }
        }

        $triageStat = $this->buildTargetStats($triageVals, $totalVisits, $triageTarget, 'lte');
        $doorStat = $this->buildTargetStats($doorVals, $totalVisits, (int) $formula['door_to_doctor'], 'lte');
        $doorStat['fallback_count'] = $fallbackDoctorCount;
        $treatStat = $this->buildTargetStats($treatVals, $totalVisits, (int) $formula['treatment'], 'lte');
        $dispStat = $this->buildTargetStats($dispVals, $totalVisits, (int) $formula['disposition'], 'lte');
        $docLeaveStat = $this->buildTargetStats($docLeaveVals, $totalVisits, (int) $formula['treatment'] + (int) $formula['disposition'], 'lte');
        $losStat = $this->buildTargetStats($losVals, $totalVisits, (int) $formula['total_los'], 'lte');
        $losStat['fallback_count'] = $fallbackLeaveCount;
        $observeStat = $this->buildTargetStats($observeLosVals, $observeTotal, $observeTarget, 'lte');
        $observeStat['total_count'] = $observeTotal;

        $labSummary = $this->summarizeNullable($labVals);
        $xraySummary = $this->summarizeNullable($xrayVals);

        $missingSummaryFields = [];
        foreach ($missingFieldDefs as $mk => $mLabel) {
            $missingSummaryFields[] = [
                'key' => $mk,
                'label' => $mLabel,
                'count' => $missingFieldCounts[$mk],
                'pct' => $totalVisits > 0 ? round(($missingFieldCounts[$mk] / $totalVisits) * 100, 1) : null,
            ];
        }
        $completeVisits = max(0, $totalVisits - $incompleteVisits);
        $completePct = $totalVisits > 0 ? round(($completeVisits / $totalVisits) * 100, 1) : null;

        $compFields = [
            $this->completenessRow('arrival_at', 'เวลาเข้า ER (er_regist)', $arrivalRec, $totalVisits, 0),
            $this->completenessRow('triage', 'เวลาคัดแยก Triage', $triageRec, $totalVisits, 0),
            $this->completenessRow('doctor_at', 'เวลาพบแพทย์', $doctorRec, $totalVisits, $fallbackDoctorCount),
            $this->completenessRow('decision_at', 'เวลาตัดสินใจจำหน่าย', $decisionRec, $totalVisits, 0),
            $this->completenessRow('leave_at', 'เวลาออกจาก ER', $leaveRec, $totalVisits, $fallbackLeaveCount),
            $this->completenessRow('esi', 'ระดับความเร่งด่วน ESI', $esiRec, $totalVisits, 0),
        ];
        $overallComp = $totalVisits > 0
            ? round(array_sum(array_map(static fn (array $r): float => (float) ($r['pct'] ?? 0.0), $compFields)) / count($compFields), 1)
            : null;

        $losTotalWithVal = count($losVals);
        $losBands = [];
        foreach ($losBandDefs as $def) {
            $cnt = $losBandCounts[$def['key']];
            $losBands[] = [
                'key' => $def['key'],
                'label' => $def['label'],
                'min' => $def['min'],
                'max' => $def['max'],
                'count' => $cnt,
                'pct' => $losTotalWithVal > 0 ? round(($cnt / $losTotalWithVal) * 100, 1) : null,
                'color' => $def['color'],
            ];
        }

        $esiBreakdown = [];
        foreach ([1, 2, 3, 4, 5, 0] as $lvl) {
            $b = $esiBuckets[$lvl];
            $meta = $lvl > 0 ? ($esiTargets[$lvl] ?? null) : null;
            $targetMin = $meta !== null ? (int) $meta['wait_min'] : null;
            $legacyMin = $meta !== null ? (int) $meta['legacy_wait_min'] : null;
            $wCount = count($b['wait']);
            $wPass = 0;
            $wLegacyPass = 0;
            if ($targetMin !== null) {
                foreach ($b['wait'] as $wv) {
                    if ($wv <= $targetMin) {
                        $wPass++;
                    }
                    if ($legacyMin !== null && $wv <= $legacyMin) {
                        $wLegacyPass++;
                    }
                }
            }
            $wStat = $this->summarizeNullable($b['wait']);
            $lStat = $this->summarizeNullable($b['los']);
            $lCount = count($b['los']);
            $lPass120 = count(array_filter($b['los'], static fn (float $x): bool => $x <= (float) $formula['total_los']));
            $wPassPct = ($targetMin !== null && $wCount > 0) ? round(($wPass / $wCount) * 100, 1) : null;
            $note = '';
            if ($lvl === 3) {
                $note = 'เกณฑ์ใหม่ ER อุ่นใจ <= 20 น. (เดิม MOPH ED Triage <= 30 น.)';
            } elseif ($lvl === 1) {
                $note = 'รักษาทันที 0 น. (เดิม <= 4 น.)';
            } elseif ($lvl === 0) {
                $note = 'ไม่พบรหัสระดับความเร่งด่วนใน er_emergency_type';
            }

            $esiBreakdown[] = [
                'esi_level' => $lvl,
                'label' => $meta !== null ? (string) $meta['label'] : 'ไม่ระบุระดับความเร่งด่วน',
                'short_label' => $meta !== null ? (string) $meta['short_label'] : 'ไม่ระบุ',
                'color' => $meta !== null ? (string) $meta['color'] : '#94a3b8',
                'visit_count' => $b['visits'],
                'share_pct' => $totalVisits > 0 ? round(($b['visits'] / $totalVisits) * 100, 1) : null,
                'wait_target_min' => $targetMin,
                'legacy_wait_target_min' => $legacyMin,
                'wait_count' => $wCount,
                'wait_pass_count' => $wPass,
                'wait_missing_count' => max(0, $b['visits'] - $wCount),
                'wait_pass_pct' => $wPassPct,
                'wait_avg_min' => $wStat['avg'],
                'wait_median_min' => $wStat['median'],
                'wait_p90_min' => $wStat['p90'],
                'legacy_wait_pass_pct' => ($legacyMin !== null && $wCount > 0) ? round(($wLegacyPass / $wCount) * 100, 1) : null,
                'los_count' => $lCount,
                'los_pass_120_count' => $lPass120,
                'los_missing_count' => max(0, $b['visits'] - $lCount),
                'los_pass_120_pct' => $lCount > 0 ? round(($lPass120 / $lCount) * 100, 1) : null,
                'los_avg_min' => $lStat['avg'],
                'los_median_min' => $lStat['median'],
                'los_p90_min' => $lStat['p90'],
                'admit_count' => $b['admit'],
                'refer_count' => $b['refer'],
                'observe_count' => $b['observe'],
                'severity' => $this->passSeverity($wPassPct, $wCount),
                'note' => $note,
            ];
        }

        $fastTrack = $this->buildFastTrack($ftVals, $erCfg['fast_track_targets'], $schemaInfo);

        $shiftsOut = [];
        foreach (['morning', 'afternoon', 'night'] as $sKey) {
            $b = $shiftBuckets[$sKey];
            $def = $shiftDefs[$sKey];
            $wStat = $this->summarizeNullable($b['wait']);
            $lStat = $this->summarizeNullable($b['los']);
            $wPass20 = count(array_filter($b['wait'], static fn (float $x): bool => $x <= (float) $formula['door_to_doctor']));
            $lPass120 = count(array_filter($b['los'], static fn (float $x): bool => $x <= (float) $formula['total_los']));
            $lPassPct = count($b['los']) > 0 ? round(($lPass120 / count($b['los'])) * 100, 1) : null;
            $shiftsOut[] = [
                'key' => $sKey,
                'label' => (string) $def['label'],
                'hours' => (string) $def['hours'],
                'visit_count' => $b['visits'],
                'share_pct' => $totalVisits > 0 ? round(($b['visits'] / $totalVisits) * 100, 1) : null,
                'urgent_1_3_count' => $b['urgent'],
                'observe_count' => $b['observe'],
                'admit_count' => $b['admit'],
                'refer_count' => $b['refer'],
                'wait_avg_min' => $wStat['avg'],
                'wait_median_min' => $wStat['median'],
                'wait_p90_min' => $wStat['p90'],
                'wait_pass_20_pct' => count($b['wait']) > 0 ? round(($wPass20 / count($b['wait'])) * 100, 1) : null,
                'los_avg_min' => $lStat['avg'],
                'los_median_min' => $lStat['median'],
                'los_p90_min' => $lStat['p90'],
                'los_pass_120_pct' => $lPassPct,
                'severity' => $this->passSeverity($lPassPct, count($b['los'])),
            ];
        }

        $hoursOut = [];
        $peakHour = ['hour' => null, 'label' => '-', 'visit_count' => 0];
        for ($h = 0; $h < 24; $h++) {
            $hb = $hourBuckets[$h];
            $wStat = $this->summarizeNullable($hb['wait']);
            $lStat = $this->summarizeNullable($hb['los']);
            $lPass = count(array_filter($hb['los'], static fn (float $x): bool => $x <= (float) $formula['total_los']));
            $label = str_pad((string) $h, 2, '0', STR_PAD_LEFT) . ':00';
            if ($hb['visits'] > $peakHour['visit_count']) {
                $peakHour = ['hour' => $h, 'label' => $label, 'visit_count' => $hb['visits']];
            }
            $hoursOut[] = [
                'hour' => $h,
                'label' => $label,
                'visit_count' => $hb['visits'],
                'urgent_1_3_count' => $hb['urgent'],
                'wait_avg_min' => $wStat['avg'],
                'los_avg_min' => $lStat['avg'],
                'los_pass_120_pct' => count($hb['los']) > 0 ? round(($lPass / count($hb['los'])) * 100, 1) : null,
            ];
        }

        ksort($matrixBuckets);
        $matrixOut = [];
        foreach ($matrixBuckets as $isoDate => $cells) {
            $dayTotal = 0;
            $cellsOut = [];
            for ($ih = 0; $ih < 24; $ih++) {
                $cb = $cells[$ih];
                $dayTotal += $cb['count'];
                $wStat = $this->summarizeNullable($cb['wait']);
                $lStat = $this->summarizeNullable($cb['los']);
                $cellsOut[] = [
                    'hour' => $ih,
                    'count' => $cb['count'],
                    'urgent_1_3_count' => $cb['urgent'],
                    'wait_avg_min' => $wStat['avg'],
                    'los_avg_min' => $lStat['avg'],
                ];
            }
            $matrixOut[] = [
                'date' => $isoDate,
                'label' => $this->formatThaiDate($isoDate),
                'day_label' => $this->thaiWeekdayShort($isoDate),
                'total_visits' => $dayTotal,
                'cells' => $cellsOut,
            ];
        }

        $kpi = [
            'total_visits' => $totalVisits,
            'unique_patients' => $uniquePatients,
            'triage_4m' => $triageStat,
            'door_to_doctor' => $doorStat,
            'treatment' => $treatStat,
            'disposition' => $dispStat,
            'doctor_to_leave' => $docLeaveStat,
            'total_los' => $losStat,
            'observe' => $observeStat,
            'dispositions' => [
                'home_count' => $dispCounts['home'],
                'home_pct' => $totalVisits > 0 ? round(($dispCounts['home'] / $totalVisits) * 100, 1) : null,
                'admit_count' => $dispCounts['admit'],
                'admit_pct' => $totalVisits > 0 ? round(($dispCounts['admit'] / $totalVisits) * 100, 1) : null,
                'refer_count' => $dispCounts['refer'],
                'refer_pct' => $totalVisits > 0 ? round(($dispCounts['refer'] / $totalVisits) * 100, 1) : null,
                'other_count' => $dispCounts['other'],
                'other_pct' => $totalVisits > 0 ? round(($dispCounts['other'] / $totalVisits) * 100, 1) : null,
            ],
            'lab' => [
                'count' => count($labVals),
                'avg_min' => $labSummary['avg'],
                'median_min' => $labSummary['median'],
                'p90_min' => $labSummary['p90'],
            ],
            'xray' => [
                'count' => count($xrayVals),
                'avg_min' => $xraySummary['avg'],
                'median_min' => $xraySummary['median'],
                'p90_min' => $xraySummary['p90'],
            ],
            'data_completeness' => [
                'overall_pct' => $overallComp,
                'fallback_visits' => $fallbackVisits,
                'fallback_doctor_count' => $fallbackDoctorCount,
                'fallback_leave_count' => $fallbackLeaveCount,
                'triage_zero_placeholder_count' => $triageZeroPlaceholderCount,
                'incomplete_visits' => $incompleteVisits,
                'complete_visits' => $completeVisits,
                'complete_pct' => $completePct,
                'missing_fields' => $missingSummaryFields,
                'fields' => $compFields,
            ],
        ];

        $goal207030 = [
            'target_total_min' => (int) $formula['total_los'],
            'observe_target_min' => $observeTarget,
            'segments' => [
                array_merge([
                    'key' => 'door_to_doctor',
                    'label' => 'เข้าประตู → พบแพทย์',
                    'color' => '#2563eb',
                ], $doorStat),
                array_merge([
                    'key' => 'treatment',
                    'label' => 'ตรวจรักษา / รอผลตรวจ',
                    'color' => '#0f766e',
                ], $treatStat),
                array_merge([
                    'key' => 'disposition',
                    'label' => 'ตัดสินใจ / จำหน่าย',
                    'color' => '#d97706',
                ], $dispStat),
                array_merge([
                    'key' => 'total_los',
                    'label' => 'รวมอยู่ใน ER ทั้งหมด',
                    'color' => '#0f2a5f',
                ], $losStat),
            ],
            'los_bands' => $losBands,
            'summary_pins' => [
                'avg_min' => $losStat['avg_min'],
                'median_min' => $losStat['median_min'],
                'p90_min' => $losStat['p90_min'],
            ],
        ];

        $mindmap = $this->buildMindmap(
            $totalVisits,
            $triageStat,
            $doorStat,
            $treatStat,
            $dispStat,
            $labVals,
            $xrayVals,
            $dispCounts,
            $observeStat,
            $triageTarget,
            $formula,
            $observeTarget
        );

        $ruleInsights = $this->buildRuleInsights($kpi, $esiBreakdown, $fastTrack, $shiftsOut, $peakHour);

        $resolvedSchema = array_merge([
            'source' => 'synthetic',
            'er_regist_columns' => [],
            'available_optional_fields' => [],
            'fallback_table' => 'ovst_service_time (OPD-ER)',
            'fallback_enabled' => $useFallback,
        ], $schemaInfo);
        $resolvedSchema['fallback_enabled'] = $useFallback;

        return [
            'ok' => true,
            'updated_at' => $now->format('d/m/Y H:i:s'),
            'filters' => $normFilters,
            'schema' => $resolvedSchema,
            'criteria' => [
                'triage_target_minutes' => $triageTarget,
                'formula_20_70_30' => $formula,
                'observe_target_minutes' => $observeTarget,
                'esi_targets' => $esiTargets,
                'fast_track_targets' => $erCfg['fast_track_targets'],
                'shifts' => $shiftDefs,
            ],
            'kpi' => $kpi,
            'goal_20_70_30' => $goal207030,
            'esi_breakdown' => $esiBreakdown,
            'fast_track' => $fastTrack,
            'shifts' => $shiftsOut,
            'hourly_heatmap' => [
                'hours' => $hoursOut,
                'matrix' => $matrixOut,
                'peak_hour' => $peakHour,
            ],
            'mindmap' => $mindmap,
            'rule_insights' => $ruleInsights,
            'sources' => array_values($erCfg['sources'] ?? []),
        ];
    }

    /**
     * Pure visit drill-down pagination builder (PDPA zero-PII).
     *
     * @param array<int, array<string, mixed>> $rawRows
     * @param array<string, mixed> $filters
     * @param array<string, mixed> $options
     * @return array<string, mixed>
     */
    public function buildVisitsPage(
        array $rawRows,
        array $filters,
        array $options = [],
        ?DateTimeImmutable $now = null
    ): array {
        $tz = new DateTimeZone($this->timezone);
        $now = $now ?? new DateTimeImmutable('now', $tz);
        $normFilters = $this->normalizeFilters($filters, $now);
        $useFallback = (bool) $normFilters['use_fallback'];

        $page = max(1, min(500, (int) ($options['page'] ?? 1)));
        $perPage = max(10, min(100, (int) ($options['per_page'] ?? 25)));
        $over120Only = $this->toBool($options['over_120'] ?? false);
        $missingOnly = $this->toBool($options['missing_only'] ?? false);
        $missingFieldDefs = self::missingFieldDefs();
        $missingField = strtolower(trim((string) ($options['missing_field'] ?? 'all')));
        if ($missingField !== 'all' && !isset($missingFieldDefs[$missingField])) {
            $missingField = 'all';
        }
        $minWait = isset($options['min_wait']) && $options['min_wait'] !== ''
            ? max(0, (float) $options['min_wait'])
            : null;
        $sort = strtolower(trim((string) ($options['sort'] ?? 'total_desc')));
        if (!in_array($sort, ['total_desc', 'doctor_wait_desc', 'arrival_desc', 'arrival_asc', 'missing_desc'], true)) {
            $sort = 'total_desc';
        }

        $rawSearch = trim((string) ($options['search'] ?? $options['q'] ?? ''));
        $search = str_replace(['\\', '%', '_', '*'], '', $rawSearch);
        if (mb_strlen($search) > 40) {
            $search = mb_substr($search, 0, 40);
        }
        $searchLower = mb_strtolower($search);

        $scopeTotal = 0;
        $scopeIncomplete = 0;
        $missingCounts = array_fill_keys(array_keys($missingFieldDefs), 0);

        $filtered = [];
        foreach ($rawRows as $row) {
            $item = $this->normalizeVisitRow((array) $row, $useFallback);
            if (!$this->matchesFilters($item, $normFilters)) {
                continue;
            }
            $scopeTotal++;
            $itemMissing = $item['missing_fields'] ?? [];
            if (!empty($itemMissing)) {
                $scopeIncomplete++;
                foreach ($itemMissing as $mf) {
                    $mk = (string) ($mf['key'] ?? '');
                    if (isset($missingCounts[$mk])) {
                        $missingCounts[$mk]++;
                    }
                }
            }
            if ($over120Only && ($item['total_los_min'] === null || $item['total_los_min'] <= 120.0)) {
                continue;
            }
            if ($missingOnly && empty($itemMissing)) {
                continue;
            }
            if ($missingField !== 'all') {
                $hasKey = false;
                foreach ($itemMissing as $mf) {
                    if (($mf['key'] ?? '') === $missingField) {
                        $hasKey = true;
                        break;
                    }
                }
                if (!$hasKey) {
                    continue;
                }
            }
            if ($minWait !== null && ($item['door_to_doctor_min'] === null || $item['door_to_doctor_min'] < $minWait)) {
                continue;
            }
            if ($searchLower !== '') {
                $missingLabels = implode(' ', array_column($itemMissing, 'label'));
                $haystack = mb_strtolower(
                    $item['visit_ref'] . ' ' . $item['queue_no'] . ' ' . $item['_search_tail'] . ' ' . $item['esi_label'] . ' ' . $missingLabels
                );
                if (mb_strpos($haystack, $searchLower) === false) {
                    continue;
                }
            }
            $filtered[] = $item;
        }

        usort($filtered, static function (array $a, array $b) use ($sort): int {
            switch ($sort) {
                case 'missing_desc':
                    $cmp = count($b['missing_fields'] ?? []) <=> count($a['missing_fields'] ?? []);
                    return $cmp !== 0 ? $cmp : (($b['arrival_ts'] ?? 0) <=> ($a['arrival_ts'] ?? 0));
                case 'doctor_wait_desc':
                    return ($b['door_to_doctor_min'] ?? -1.0) <=> ($a['door_to_doctor_min'] ?? -1.0);
                case 'arrival_asc':
                    return ($a['arrival_ts'] ?? PHP_INT_MAX) <=> ($b['arrival_ts'] ?? PHP_INT_MAX);
                case 'arrival_desc':
                    return ($b['arrival_ts'] ?? 0) <=> ($a['arrival_ts'] ?? 0);
                case 'total_desc':
                default:
                    return ($b['total_los_min'] ?? -1.0) <=> ($a['total_los_min'] ?? -1.0);
            }
        });

        $total = count($filtered);
        $totalPages = $total > 0 ? min(500, (int) ceil($total / $perPage)) : 1;
        if ($page > $totalPages) {
            $page = $totalPages;
        }
        $offset = ($page - 1) * $perPage;
        $slice = array_slice($filtered, $offset, $perPage);

        $rowsOut = [];
        foreach ($slice as $v) {
            $timeline = $this->buildVisitTimeline($v);
            $token = $this->issueVisitToken($v['_sig'], $v['vstdate'], $timeline);

            $rowsOut[] = [
                'visit_token' => $token,
                'visit_ref' => $v['visit_ref'],
                'queue_no' => $v['queue_no'],
                'vstdate' => $v['vstdate'],
                'vstdate_th' => $this->formatThaiDate($v['vstdate']),
                'arrival_time' => $v['arrival_ts'] !== null ? $this->formatTime($v['arrival_ts']) : null,
                'leave_time' => $v['leave_ts'] !== null ? $this->formatTime($v['leave_ts']) : null,
                'esi_level' => $v['esi_level'],
                'esi_label' => $v['esi_label'],
                'esi_short_label' => $v['esi_short_label'],
                'esi_color' => $v['esi_color'],
                'shift_key' => $v['shift_key'],
                'shift_label' => $v['shift_label'],
                'disposition_code' => $v['disposition_code'],
                'disposition_label' => $v['disposition_label'],
                'is_observe' => $v['is_observe'],
                'triage_min' => $v['triage_min'],
                'door_to_doctor_min' => $v['door_to_doctor_min'],
                'treatment_min' => $v['treatment_min'],
                'disposition_min' => $v['disposition_min'],
                'total_los_min' => $v['total_los_min'],
                'target_wait_min' => $v['target_wait_min'],
                'pass_triage_4' => $v['pass_triage_4'],
                'pass_esi_wait' => $v['pass_esi_wait'],
                'pass_120' => $v['pass_120'],
                'time_source' => $v['used_fallback'] ? 'fallback' : 'er_regist',
                'time_source_label' => $v['used_fallback'] ? 'fallback: ovst_service_time' : 'er_regist',
                'doctor_source' => $v['doctor_source'],
                'leave_source' => $v['leave_source'],
                'missing_fields' => $v['missing_fields'],
                'missing_count' => count($v['missing_fields']),
                'triage_zero_placeholder' => $v['triage_zero_placeholder'],
            ];
        }

        $missingSummaryFields = [];
        foreach ($missingFieldDefs as $mk => $mLabel) {
            $missingSummaryFields[] = [
                'key' => $mk,
                'label' => $mLabel,
                'count' => $missingCounts[$mk],
                'pct' => $scopeTotal > 0 ? round(($missingCounts[$mk] / $scopeTotal) * 100, 1) : null,
            ];
        }

        return [
            'ok' => true,
            'pagination' => [
                'page' => $page,
                'per_page' => $perPage,
                'total' => $total,
                'total_pages' => $totalPages,
            ],
            'missing_summary' => [
                'scope_total' => $scopeTotal,
                'incomplete_visits' => $scopeIncomplete,
                'complete_visits' => max(0, $scopeTotal - $scopeIncomplete),
                'complete_pct' => $scopeTotal > 0 ? round((max(0, $scopeTotal - $scopeIncomplete) / $scopeTotal) * 100, 1) : null,
                'fields' => $missingSummaryFields,
            ],
            'rows' => $rowsOut,
        ];
    }

    /**
     * Pure timeline payload builder from a normalized visit array (PDPA zero-PII).
     *
     * @param array<string, mixed> $v
     * @return array<string, mixed>
     */
    public function buildVisitTimeline(array $v): array
    {
        $erCfg = $this->getErConfig();
        $formula = $erCfg['formula_20_70_30'];
        $triageTarget = (int) ($erCfg['triage_target_minutes'] ?? 4);
        $ftTargets = $erCfg['fast_track_targets'];

        $steps = [
            [
                'key' => 'arrival',
                'label' => 'เข้าประตูห้องฉุกเฉิน (Arrival)',
                'datetime' => $v['arrival_ts'] !== null ? $this->formatDateTime($v['arrival_ts']) : null,
                'time' => $v['arrival_ts'] !== null ? $this->formatTime($v['arrival_ts']) : null,
                'duration_min' => null,
                'target_min' => null,
                'pass' => null,
                'source' => $v['arrival_source'],
                'is_fallback' => false,
            ],
            [
                'key' => 'triage',
                'label' => 'คัดแยกความเร่งด่วน (Triage)',
                'datetime' => $v['triage_ts'] !== null ? $this->formatDateTime($v['triage_ts']) : null,
                'time' => $v['triage_ts'] !== null ? $this->formatTime($v['triage_ts']) : null,
                'duration_min' => $v['triage_min'],
                'target_min' => $triageTarget,
                'pass' => $v['pass_triage_4'],
                'source' => $v['triage_source'],
                'is_fallback' => false,
            ],
            [
                'key' => 'doctor',
                'label' => 'พบแพทย์ (Door-to-Doctor)',
                'datetime' => $v['doctor_ts'] !== null ? $this->formatDateTime($v['doctor_ts']) : null,
                'time' => $v['doctor_ts'] !== null ? $this->formatTime($v['doctor_ts']) : null,
                'duration_min' => $v['door_to_doctor_min'],
                'target_min' => $v['target_wait_min'] ?? (int) $formula['door_to_doctor'],
                'pass' => $v['pass_esi_wait'],
                'source' => $v['doctor_source'],
                'is_fallback' => $v['doctor_source'] === 'ovst_service_time',
            ],
            [
                'key' => 'treatment',
                'label' => 'ตรวจรักษา / รอผลตรวจ (Treatment)',
                'datetime' => $v['decision_ts'] !== null ? $this->formatDateTime($v['decision_ts']) : null,
                'time' => $v['decision_ts'] !== null ? $this->formatTime($v['decision_ts']) : null,
                'duration_min' => $v['treatment_min'],
                'target_min' => (int) $formula['treatment'],
                'pass' => $v['treatment_min'] !== null ? ($v['treatment_min'] <= (float) $formula['treatment']) : null,
                'source' => $v['decision_source'],
                'is_fallback' => false,
            ],
            [
                'key' => 'disposition',
                'label' => 'ตัดสินใจ / จำหน่ายออกจาก ER (Disposition)',
                'datetime' => $v['leave_ts'] !== null ? $this->formatDateTime($v['leave_ts']) : null,
                'time' => $v['leave_ts'] !== null ? $this->formatTime($v['leave_ts']) : null,
                'duration_min' => $v['disposition_min'],
                'target_min' => (int) $formula['disposition'],
                'pass' => $v['disposition_min'] !== null ? ($v['disposition_min'] <= (float) $formula['disposition']) : null,
                'source' => $v['leave_source'],
                'is_fallback' => $v['leave_source'] === 'ovst_service_time',
            ],
        ];

        $fastTrack = [
            [
                'key' => 'stroke_ct',
                'label' => 'Stroke: Door-to-CT',
                'duration_min' => $v['fast_track']['stroke_ct'],
                'target_min' => (int) ($ftTargets['stroke_ct'] ?? 25),
                'pass' => $v['fast_track']['stroke_ct'] !== null ? ($v['fast_track']['stroke_ct'] <= (float) ($ftTargets['stroke_ct'] ?? 25)) : null,
            ],
            [
                'key' => 'stroke_needle',
                'label' => 'Stroke: Door-to-Needle',
                'duration_min' => $v['fast_track']['stroke_needle'],
                'target_min' => (int) ($ftTargets['stroke_needle'] ?? 60),
                'pass' => $v['fast_track']['stroke_needle'] !== null ? ($v['fast_track']['stroke_needle'] < (float) ($ftTargets['stroke_needle'] ?? 60)) : null,
            ],
            [
                'key' => 'stemi_ekg',
                'label' => 'STEMI: Door-to-EKG',
                'duration_min' => $v['fast_track']['stemi_ekg'],
                'target_min' => (int) ($ftTargets['stemi_ekg'] ?? 10),
                'pass' => $v['fast_track']['stemi_ekg'] !== null ? ($v['fast_track']['stemi_ekg'] <= (float) ($ftTargets['stemi_ekg'] ?? 10)) : null,
            ],
            [
                'key' => 'stemi_balloon',
                'label' => 'STEMI: Door-to-Balloon',
                'duration_min' => $v['fast_track']['stemi_balloon'],
                'target_min' => (int) ($ftTargets['stemi_balloon'] ?? 90),
                'pass' => $v['fast_track']['stemi_balloon'] !== null ? ($v['fast_track']['stemi_balloon'] < (float) ($ftTargets['stemi_balloon'] ?? 90)) : null,
            ],
            [
                'key' => 'sepsis_door_abx',
                'label' => 'Sepsis: Door-to-Abx',
                'duration_min' => $v['fast_track']['sepsis_door_abx'],
                'target_min' => (int) ($ftTargets['sepsis_abx'] ?? 60),
                'pass' => $v['fast_track']['sepsis_door_abx'] !== null ? ($v['fast_track']['sepsis_door_abx'] <= (float) ($ftTargets['sepsis_abx'] ?? 60)) : null,
            ],
            [
                'key' => 'sepsis_rec_abx',
                'label' => 'Sepsis: Recognition-to-Abx',
                'duration_min' => $v['fast_track']['sepsis_rec_abx'],
                'target_min' => (int) ($ftTargets['sepsis_abx'] ?? 60),
                'pass' => $v['fast_track']['sepsis_rec_abx'] !== null ? ($v['fast_track']['sepsis_rec_abx'] <= (float) ($ftTargets['sepsis_abx'] ?? 60)) : null,
            ],
        ];

        return [
            'ok' => true,
            'visit_ref' => $v['visit_ref'],
            'queue_no' => $v['queue_no'],
            'vstdate' => $v['vstdate'],
            'esi_level' => $v['esi_level'],
            'esi_label' => $v['esi_label'],
            'esi_color' => $v['esi_color'],
            'shift_label' => $v['shift_label'],
            'disposition_label' => $v['disposition_label'],
            'is_observe' => $v['is_observe'],
            'total_los_min' => $v['total_los_min'],
            'pass_120' => $v['pass_120'],
            'pass_triage_4' => $v['pass_triage_4'],
            'pass_esi_wait' => $v['pass_esi_wait'],
            'target_wait_min' => $v['target_wait_min'],
            'steps' => $steps,
            'fast_track' => $fastTrack,
            'missing_fields' => $v['missing_fields'] ?? [],
            'missing_count' => count($v['missing_fields'] ?? []),
            'triage_zero_placeholder' => (bool) ($v['triage_zero_placeholder'] ?? false),
        ];
    }

    /**
     * Normalize a single HOSxP ER row into structured timestamps, durations, and source tags.
     *
     * @param array<string, mixed> $row
     * @return array<string, mixed>
     */
    public function normalizeVisitRow(array $row, bool $useFallback = true): array
    {
        $erCfg = $this->getErConfig();
        $esiTargets = $erCfg['esi_targets'];
        $shiftDefs = $erCfg['shifts'];
        $triageTarget = (int) ($erCfg['triage_target_minutes'] ?? 4);
        $losTarget = (int) ($erCfg['formula_20_70_30']['total_los'] ?? 120);

        $rawVn = trim((string) ($row['vn'] ?? ''));
        $queueNo = trim((string) ($row['oqueue'] ?? ''));
        if ($queueNo === '') {
            $queueNo = '-';
        }
        $vstdate = $this->safeDate($row['vstdate'] ?? null, '');
        if ($vstdate === '' && !empty($row['enter_er_time'])) {
            $vstdate = $this->safeDate(substr(trim((string) $row['enter_er_time']), 0, 10), '');
        }

        // Arrival timestamp: er_regist.enter_er_time else ovst.vstdate + vsttime
        $enterErTs = $this->resolveDateTime($row['enter_er_time'] ?? null, $vstdate);
        $arrivalTs = $enterErTs;
        $arrivalSource = $enterErTs !== null ? 'er_regist' : null;
        if ($arrivalTs === null) {
            $arrivalTs = $this->resolveDateTime($row['vsttime'] ?? null, $vstdate);
            if ($arrivalTs !== null) {
                $arrivalSource = 'ovst';
            }
        }

        // Triage timestamp & duration
        // HOSxP XE v4 writes time_to_triage_second = 0 as a placeholder when triage_datetime is NULL.
        // Never treat placeholder 0s as a valid 0-minute triage passing <= 4m.
        $triageTs = $this->resolveDateTime($row['triage_datetime'] ?? null, $vstdate, $arrivalTs);
        $triageMin = null;
        $triageSource = null;
        $triageZeroPlaceholder = false;
        $hasRawTriageSec = isset($row['time_to_triage_second']) && $row['time_to_triage_second'] !== null && $row['time_to_triage_second'] !== '';
        if ($hasRawTriageSec) {
            $rawTriageSec = (float) $row['time_to_triage_second'];
            if ($rawTriageSec <= 0.0 && $triageTs === null) {
                $triageZeroPlaceholder = true;
            } else {
                $mins = $rawTriageSec / 60.0;
                if ($mins >= 0.0 && $mins <= (float) $this->maxTriageMinutes) {
                    $triageMin = round($mins, 2);
                    $triageSource = 'er_regist.time_to_triage_second';
                }
            }
        }
        if ($triageMin === null && $triageTs !== null && $arrivalTs !== null) {
            $mins = ($triageTs - $arrivalTs) / 60.0;
            if ($mins >= 0.0 && $mins <= (float) $this->maxTriageMinutes) {
                $triageMin = round($mins, 2);
                $triageSource = 'er_regist.triage_datetime';
            }
        }

        // Raw doctor timestamp (for strict missing-field tracking independent of fallback toggle)
        $rawDoctorErTs = $this->resolveDateTime($row['doctor_tx_time'] ?? null, $vstdate, $arrivalTs);
        // Doctor seen timestamp: er_regist.doctor_tx_time else fallback ovst_service_time (OPD-ER)
        $doctorTs = $rawDoctorErTs;
        $doctorSource = $doctorTs !== null ? 'er_regist' : null;
        if ($doctorTs === null && $useFallback) {
            $doctorTs = $this->resolveDateTime($row['ost_er_begin_dt'] ?? null, $vstdate, $arrivalTs);
            if ($doctorTs !== null) {
                $doctorSource = 'ovst_service_time';
            }
        }

        // Disposition decision & leave timestamps
        $explicitDecisionTs = $this->resolveDateTime($row['disposition_decision_datetime'] ?? null, $vstdate, $doctorTs ?? $arrivalTs);
        $finishTs = $this->resolveDateTime($row['finish_time'] ?? null, $vstdate, $doctorTs ?? $arrivalTs);
        $leaveErTs = $this->resolveDateTime($row['leave_datetime'] ?? null, $vstdate, $explicitDecisionTs ?? $finishTs ?? $doctorTs ?? $arrivalTs);

        $decisionTs = $explicitDecisionTs;
        $decisionSource = $explicitDecisionTs !== null ? 'er_regist.disposition_decision_datetime' : null;
        if ($decisionTs === null && $finishTs !== null) {
            $decisionTs = $finishTs;
            $decisionSource = 'er_regist.finish_time';
        }

        $leaveTs = $leaveErTs;
        $leaveSource = $leaveErTs !== null ? 'er_regist.leave_datetime' : null;
        if ($leaveTs === null && $finishTs !== null) {
            $leaveTs = $finishTs;
            $leaveSource = 'er_regist.finish_time';
        }
        if ($leaveTs === null && $useFallback) {
            $ostEndTs = $this->resolveDateTime($row['ost_er_end_dt'] ?? null, $vstdate, $doctorTs ?? $arrivalTs);
            if ($ostEndTs !== null) {
                $leaveTs = $ostEndTs;
                $leaveSource = 'ovst_service_time';
            }
        }

        $doorToDoctorMin = $this->diffValidMinutes($arrivalTs, $doctorTs, $this->maxSegmentMinutes);
        $treatmentMin = $this->diffValidMinutes($doctorTs, $decisionTs, $this->maxSegmentMinutes);
        $doctorToLeaveMin = $this->diffValidMinutes($doctorTs, $leaveTs, $this->maxSegmentMinutes);
        $totalLosMin = $this->diffValidMinutes($arrivalTs, $leaveTs, $this->maxSegmentMinutes);

        // Avoid inventing a fake 0 disposition duration when decision_at fell back to finish_time and no separate leave exists
        $hasDistinctDispositionPair = ($explicitDecisionTs !== null && $leaveTs !== null)
            || ($finishTs !== null && $leaveTs !== null && $leaveSource !== 'er_regist.finish_time');
        $dispositionMin = $hasDistinctDispositionPair
            ? $this->diffValidMinutes($decisionTs, $leaveTs, $this->maxSegmentMinutes)
            : null;

        // ESI normalization
        $esiLevel = $this->normalizeEsiLevel(
            $row['er_emergency_type'] ?? null,
            $row['er_emergency_type_name'] ?? null
        );
        $esiMeta = $esiLevel > 0 ? ($esiTargets[$esiLevel] ?? null) : null;
        $targetWaitMin = $esiMeta !== null ? (int) $esiMeta['wait_min'] : null;

        // Observe flag: er_regist.observe OR er_leave_status_id = 5 / name contains 'observe'
        $obsRaw = strtolower(trim((string) ($row['observe_flag'] ?? $row['observe'] ?? '')));
        $elsNameLower = mb_strtolower(trim((string) ($row['er_leave_status_name'] ?? '')));
        $elsIdTrim = trim((string) ($row['er_leave_status_id'] ?? ''));
        $isObserve = in_array($obsRaw, ['1', 'y', 'yes', 'true', 't'], true)
            || ($elsIdTrim === '5' && ($elsNameLower === '' || mb_strpos($elsNameLower, 'observe') !== false))
            || mb_strpos($elsNameLower, 'observe') !== false;

        // Disposition classification
        [$dispCode, $dispLabel] = $this->classifyDisposition($row);

        // Strict missing-fields checklist based on real er_regist columns (for nurse follow-up in HOSxP)
        $hasAdmit = ((int) ($row['admit_flag'] ?? 0)) === 1;
        $hasRefer = ((int) ($row['refer_flag'] ?? 0)) === 1;
        $missingFieldDefs = self::missingFieldDefs();
        $missingFields = [];
        if ($enterErTs === null) {
            $missingFields[] = ['key' => 'enter_er_time', 'label' => $missingFieldDefs['enter_er_time']];
        }
        if ($triageTs === null && ($triageMin === null || $triageZeroPlaceholder)) {
            $missingFields[] = ['key' => 'triage', 'label' => $missingFieldDefs['triage']];
        }
        if ($rawDoctorErTs === null) {
            $missingFields[] = ['key' => 'doctor_tx_time', 'label' => $missingFieldDefs['doctor_tx_time']];
        }
        if ($explicitDecisionTs === null) {
            $missingFields[] = ['key' => 'decision_dt', 'label' => $missingFieldDefs['decision_dt']];
        }
        if ($finishTs === null && $leaveErTs === null) {
            $missingFields[] = ['key' => 'finish_or_leave', 'label' => $missingFieldDefs['finish_or_leave']];
        }
        if ($esiLevel < 1 || $esiLevel > 5) {
            $missingFields[] = ['key' => 'esi', 'label' => $missingFieldDefs['esi']];
        }
        if ($elsIdTrim === '' && !$hasAdmit && !$hasRefer) {
            $missingFields[] = ['key' => 'leave_status', 'label' => $missingFieldDefs['leave_status']];
        }

        // Shift classification from arrival hour
        $arrivalHour = $arrivalTs !== null
            ? (int) (new DateTimeImmutable('@' . $arrivalTs))->setTimezone(new DateTimeZone($this->timezone))->format('G')
            : null;
        $shiftKey = $this->classifyShift($arrivalHour);
        $shiftLabel = (string) ($shiftDefs[$shiftKey]['label'] ?? $shiftKey);

        // Ancillary durations
        $labOrderTs = $this->resolveDateTime($row['lab_order_dt'] ?? null, $vstdate, $arrivalTs);
        $labReportTs = $this->resolveDateTime($row['lab_report_dt'] ?? null, $vstdate, $labOrderTs ?? $arrivalTs);
        $labMin = $this->diffValidMinutes($labOrderTs, $labReportTs, $this->maxSegmentMinutes);

        $xrayOrderTs = $this->resolveDateTime($row['xray_order_dt'] ?? null, $vstdate, $arrivalTs);
        $xrayReportTs = $this->resolveDateTime($row['xray_report_dt'] ?? null, $vstdate, $xrayOrderTs ?? $arrivalTs);
        $xrayMin = $this->diffValidMinutes($xrayOrderTs, $xrayReportTs, $this->maxSegmentMinutes);

        // Fast Track durations
        $ctTs = $this->resolveDateTime($row['brain_imaging_start_datetime'] ?? null, $vstdate, $arrivalTs);
        $strokeNeedleTs = $this->resolveDateTime($row['stroke_needle_datetime'] ?? null, $vstdate, $arrivalTs);
        $ekgTs = $this->resolveDateTime($row['ecg_performed_datetime'] ?? null, $vstdate, $arrivalTs);
        $balloonTs = $this->resolveDateTime($row['stemi_balloon_datetime'] ?? null, $vstdate, $arrivalTs);
        $sepsisRecTs = $this->resolveDateTime($row['sepsis_recognition_datetime'] ?? null, $vstdate, $arrivalTs);
        $abxTs = $this->resolveDateTime($row['antibiotics_datetime'] ?? null, $vstdate, $sepsisRecTs ?? $arrivalTs);

        $fastTrack = [
            'stroke_ct' => $this->diffValidMinutes($arrivalTs, $ctTs, $this->maxSegmentMinutes),
            'stroke_needle' => $this->diffValidMinutes($arrivalTs, $strokeNeedleTs, $this->maxSegmentMinutes),
            'stemi_ekg' => $this->diffValidMinutes($arrivalTs, $ekgTs, $this->maxSegmentMinutes),
            'stemi_balloon' => $this->diffValidMinutes($arrivalTs, $balloonTs, $this->maxSegmentMinutes),
            'sepsis_door_abx' => $this->diffValidMinutes($arrivalTs, $abxTs, $this->maxSegmentMinutes),
            'sepsis_rec_abx' => $this->diffValidMinutes($sepsisRecTs, $abxTs, $this->maxSegmentMinutes),
        ];

        $usedFallback = ($doctorSource === 'ovst_service_time') || ($leaveSource === 'ovst_service_time');
        $refSeed = $rawVn !== '' ? $rawVn : ($queueNo !== '-' ? $queueNo : '');
        $patientKey = '';
        if (isset($row['patient_bucket']) && $row['patient_bucket'] !== null && $row['patient_bucket'] !== '') {
            $patientKey = 'b:' . (string) $row['patient_bucket'];
        } elseif (!empty($row['patient_hash'])) {
            $patientKey = 'h:' . (string) $row['patient_hash'];
        }

        $sigSource = $rawVn !== '' ? $rawVn : ($vstdate . '|' . $queueNo . '|' . ($arrivalTs ?? 0));

        return [
            '_sig' => hash_hmac('sha256', $sigSource, $this->visitTokenSecret()),
            '_search_tail' => strlen($refSeed) >= 4 ? substr($refSeed, -4) : $refSeed,
            '_patient_key' => $patientKey,
            'visit_ref' => $this->maskVisitRef($refSeed),
            'queue_no' => $queueNo,
            'vstdate' => $vstdate,
            'arrival_ts' => $arrivalTs,
            'has_enter_er_time' => $enterErTs !== null,
            'arrival_hour' => $arrivalHour,
            'arrival_source' => $arrivalSource,
            'triage_ts' => $triageTs,
            'triage_min' => $triageMin,
            'triage_source' => $triageSource,
            'triage_zero_placeholder' => $triageZeroPlaceholder,
            'doctor_ts' => $doctorTs,
            'doctor_source' => $doctorSource,
            'decision_ts' => $decisionTs,
            'decision_source' => $decisionSource,
            'has_decision_timestamp' => $explicitDecisionTs !== null,
            'leave_ts' => $leaveTs,
            'leave_source' => $leaveSource,
            'door_to_doctor_min' => $doorToDoctorMin,
            'treatment_min' => $treatmentMin,
            'disposition_min' => $dispositionMin,
            'doctor_to_leave_min' => $doctorToLeaveMin,
            'total_los_min' => $totalLosMin,
            'esi_level' => $esiLevel,
            'esi_label' => $esiMeta !== null ? (string) $esiMeta['label'] : 'ไม่ระบุระดับความเร่งด่วน',
            'esi_short_label' => $esiMeta !== null ? (string) $esiMeta['short_label'] : 'ไม่ระบุ',
            'esi_color' => $esiMeta !== null ? (string) $esiMeta['color'] : '#94a3b8',
            'target_wait_min' => $targetWaitMin,
            'is_observe' => $isObserve,
            'disposition_code' => $dispCode,
            'disposition_label' => $dispLabel,
            'shift_key' => $shiftKey,
            'shift_label' => $shiftLabel,
            'lab_min' => $labMin,
            'xray_min' => $xrayMin,
            'fast_track' => $fastTrack,
            'used_fallback' => $usedFallback,
            'missing_fields' => $missingFields,
            'pass_triage_4' => $triageMin !== null ? ($triageMin <= (float) $triageTarget) : null,
            'pass_esi_wait' => ($doorToDoctorMin !== null && $targetWaitMin !== null)
                ? ($doorToDoctorMin <= (float) $targetWaitMin)
                : null,
            'pass_120' => $totalLosMin !== null ? ($totalLosMin <= (float) $losTarget) : null,
        ];
    }

    public function normalizeEsiLevel($code, $name): int
    {
        $c = strtolower(trim((string) ($code ?? '')));
        if (preg_match('/^[1-5]$/', $c)) {
            return (int) $c;
        }
        if (preg_match('/^esi\s*([1-5])$/i', $c, $m)) {
            return (int) $m[1];
        }

        $hay = mb_strtolower(trim($c . ' ' . (string) ($name ?? '')));
        if ($hay === '') {
            return 0;
        }
        if (mb_strpos($hay, 'resuscit') !== false || mb_strpos($hay, 'วิกฤต') !== false || preg_match('/\b1\b/', $hay)) {
            return 1;
        }
        if (mb_strpos($hay, 'ฉุกเฉินเร่งด่วน') !== false || mb_strpos($hay, 'emergent') !== false || mb_strpos($hay, 'emergency') !== false || preg_match('/\b2\b/', $hay)) {
            return 2;
        }
        if (mb_strpos($hay, 'semi') !== false || mb_strpos($hay, 'ไม่รุนแรง') !== false || mb_strpos($hay, 'less urgent') !== false || preg_match('/\b4\b/', $hay)) {
            return 4;
        }
        if (mb_strpos($hay, 'non') !== false || mb_strpos($hay, 'ไม่ฉุกเฉิน') !== false || mb_strpos($hay, 'ทั่วไป') !== false || preg_match('/\b5\b/', $hay)) {
            return 5;
        }
        if (mb_strpos($hay, 'urgent') !== false || mb_strpos($hay, 'urgency') !== false || mb_strpos($hay, 'เร่งด่วน') !== false || preg_match('/\b3\b/', $hay)) {
            return 3;
        }

        return 0;
    }

    public function classifyShift(?int $hour): string
    {
        if ($hour === null) {
            return 'morning';
        }
        if ($hour >= 8 && $hour < 16) {
            return 'morning';
        }
        if ($hour >= 16 && $hour < 24) {
            return 'afternoon';
        }

        return 'night';
    }

    public function maskVisitRef(string $raw): string
    {
        $clean = trim($raw);
        if ($clean === '') {
            return '—';
        }
        if (strlen($clean) <= 4) {
            return '••••';
        }

        return '••••' . substr($clean, -4);
    }

    public function formatThaiDate(string $isoDate): string
    {
        if (!preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $isoDate, $m)) {
            return $isoDate !== '' ? $isoDate : '-';
        }
        $beYear = (int) $m[1] + 543;

        return "{$m[3]}/{$m[2]}/{$beYear}";
    }

    /**
     * @param array<string, mixed> $item
     * @param array<string, mixed> $filters
     */
    private function matchesFilters(array $item, array $filters): bool
    {
        $scope = (string) ($filters['esi_scope'] ?? 'all');
        if ($scope === 'urgent_1_3') {
            if ($item['esi_level'] < 1 || $item['esi_level'] > 3) {
                return false;
            }
        } elseif ($scope === 'observe') {
            if (!$item['is_observe']) {
                return false;
            }
        } elseif (preg_match('/^[1-5]$/', $scope)) {
            if ($item['esi_level'] !== (int) $scope) {
                return false;
            }
        }

        $shift = (string) ($filters['shift'] ?? 'all');
        if ($shift !== 'all' && $item['shift_key'] !== $shift) {
            return false;
        }

        $disp = (string) ($filters['disposition'] ?? 'all');
        if ($disp !== 'all' && $item['disposition_code'] !== $disp) {
            return false;
        }

        return true;
    }

    /**
     * Nurse-fillable HOSxP ER fields checklist definitions.
     *
     * @return array<string, string>
     */
    public static function missingFieldDefs(): array
    {
        return [
            'enter_er_time' => 'เวลาเข้า ER',
            'triage' => 'คัดแยก Triage',
            'doctor_tx_time' => 'เวลาพบแพทย์',
            'decision_dt' => 'เวลาตัดสินใจ',
            'finish_or_leave' => 'เวลาออก ER',
            'esi' => 'ระดับ ESI',
            'leave_status' => 'สถานะจำหน่าย',
        ];
    }

    /**
     * @param array<string, mixed> $row
     * @return array{0: string, 1: string}
     */
    private function classifyDisposition(array $row): array
    {
        $admit = ((int) ($row['admit_flag'] ?? 0)) === 1;
        $refer = ((int) ($row['refer_flag'] ?? 0)) === 1;
        $statusName = trim((string) ($row['er_leave_status_name'] ?? ''));
        $statusLower = mb_strtolower($statusName);
        $statusId = trim((string) ($row['er_leave_status_id'] ?? ''));

        // Explicit label checks first (handles hospitals with differing lookup IDs)
        if ($statusName !== '') {
            if ($admit || mb_strpos($statusLower, 'admit') !== false || mb_strpos($statusLower, 'รับไว้') !== false || mb_strpos($statusLower, 'นอนรพ') !== false || mb_strpos($statusLower, 'ผู้ป่วยใน') !== false) {
                return ['admit', $statusName];
            }
            if ($refer || mb_strpos($statusLower, 'refer') !== false || mb_strpos($statusLower, 'ส่งต่อ') !== false) {
                return ['refer', $statusName];
            }
            if (mb_strpos($statusLower, 'รอจำหน่าย') !== false || mb_strpos($statusLower, 'รอ') === 0 || mb_strpos($statusLower, 'ไม่จำหน่าย') !== false || mb_strpos($statusLower, 'เสียชีวิต') !== false || mb_strpos($statusLower, 'ตาย') !== false || mb_strpos($statusLower, 'observe') !== false) {
                return ['other', $statusName];
            }
            if (mb_strpos($statusLower, 'home') !== false || mb_strpos($statusLower, 'กลับบ้าน') !== false || mb_strpos($statusLower, 'รับยา') !== false || mb_strpos($statusLower, 'ทุเลา') !== false || mb_strpos($statusLower, 'จำหน่าย') !== false) {
                return ['home', $statusName];
            }

            return ['other', $statusName];
        }

        // Fallback when lookup label is empty: verified against Maewong HOSxP XE v4 er_leave_status table
        // 1=Admit, 2=Refer ทางกาย, 3=Refer ทางจิต, 4=รับยา, 5=Observe, 6=กลับบ้าน, 7=เสียชีวิต
        if ($admit || $statusId === '1') {
            return ['admit', 'Admit (รับไว้รักษาใน รพ.)'];
        }
        if ($refer || $statusId === '2' || $statusId === '3') {
            return ['refer', $statusId === '3' ? 'Refer ทางจิต' : 'Refer (ส่งต่อรักษา)'];
        }
        if ($statusId === '4') {
            return ['home', 'รับยา'];
        }
        if ($statusId === '5') {
            return ['other', 'Observe (สังเกตอาการ)'];
        }
        if ($statusId === '6') {
            return ['home', 'กลับบ้าน'];
        }
        if ($statusId === '7') {
            return ['other', 'เสียชีวิต'];
        }

        // Never fake 'home' when er_leave_status_id is blank and no admit/refer exists
        return ['other', 'ยังไม่ระบุสถานะจำหน่าย'];
    }

    /**
     * @param array<string, array<int, float>> $ftVals
     * @param array<string, int> $targets
     * @param array<string, mixed> $schemaInfo
     * @return array<string, mixed>
     */
    private function buildFastTrack(array $ftVals, array $targets, array $schemaInfo): array
    {
        $opt = is_array($schemaInfo['available_optional_fields'] ?? null)
            ? $schemaInfo['available_optional_fields']
            : [];

        $defs = [
            ['key' => 'stroke_ct', 'group' => 'stroke', 'group_label' => 'Stroke Fast Track', 'label' => 'Door-to-CT (สแกนสมอง)', 'target' => (int) ($targets['stroke_ct'] ?? 25), 'cmp' => 'lte', 'schema_key' => 'stroke_ct'],
            ['key' => 'stroke_needle', 'group' => 'stroke', 'group_label' => 'Stroke Fast Track', 'label' => 'Door-to-Needle (IV rt-PA)', 'target' => (int) ($targets['stroke_needle'] ?? 60), 'cmp' => 'lt', 'schema_key' => 'stroke_needle'],
            ['key' => 'stemi_ekg', 'group' => 'stemi', 'group_label' => 'STEMI Fast Track', 'label' => 'Door-to-EKG (คลื่นไฟฟ้าหัวใจ)', 'target' => (int) ($targets['stemi_ekg'] ?? 10), 'cmp' => 'lte', 'schema_key' => 'stemi_ekg'],
            ['key' => 'stemi_balloon', 'group' => 'stemi', 'group_label' => 'STEMI Fast Track', 'label' => 'Door-to-Balloon', 'target' => (int) ($targets['stemi_balloon'] ?? 90), 'cmp' => 'lt', 'schema_key' => 'stemi_balloon'],
            ['key' => 'sepsis_door_abx', 'group' => 'sepsis', 'group_label' => 'Sepsis 1-Hour Bundle', 'label' => 'Door-to-Antibiotic', 'target' => (int) ($targets['sepsis_abx'] ?? 60), 'cmp' => 'lte', 'schema_key' => 'sepsis_abx'],
            ['key' => 'sepsis_rec_abx', 'group' => 'sepsis', 'group_label' => 'Sepsis 1-Hour Bundle', 'label' => 'Recognition-to-Antibiotic', 'target' => (int) ($targets['sepsis_abx'] ?? 60), 'cmp' => 'lte', 'schema_key' => 'sepsis_abx'],
        ];

        $metrics = [];
        $groups = [
            'stroke' => ['label' => 'Stroke Fast Track', 'available' => false, 'recorded_count' => 0],
            'stemi' => ['label' => 'STEMI Fast Track', 'available' => false, 'recorded_count' => 0],
            'sepsis' => ['label' => 'Sepsis 1-Hour Bundle', 'available' => false, 'recorded_count' => 0],
        ];
        $anyRecorded = false;

        foreach ($defs as $def) {
            $vals = $ftVals[$def['key']] ?? [];
            $count = count($vals);
            $stat = $this->summarizeNullable($vals);
            $pass = 0;
            foreach ($vals as $val) {
                if ($def['cmp'] === 'lt' ? $val < (float) $def['target'] : $val <= (float) $def['target']) {
                    $pass++;
                }
            }
            $passPct = $count > 0 ? round(($pass / $count) * 100, 1) : null;
            $available = $count > 0 || !empty($opt[$def['schema_key']]);

            if ($count > 0) {
                $anyRecorded = true;
                $groups[$def['group']]['recorded_count'] += $count;
            }
            if ($available) {
                $groups[$def['group']]['available'] = true;
            }

            $status = $count === 0 ? 'no_data' : $this->passSeverity($passPct, $count);
            $statusLabel = $count === 0
                ? 'ยังไม่พบบันทึก'
                : ($status === 'ok' ? 'ผ่านเกณฑ์' : ($status === 'warn' ? 'เฝ้าระวัง' : 'ต่ำกว่าเกณฑ์'));

            $metrics[] = [
                'key' => $def['key'],
                'group' => $def['group'],
                'group_label' => $def['group_label'],
                'label' => $def['label'],
                'target_min' => $def['target'],
                'comparator' => $def['cmp'],
                'available' => $available,
                'recorded_count' => $count,
                'pass_count' => $pass,
                'over_count' => max(0, $count - $pass),
                'pass_pct' => $passPct,
                'avg_min' => $stat['avg'],
                'median_min' => $stat['median'],
                'p90_min' => $stat['p90'],
                'status' => $status,
                'status_label' => $statusLabel,
            ];
        }

        return [
            'any_recorded' => $anyRecorded,
            'metrics' => $metrics,
            'groups' => $groups,
        ];
    }

    /**
     * @param array<string, mixed> $triageStat
     * @param array<string, mixed> $doorStat
     * @param array<string, mixed> $treatStat
     * @param array<string, mixed> $dispStat
     * @param array<int, float> $labVals
     * @param array<int, float> $xrayVals
     * @param array<string, int> $dispCounts
     * @param array<string, mixed> $observeStat
     * @param array<string, int> $formula
     * @return array<string, mixed>
     */
    private function buildMindmap(
        int $totalVisits,
        array $triageStat,
        array $doorStat,
        array $treatStat,
        array $dispStat,
        array $labVals,
        array $xrayVals,
        array $dispCounts,
        array $observeStat,
        int $triageTarget,
        array $formula,
        int $observeTarget
    ): array {
        $labS = $this->summarizeNullable($labVals);
        $xrayS = $this->summarizeNullable($xrayVals);

        $nodes = [
            [
                'id' => 'arrival',
                'label' => 'เข้าประตู ER',
                'sublabel' => 'er_regist.enter_er_time',
                'lane' => 'spine',
                'order' => 0,
                'target_min' => null,
                'visit_count' => $totalVisits,
                'sample_count' => $totalVisits,
                'missing_count' => 0,
                'avg_min' => null,
                'median_min' => null,
                'p90_min' => null,
                'pass_pct' => null,
                'fallback_count' => 0,
                'severity' => $totalVisits > 0 ? 'neutral' : 'neutral',
                'source_note' => 'er_regist / fallback ovst',
            ],
            [
                'id' => 'triage',
                'label' => 'คัดแยก Triage',
                'sublabel' => "เป้า <= {$triageTarget} น.",
                'lane' => 'spine',
                'order' => 1,
                'target_min' => $triageTarget,
                'visit_count' => $totalVisits,
                'sample_count' => $triageStat['count'],
                'missing_count' => $triageStat['missing_count'],
                'avg_min' => $triageStat['avg_min'],
                'median_min' => $triageStat['median_min'],
                'p90_min' => $triageStat['p90_min'],
                'pass_pct' => $triageStat['pass_pct'],
                'fallback_count' => 0,
                'severity' => $triageStat['severity'],
                'source_note' => 'time_to_triage_second / triage_datetime',
            ],
            [
                'id' => 'wait_doctor',
                'label' => 'รอพบแพทย์',
                'sublabel' => "เป้า <= {$formula['door_to_doctor']} น.",
                'lane' => 'spine',
                'order' => 2,
                'target_min' => (int) $formula['door_to_doctor'],
                'visit_count' => $totalVisits,
                'sample_count' => $doorStat['count'],
                'missing_count' => $doorStat['missing_count'],
                'avg_min' => $doorStat['avg_min'],
                'median_min' => $doorStat['median_min'],
                'p90_min' => $doorStat['p90_min'],
                'pass_pct' => $doorStat['pass_pct'],
                'fallback_count' => $doorStat['fallback_count'] ?? 0,
                'severity' => $doorStat['severity'],
                'source_note' => 'doctor_tx_time / fallback ovst_service_time',
            ],
            [
                'id' => 'treatment',
                'label' => 'ตรวจรักษา / หัตถการ',
                'sublabel' => "เป้า <= {$formula['treatment']} น.",
                'lane' => 'spine',
                'order' => 3,
                'target_min' => (int) $formula['treatment'],
                'visit_count' => $totalVisits,
                'sample_count' => $treatStat['count'],
                'missing_count' => $treatStat['missing_count'],
                'avg_min' => $treatStat['avg_min'],
                'median_min' => $treatStat['median_min'],
                'p90_min' => $treatStat['p90_min'],
                'pass_pct' => $treatStat['pass_pct'],
                'fallback_count' => 0,
                'severity' => $treatStat['severity'],
                'source_note' => 'decision_at - doctor_at',
            ],
            [
                'id' => 'lab',
                'label' => 'ห้องปฏิบัติการ (Lab)',
                'sublabel' => 'Order → Report',
                'lane' => 'ancillary',
                'order' => 3,
                'target_min' => 60,
                'visit_count' => count($labVals),
                'sample_count' => count($labVals),
                'missing_count' => 0,
                'avg_min' => $labS['avg'],
                'median_min' => $labS['median'],
                'p90_min' => $labS['p90'],
                'pass_pct' => null,
                'fallback_count' => 0,
                'severity' => $labS['avg'] === null ? 'neutral' : ($labS['avg'] <= 45 ? 'ok' : ($labS['avg'] <= 60 ? 'warn' : 'critical')),
                'source_note' => 'lab_head',
            ],
            [
                'id' => 'xray',
                'label' => 'รังสี / CT (X-Ray)',
                'sublabel' => 'Order → Confirm/Report',
                'lane' => 'ancillary',
                'order' => 4,
                'target_min' => 45,
                'visit_count' => count($xrayVals),
                'sample_count' => count($xrayVals),
                'missing_count' => 0,
                'avg_min' => $xrayS['avg'],
                'median_min' => $xrayS['median'],
                'p90_min' => $xrayS['p90'],
                'pass_pct' => null,
                'fallback_count' => 0,
                'severity' => $xrayS['avg'] === null ? 'neutral' : ($xrayS['avg'] <= 30 ? 'ok' : ($xrayS['avg'] <= 45 ? 'warn' : 'critical')),
                'source_note' => 'xray_report (confirm_radiology / confirm_read)',
            ],
            [
                'id' => 'disposition',
                'label' => 'ตัดสินใจ / จำหน่าย',
                'sublabel' => "เป้า <= {$formula['disposition']} น.",
                'lane' => 'spine',
                'order' => 4,
                'target_min' => (int) $formula['disposition'],
                'visit_count' => $totalVisits,
                'sample_count' => $dispStat['count'],
                'missing_count' => $dispStat['missing_count'],
                'avg_min' => $dispStat['avg_min'],
                'median_min' => $dispStat['median_min'],
                'p90_min' => $dispStat['p90_min'],
                'pass_pct' => $dispStat['pass_pct'],
                'fallback_count' => 0,
                'severity' => $dispStat['severity'],
                'source_note' => 'leave_at - decision_at',
            ],
            [
                'id' => 'home',
                'label' => 'กลับบ้าน',
                'sublabel' => 'Home / Discharge',
                'lane' => 'outcome',
                'order' => 1,
                'target_min' => null,
                'visit_count' => $dispCounts['home'],
                'sample_count' => $dispCounts['home'],
                'missing_count' => 0,
                'avg_min' => null,
                'median_min' => null,
                'p90_min' => null,
                'pass_pct' => null,
                'fallback_count' => 0,
                'severity' => 'ok',
                'source_note' => 'er_leave_status',
            ],
            [
                'id' => 'admit',
                'label' => 'รับไว้รักษา (Admit)',
                'sublabel' => 'ipt',
                'lane' => 'outcome',
                'order' => 2,
                'target_min' => null,
                'visit_count' => $dispCounts['admit'],
                'sample_count' => $dispCounts['admit'],
                'missing_count' => 0,
                'avg_min' => null,
                'median_min' => null,
                'p90_min' => null,
                'pass_pct' => null,
                'fallback_count' => 0,
                'severity' => 'neutral',
                'source_note' => 'ipt',
            ],
            [
                'id' => 'refer',
                'label' => 'ส่งต่อ (Refer)',
                'sublabel' => 'referout',
                'lane' => 'outcome',
                'order' => 3,
                'target_min' => null,
                'visit_count' => $dispCounts['refer'],
                'sample_count' => $dispCounts['refer'],
                'missing_count' => 0,
                'avg_min' => null,
                'median_min' => null,
                'p90_min' => null,
                'pass_pct' => null,
                'fallback_count' => 0,
                'severity' => 'warn',
                'source_note' => 'referout / er_leave_status',
            ],
            [
                'id' => 'observe',
                'label' => 'สังเกตอาการ (Observe)',
                'sublabel' => "เป้า <= {$observeTarget} น. (4 ชม.)",
                'lane' => 'outcome',
                'order' => 4,
                'target_min' => $observeTarget,
                'visit_count' => $observeStat['total_count'] ?? 0,
                'sample_count' => $observeStat['count'],
                'missing_count' => $observeStat['missing_count'],
                'avg_min' => $observeStat['avg_min'],
                'median_min' => $observeStat['median_min'],
                'p90_min' => $observeStat['p90_min'],
                'pass_pct' => $observeStat['pass_pct'],
                'fallback_count' => 0,
                'severity' => $observeStat['severity'],
                'source_note' => 'er_regist.observe',
            ],
        ];

        $edges = [
            ['from' => 'arrival', 'to' => 'triage', 'count' => $totalVisits, 'label' => "Triage <= {$triageTarget} น.", 'severity' => $triageStat['severity']],
            ['from' => 'triage', 'to' => 'wait_doctor', 'count' => $totalVisits, 'label' => "Door→Dr <= {$formula['door_to_doctor']} น.", 'severity' => $doorStat['severity']],
            ['from' => 'wait_doctor', 'to' => 'treatment', 'count' => $totalVisits, 'label' => "Treatment <= {$formula['treatment']} น.", 'severity' => $treatStat['severity']],
            ['from' => 'treatment', 'to' => 'lab', 'count' => count($labVals), 'label' => 'ส่ง Lab', 'severity' => 'neutral'],
            ['from' => 'treatment', 'to' => 'xray', 'count' => count($xrayVals), 'label' => 'ส่ง X-Ray/CT', 'severity' => 'neutral'],
            ['from' => 'treatment', 'to' => 'disposition', 'count' => $totalVisits, 'label' => "Disposition <= {$formula['disposition']} น.", 'severity' => $dispStat['severity']],
            ['from' => 'disposition', 'to' => 'home', 'count' => $dispCounts['home'], 'label' => 'กลับบ้าน', 'severity' => 'ok'],
            ['from' => 'disposition', 'to' => 'admit', 'count' => $dispCounts['admit'], 'label' => 'Admit', 'severity' => 'neutral'],
            ['from' => 'disposition', 'to' => 'refer', 'count' => $dispCounts['refer'], 'label' => 'Refer', 'severity' => 'warn'],
            ['from' => 'disposition', 'to' => 'observe', 'count' => $observeStat['total_count'] ?? 0, 'label' => 'Observe', 'severity' => $observeStat['severity']],
        ];

        return [
            'nodes' => $nodes,
            'edges' => $edges,
        ];
    }

    /**
     * Rule-based Thai bottleneck insights.
     *
     * @param array<string, mixed> $kpi
     * @param array<int, array<string, mixed>> $esiBreakdown
     * @param array<string, mixed> $fastTrack
     * @param array<int, array<string, mixed>> $shifts
     * @param array<string, mixed> $peakHour
     * @return array<int, array<string, string>>
     */
    private function buildRuleInsights(
        array $kpi,
        array $esiBreakdown,
        array $fastTrack,
        array $shifts,
        array $peakHour
    ): array {
        $insights = [];
        $total = (int) $kpi['total_visits'];
        if ($total === 0) {
            return [[
                'key' => 'no_visits',
                'severity' => 'info',
                'title' => 'ไม่พบข้อมูลเคสห้องฉุกเฉินในช่วงวันที่และตัวกรองที่เลือก',
                'metric' => '0 เคส',
                'detail' => 'ลองขยายช่วงวันที่หรือปรับตัวกรอง ESI / เวร / สถานะจำหน่ายเป็นทั้งหมด',
                'recommendation' => 'ตรวจสอบการเชื่อมต่อข้อมูล HOSxP XE v4 หรือเลือกช่วงวันย้อนหลังที่มีบริการจริง',
            ]];
        }

        if ($kpi['triage_4m']['pass_pct'] !== null && $kpi['triage_4m']['pass_pct'] < 85.0) {
            $insights[] = [
                'key' => 'slow_triage',
                'severity' => $kpi['triage_4m']['pass_pct'] < 70.0 ? 'critical' : 'warn',
                'title' => 'การคัดแยก Triage เกินเกณฑ์ 4 นาทีค่อนข้างสูง',
                'metric' => "ผ่าน {$kpi['triage_4m']['pass_pct']}% (เฉลี่ย {$kpi['triage_4m']['avg_min']} น.)",
                'detail' => "มีเคสเกิน 4 นาที จำนวน {$kpi['triage_4m']['over_count']} ราย จากที่บันทึกครบ {$kpi['triage_4m']['count']} ราย",
                'recommendation' => 'เสริมจุดคัดกรองหน้าประตู ER ในช่วงชั่วโมงเร่งด่วน และทบทวนการกดเวลา triage_datetime ทันทีเมื่อผู้ป่วยมาถึง',
            ];
        }

        foreach ($esiBreakdown as $row) {
            if (in_array($row['esi_level'], [1, 2], true) && $row['wait_count'] > 0 && $row['wait_pass_pct'] !== null && $row['wait_pass_pct'] < 90.0) {
                $insights[] = [
                    'key' => 'urgent_esi_' . $row['esi_level'],
                    'severity' => 'critical',
                    'title' => "ผู้ป่วย {$row['short_label']} รอพบแพทย์เกินเกณฑ์ {$row['wait_target_min']} นาที",
                    'metric' => "ผ่าน {$row['wait_pass_pct']}% (เฉลี่ย {$row['wait_avg_min']} น.)",
                    'detail' => "พบผู้ป่วยระดับวิกฤต/เร่งด่วน {$row['visit_count']} ราย มีข้อมูลเวลารอพบแพทย์ {$row['wait_count']} ราย",
                    'recommendation' => 'เปิดช่องทางด่วน Resus/Fast Track ให้แพทย์รับทราบอัตโนมัติทันทีที่ Triage ระดับ 1–2',
                ];
            }
        }

        $esi45 = 0;
        foreach ($esiBreakdown as $row) {
            if (in_array($row['esi_level'], [4, 5], true)) {
                $esi45 += $row['visit_count'];
            }
        }
        $esi45Pct = round(($esi45 / $total) * 100, 1);
        if ($esi45Pct > 40.0) {
            $insights[] = [
                'key' => 'high_non_urgent',
                'severity' => 'warn',
                'title' => 'สัดส่วนผู้ป่วยไม่รุนแรง/ไม่ฉุกเฉิน (ESI 4–5) สูงเกิน 40%',
                'metric' => "{$esi45Pct}% ({$esi45} / {$total} ราย)",
                'detail' => 'ภาระเคส ESI 4–5 อาจทำให้ทรัพยากรและแพทย์ห้องฉุกเฉินหนาแน่น กระทบเวลาเคส ESI 1–3',
                'recommendation' => 'ประชาสัมพันธ์ช่องทางคลินิกนอกเวลา / Telemedicine / รพ.สต. และจัด Fast Track เคสเขียวแยกโซนออกจากเคสวิกฤต',
            ];
        }

        if ($kpi['lab']['avg_min'] !== null && $kpi['lab']['avg_min'] > 60.0) {
            $insights[] = [
                'key' => 'lab_bottleneck',
                'severity' => 'warn',
                'title' => 'ระยะเวลารอผล Lab เฉลี่ยเกิน 60 นาที',
                'metric' => "เฉลี่ย {$kpi['lab']['avg_min']} น. (P90 {$kpi['lab']['p90_min']} น.)",
                'detail' => "คำนวณจากเคสที่มี Order และ Report ครบ {$kpi['lab']['count']} ราย ซึ่งส่งผลตรงต่อช่วงรักษา 70 นาที",
                'recommendation' => 'ใช้ชุดส่งตรวจด่วน STAT / Point-of-Care Testing สำหรับผู้ป่วยวิกฤตและ Fast Track',
            ];
        }

        if ($kpi['disposition']['avg_min'] !== null && $kpi['disposition']['avg_min'] > 30.0) {
            $insights[] = [
                'key' => 'disposition_delay',
                'severity' => $kpi['disposition']['avg_min'] > 45.0 ? 'critical' : 'warn',
                'title' => 'คอขวดช่วงตัดสินใจจำหน่าย/รอเตียง Admit เกินเป้า 30 นาที',
                'metric' => "เฉลี่ย {$kpi['disposition']['avg_min']} น. (ผ่าน {$kpi['disposition']['pass_pct']}%)",
                'detail' => "อัตรา Admit อยู่ที่ {$kpi['dispositions']['admit_pct']}% และ Refer อยู่ที่ {$kpi['dispositions']['refer_pct']}%",
                'recommendation' => 'ประสานงานศูนย์บริหารเตียง (Bed Management) และลดขั้นตอนส่งมอบผู้ป่วยระหว่าง ER กับหอผู้ป่วยใน',
            ];
        }

        if (!empty($kpi['data_completeness']['triage_zero_placeholder_count'])) {
            $zCount = (int) $kpi['data_completeness']['triage_zero_placeholder_count'];
            $insights[] = [
                'key' => 'triage_zero_placeholder',
                'severity' => 'warn',
                'title' => "พบค่าคัดแยก 0 วินาทีโดยไม่มีเวลาคัดแยกจริง (time_to_triage_second = 0) จำนวน {$zCount} ราย",
                'metric' => "ตัดออกจาก KPI Triage ≤ 4 น. แล้ว",
                'detail' => 'ระบบไม่นำค่าเริ่มต้น 0 วินาทีที่ไม่มี triage_datetime มานับเป็น “ผ่านเกณฑ์” เพื่อไม่ให้ตัวเลข Triage สูงเกินจริง',
                'recommendation' => 'ตรวจสอบในตารางเจาะดูรายเคสโดยกรอง “ขาด: คัดแยก Triage” เพื่อให้พยาบาลบันทึกเวลาคัดแยกจริงใน HOSxP',
            ];
        }

        if ($kpi['data_completeness']['overall_pct'] !== null && $kpi['data_completeness']['overall_pct'] < 75.0) {
            $insights[] = [
                'key' => 'low_completeness',
                'severity' => 'info',
                'title' => 'ความครบถ้วนการบันทึกเวลาใน er_regist ต่ำกว่า 75%',
                'metric' => "ครบถ้วนเฉลี่ย {$kpi['data_completeness']['overall_pct']}%",
                'detail' => "ใช้ fallback จาก ovst_service_time (OPD-ER) จำนวน {$kpi['data_completeness']['fallback_visits']} ราย",
                'recommendation' => 'กำชับการบันทึก enter_er_time, triage_datetime, doctor_tx_time และ leave_datetime ให้ครบถ้วนใน HOSxP',
            ];
        }

        if ($peakHour['hour'] !== null && $peakHour['visit_count'] > 0) {
            $insights[] = [
                'key' => 'peak_hour',
                'severity' => 'info',
                'title' => "ช่วงเวลาหนาแน่นสูงสุดคือ {$peakHour['label']} น.",
                'metric' => "{$peakHour['visit_count']} ราย",
                'detail' => 'สามารถวางแผนจัดตารางกำลังคนพยาบาลคัดกรองและแพทย์เวรให้สอดคล้องกับชั่วโมงพีค',
                'recommendation' => 'พิจารณาเหลื่อมเวลาเปลี่ยนเวรหรือเพิ่มจุดคัดกรองเสริมในช่วงชั่วโมงดังกล่าว',
            ];
        }

        if ($kpi['total_los']['pass_pct'] !== null && $kpi['total_los']['pass_pct'] >= 85.0 && empty($insights)) {
            $insights[] = [
                'key' => 'healthy_flow',
                'severity' => 'ok',
                'title' => 'ภาพรวมห้องฉุกเฉินผ่านเกณฑ์ ER อุ่นใจ <= 2 ชั่วโมง',
                'metric' => "ผ่าน {$kpi['total_los']['pass_pct']}%",
                'detail' => "ค่าเฉลี่ยรวม {$kpi['total_los']['avg_min']} นาที (มัธยฐาน {$kpi['total_los']['median_min']} น.)",
                'recommendation' => 'รักษามาตรฐานการบันทึกเวลาและติดตามเฉพาะเคสที่เกิน 120 นาทีในตารางด้านล่างอย่างต่อเนื่อง',
            ];
        }

        return $insights;
    }

    /**
     * @param array<int, float> $values
     * @return array<string, mixed>
     */
    private function buildTargetStats(array $values, int $totalVisits, int $targetMin, string $comparator = 'lte'): array
    {
        $count = count($values);
        $missing = max(0, $totalVisits - $count);
        $summary = $this->summarizeNullable($values);
        $pass = 0;
        foreach ($values as $v) {
            if ($comparator === 'lt' ? $v < (float) $targetMin : $v <= (float) $targetMin) {
                $pass++;
            }
        }
        $passPct = $count > 0 ? round(($pass / $count) * 100, 1) : null;

        return [
            'target_min' => $targetMin,
            'count' => $count,
            'pass_count' => $pass,
            'over_count' => max(0, $count - $pass),
            'missing_count' => $missing,
            'pass_pct' => $passPct,
            'avg_min' => $summary['avg'],
            'median_min' => $summary['median'],
            'p90_min' => $summary['p90'],
            'severity' => $this->passSeverity($passPct, $count),
        ];
    }

    private function passSeverity(?float $passPct, int $count): string
    {
        if ($count === 0 || $passPct === null) {
            return 'neutral';
        }
        if ($passPct >= 85.0) {
            return 'ok';
        }
        if ($passPct >= 70.0) {
            return 'warn';
        }

        return 'critical';
    }

    private function completenessRow(string $key, string $label, int $recorded, int $total, int $fallbackCount): array
    {
        return [
            'key' => $key,
            'label' => $label,
            'recorded' => $recorded,
            'missing' => max(0, $total - $recorded),
            'pct' => $total > 0 ? round(($recorded / $total) * 100, 1) : null,
            'fallback_count' => $fallbackCount,
        ];
    }

    private function classifyLosBand(float $minutes): string
    {
        if ($minutes <= 30.0) {
            return '0_30';
        }
        if ($minutes <= 60.0) {
            return '31_60';
        }
        if ($minutes <= 90.0) {
            return '61_90';
        }
        if ($minutes <= 120.0) {
            return '91_120';
        }
        if ($minutes <= 180.0) {
            return '121_180';
        }
        if ($minutes <= 240.0) {
            return '181_240';
        }

        return 'over_240';
    }

    /**
     * @param array<int, float> $values
     * @return array{avg: ?float, median: ?float, p90: ?float}
     */
    private function summarizeNullable(array $values): array
    {
        if (empty($values)) {
            return ['avg' => null, 'median' => null, 'p90' => null];
        }
        $floats = array_map('floatval', $values);
        sort($floats);
        $n = count($floats);

        return [
            'avg' => round(array_sum($floats) / $n, 1),
            'median' => round($this->percentileCont($floats, 0.5), 1),
            'p90' => round($this->percentileCont($floats, 0.9), 1),
        ];
    }

    private function percentileCont(array $sorted, float $p): float
    {
        $n = count($sorted);
        if ($n === 0) {
            return 0.0;
        }
        if ($n === 1) {
            return (float) $sorted[0];
        }
        $pos = ($n - 1) * $p;
        $low = (int) floor($pos);
        $high = (int) ceil($pos);
        if ($low === $high) {
            return (float) $sorted[$low];
        }

        return $sorted[$low] + (($sorted[$high] - $sorted[$low]) * ($pos - $low));
    }

    private function diffValidMinutes(?int $startTs, ?int $endTs, int $maxMinutes): ?float
    {
        if ($startTs === null || $endTs === null) {
            return null;
        }
        $diff = ($endTs - $startTs) / 60.0;
        if ($diff < 0.0 || $diff > (float) $maxMinutes) {
            return null;
        }

        return round($diff, 2);
    }

    private function resolveDateTime($raw, string $vstdate, ?int $anchorTs = null): ?int
    {
        if ($raw === null) {
            return null;
        }
        $str = trim((string) $raw);
        if ($str === '' || $str === '0000-00-00' || str_starts_with($str, '0000-00-00')) {
            return null;
        }

        $tz = new DateTimeZone($this->timezone);

        // Full date-time string (YYYY-MM-DD HH:MM:SS...)
        if (preg_match('/^\d{4}-\d{2}-\d{2}[ T]\d{1,2}:\d{2}/', $str)) {
            try {
                $clean = preg_replace('/\.\d+.*$/', '', str_replace('T', ' ', $str));
                $dt = new DateTimeImmutable($clean, $tz);

                return $dt->getTimestamp();
            } catch (\Throwable) {
                return null;
            }
        }

        // Bare time string (HH:MM:SS or HH:MM) composed with vstdate
        if ($vstdate !== '' && preg_match('/^(\d{1,2}):(\d{2})(?::(\d{2}))?/', $str, $m)) {
            $hh = str_pad($m[1], 2, '0', STR_PAD_LEFT);
            $mm = $m[2];
            $ss = $m[3] ?? '00';
            try {
                $dt = new DateTimeImmutable("{$vstdate} {$hh}:{$mm}:{$ss}", $tz);
                $ts = $dt->getTimestamp();
                // Roll forward +1 day for overnight ER visits crossing midnight
                if ($anchorTs !== null && ($anchorTs - $ts) > 43200) {
                    $ts += 86400;
                }

                return $ts;
            } catch (\Throwable) {
                return null;
            }
        }

        return null;
    }

    private function formatDateTime(int $ts): string
    {
        return (new DateTimeImmutable('@' . $ts))
            ->setTimezone(new DateTimeZone($this->timezone))
            ->format('Y-m-d H:i:s');
    }

    private function formatTime(int $ts): string
    {
        return (new DateTimeImmutable('@' . $ts))
            ->setTimezone(new DateTimeZone($this->timezone))
            ->format('H:i:s');
    }

    private function thaiWeekdayShort(string $isoDate): string
    {
        try {
            $n = (int) (new DateTimeImmutable($isoDate, new DateTimeZone($this->timezone)))->format('N');
            $map = [1 => 'จ.', 2 => 'อ.', 3 => 'พ.', 4 => 'พฤ.', 5 => 'ศ.', 6 => 'ส.', 7 => 'อา.'];

            return $map[$n] ?? '';
        } catch (\Throwable) {
            return '';
        }
    }

    private function safeDate($date, string $fallback): string
    {
        if (!is_string($date) || trim($date) === '') {
            return $fallback;
        }
        $clean = trim($date);
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $clean)) {
            return $fallback;
        }
        try {
            $dt = new DateTimeImmutable($clean, new DateTimeZone($this->timezone));

            return $dt->format('Y-m-d');
        } catch (\Throwable) {
            return $fallback;
        }
    }

    private function toBool($val): bool
    {
        if (is_bool($val)) {
            return $val;
        }
        if (is_int($val) || is_float($val)) {
            return (int) $val === 1;
        }

        return in_array(strtolower(trim((string) $val)), ['1', 'true', 'yes', 'on', 't'], true);
    }

    private function visitTokenSecret(): string
    {
        $appKey = function_exists('config') ? (string) config('app.key', '') : '';

        return hash('sha256', 'queue_flow_er_visit_token_v1|' . $appKey);
    }

    private function issueVisitToken(string $sig, string $vstdate, array $timelinePayload): string
    {
        $token = hash_hmac('sha256', 'qfe_v1|' . $vstdate . '|' . $sig, $this->visitTokenSecret());
        if (class_exists(Cache::class)) {
            try {
                Cache::store('file')->put('qfe_vtok:' . $token, [
                    'vstdate' => $vstdate,
                    'sig' => $sig,
                    'payload' => $timelinePayload,
                ], $this->tokenTtlSeconds);
            } catch (\Throwable $e) {
                Log::warning('Failed to cache ER visit token', ['exception' => get_class($e)]);
            }
        }

        return $token;
    }

    /**
     * Cached schema introspection (15m TTL) so missing optional columns/tables never throw.
     *
     * @return array<int, string>
     */
    private function getTableColumns(string $table): array
    {
        $memKey = $this->connection . ':' . $table;
        if (isset($this->schemaMemory[$memKey])) {
            return $this->schemaMemory[$memKey];
        }

        $ttl = (int) ($this->getErConfig()['schema_cache_ttl'] ?? 900);
        $cacheKey = 'qfe_schema_cols_v1:' . md5($memKey);

        $loader = function () use ($table): array {
            try {
                if (!Schema::connection($this->connection)->hasTable($table)) {
                    return [];
                }

                return array_map(
                    static fn (string $c): string => strtolower($c),
                    Schema::connection($this->connection)->getColumnListing($table)
                );
            } catch (\Throwable $e) {
                Log::warning('ER schema inspection failed', [
                    'table' => $table,
                    'exception' => get_class($e),
                ]);

                return [];
            }
        };

        $cols = class_exists(Cache::class)
            ? Cache::store('file')->remember($cacheKey, $ttl, $loader)
            : $loader();

        $this->schemaMemory[$memKey] = is_array($cols) ? $cols : [];

        return $this->schemaMemory[$memKey];
    }
}
