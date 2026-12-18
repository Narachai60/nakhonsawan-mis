<?php

namespace App\Services;

use DateTimeImmutable;
use DateTimeZone;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

class QueueFlowService
{
    private array $config;

    private string $connection;

    private string $timezone;

    private int $minValidTotalMinutes;

    private int $maxSegmentMinutes;

    /**
     * Ordered definition of the 15 canonical OPD stages returned in `stages`.
     */
    private const STAGE_DEFINITIONS = [
        [
            'key' => 'new_visit',
            'label' => 'ทำบัตร / ลงทะเบียนใหม่',
            'category' => 'service',
            'sla_group' => 'wait_between_points',
        ],
        [
            'key' => 'open_to_screen',
            'label' => 'รอซักประวัติ (เปิด Visit → คัดกรอง)',
            'category' => 'wait',
            'sla_group' => 'wait_between_points',
        ],
        [
            'key' => 'service_screen',
            'label' => 'เวลาให้บริการซักประวัติ / คัดกรอง',
            'category' => 'service',
            'sla_group' => 'wait_between_points',
        ],
        [
            'key' => 'wait_to_doctor',
            'label' => 'รอเข้าพบแพทย์ (ทั่วไป)',
            'category' => 'wait',
            'sla_group' => 'wait_between_points',
        ],
        [
            'key' => 'wait_to_doctor_after_lab',
            'label' => 'รอเข้าพบแพทย์หลังผลแลปออก',
            'category' => 'wait',
            'sla_group' => 'wait_between_points',
        ],
        [
            'key' => 'lab_wait_receive',
            'label' => 'แลป: สั่งตรวจ → รับสิ่งส่งตรวจ',
            'category' => 'lab',
            'sla_group' => 'lab_turnaround',
        ],
        [
            'key' => 'lab_process_report',
            'label' => 'แลป: รับสิ่งส่งตรวจ → รายงานผล',
            'category' => 'lab',
            'sla_group' => 'lab_turnaround',
        ],
        [
            'key' => 'lab_total',
            'label' => 'แลป: เวลารอผลแลปรวม (Order → Report)',
            'category' => 'lab',
            'sla_group' => 'lab_turnaround',
        ],
        [
            'key' => 'service_doctor',
            'label' => 'เวลาให้บริการตรวจรักษาโดยแพทย์',
            'category' => 'service',
            'sla_group' => 'wait_between_points',
        ],
        [
            'key' => 'post_doctor',
            'label' => 'จุดบริการหลังพบแพทย์ (008)',
            'category' => 'service',
            'sla_group' => 'wait_between_points',
        ],
        [
            'key' => 'wait_to_finance',
            'label' => 'รอชำระเงิน / ห้องการเงิน',
            'category' => 'wait',
            'sla_group' => 'wait_between_points',
        ],
        [
            'key' => 'service_finance',
            'label' => 'เวลาให้บริการห้องการเงิน',
            'category' => 'service',
            'sla_group' => 'wait_between_points',
        ],
        [
            'key' => 'wait_rx_total',
            'label' => 'รอรับยา (รวมทุกขั้นตอนห้องยา)',
            'category' => 'wait',
            'sla_group' => 'wait_between_points',
        ],
        [
            'key' => 'service_rx',
            'label' => 'เวลาให้บริการห้องยา (คีย์/จัด/จ่าย)',
            'category' => 'service',
            'sla_group' => 'wait_between_points',
        ],
        [
            'key' => 'total_visit',
            'label' => 'เวลารวมทั้ง Visit (เปิด Visit → เสร็จสิ้น)',
            'category' => 'total',
            'sla_group' => 'total_visit',
        ],
    ];

    /**
     * Canonical Mind-Map backbone nodes.
     */
    private const CANONICAL_NODES = [
        'open_visit' => [
            'code' => '006',
            'label' => 'เปิด Visit / ห้องเวชระเบียน',
            'sublabel' => 'จุดเริ่มต้นผู้ป่วยนอก (ovst / 006)',
            'lane' => 'root',
            'order' => 0,
            'depcodes' => ['006'],
        ],
        'screen' => [
            'code' => '031',
            'label' => 'ซักประวัติ / คัดกรอง',
            'sublabel' => 'OPD-SCREEN',
            'lane' => 'opd_spine',
            'order' => 1,
            'depcodes' => ['031', '024', '026', '027', '038', '041', '042', '040', '043'],
        ],
        'lab' => [
            'code' => 'LAB',
            'label' => 'ห้องปฏิบัติการ (Lab)',
            'sublabel' => 'Order → Receive → Report',
            'lane' => 'ancillary',
            'order' => 3,
            'depcodes' => ['001', '017'],
        ],
        'doctor' => [
            'code' => '009',
            'label' => 'ห้องตรวจแพทย์',
            'sublabel' => 'OPD-DOCTOR',
            'lane' => 'opd_spine',
            'order' => 4,
            'depcodes' => ['009'],
        ],
        'post_doctor' => [
            'code' => '008',
            'label' => 'หลังพบแพทย์',
            'sublabel' => 'จุดบริการหลังตรวจ (008)',
            'lane' => 'opd_spine',
            'order' => 5,
            'depcodes' => ['008', '046'],
        ],
        'finance' => [
            'code' => '007',
            'label' => 'ห้องการเงิน',
            'sublabel' => 'OPD-FINANCE',
            'lane' => 'opd_spine',
            'order' => 6,
            'depcodes' => ['007', '039'],
        ],
        'pharmacy' => [
            'code' => '010',
            'label' => 'ห้องยา',
            'sublabel' => 'คีย์ / ตรวจสอบ / จ่ายยา',
            'lane' => 'opd_spine',
            'order' => 7,
            'depcodes' => ['010', '034'],
        ],
    ];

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

        $this->connection = (string) ($this->config['connection'] ?? 'pgsql');
        $this->timezone = (string) ($this->config['timezone'] ?? 'Asia/Bangkok');
        $this->minValidTotalMinutes = (int) ($this->config['min_valid_total_minutes'] ?? 1);
        $this->maxSegmentMinutes = (int) ($this->config['max_segment_minutes'] ?? 480);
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
            'min_valid_total_minutes' => 1,
            'max_segment_minutes' => 480,
            'cache_ttl_today' => 60,
            'cache_ttl_past' => 300,
            'exclude_one_stop_default' => true,
            'exclude_annual_blood_default' => true,
            'exclude_abnormal_default' => true,
            'exclude_lunch_break_default' => true,
            'exclude_retroactive_default' => true,
            'include_outliers_default' => false,
            'sla' => [
                'wait_between_points' => ['ok' => 15, 'warn' => 30],
                'lab_turnaround' => ['ok' => 45, 'warn' => 60],
                'total_visit' => ['ok' => 90, 'target' => 120, 'warn' => 150],
            ],
            'type_labels' => [],
            'department_groups' => [],
            'group_labels' => [],
            'default_group' => 'main_opd',
            'opd_only' => true,
            'opd_allowed_depcodes' => ['006', '031', '024', '026', '027', '038', '041', '042', '040', '043', '001', '017', '009', '008', '007', '039', '010', '034', '046'],
            'excluded_one_stop_type_codes' => ['OPD-ER', 'OPD-DENTAL', 'OPD-PCU'],
        ];
    }

    public function getConfig(): array
    {
        return $this->config;
    }

    public function getSlaConfig(): array
    {
        return $this->config['sla'] ?? [
            'wait_between_points' => ['ok' => 15, 'warn' => 30],
            'lab_turnaround' => ['ok' => 45, 'warn' => 60],
            'total_visit' => ['ok' => 90, 'target' => 120, 'warn' => 150],
        ];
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
        // Bound date range to at most 366 days to protect HOSxP PostgreSQL from unbounded scans (OWASP API4)
        $startObj = new DateTimeImmutable($startDate, $tz);
        $endObj = new DateTimeImmutable($endDate, $tz);
        if ((int) $startObj->diff($endObj)->days > 366) {
            $startDate = $endObj->modify('-365 days')->format('Y-m-d');
        }

        $timeWindow = (string) ($input['time_window'] ?? 'all');
        if (!in_array($timeWindow, ['all', '0700_1630', 'office', 'after_hours'], true)) {
            $timeWindow = 'all';
        }

        $dayType = (string) ($input['day_type'] ?? 'all');
        if (!in_array($dayType, ['all', 'workday', 'holiday'], true)) {
            $dayType = 'all';
        }

        $visitGroup = (string) ($input['visit_group'] ?? 'all');
        if (!in_array($visitGroup, ['all', 'walk_in', 'appointed'], true)) {
            $visitGroup = 'all';
        }

        $labFilter = (string) ($input['lab_filter'] ?? 'all');
        if (!in_array($labFilter, ['all', 'with_lab', 'without_lab'], true)) {
            $labFilter = 'all';
        }

        $rawDep = trim((string) ($input['depcode'] ?? 'all'));
        if ($rawDep === '' || strtolower($rawDep) === 'all') {
            $depcode = 'all';
        } elseif (preg_match('/^[0-9]{1,3}$/', $rawDep)) {
            $depcode = str_pad($rawDep, 3, '0', STR_PAD_LEFT);
        } else {
            $depcode = 'all';
        }

        $defaultExcludeOneStop = (bool) ($this->config['exclude_one_stop_default'] ?? true);
        $excludeOneStop = array_key_exists('exclude_one_stop', $input)
            ? $this->toBool($input['exclude_one_stop'])
            : $defaultExcludeOneStop;
        $defaultExcludeAnnualBlood = (bool) ($this->config['exclude_annual_blood_default'] ?? true);
        $excludeAnnualBlood = array_key_exists('exclude_annual_blood', $input)
            ? $this->toBool($input['exclude_annual_blood'])
            : $defaultExcludeAnnualBlood;
        $defaultExcludeAbnormal = (bool) ($this->config['exclude_abnormal_default'] ?? true);
        $excludeAbnormal = array_key_exists('exclude_abnormal', $input)
            ? $this->toBool($input['exclude_abnormal'])
            : $defaultExcludeAbnormal;
        $defaultExcludeLunchBreak = (bool) ($this->config['exclude_lunch_break_default'] ?? true);
        $onlyLunchBreak = array_key_exists('only_lunch_break', $input)
            ? $this->toBool($input['only_lunch_break'])
            : false;
        $excludeLunchBreak = $onlyLunchBreak
            ? false
            : (array_key_exists('exclude_lunch_break', $input)
                ? $this->toBool($input['exclude_lunch_break'])
                : $defaultExcludeLunchBreak);
        $defaultExcludeRetroactive = (bool) ($this->config['exclude_retroactive_default'] ?? true);
        $excludeRetroactive = array_key_exists('exclude_retroactive', $input)
            ? $this->toBool($input['exclude_retroactive'])
            : $defaultExcludeRetroactive;
        $defaultIncludeOutliers = (bool) ($this->config['include_outliers_default'] ?? false);
        $includeOutliers = array_key_exists('include_outliers', $input)
            ? $this->toBool($input['include_outliers'])
            : $defaultIncludeOutliers;

        $bucketMinutes = (int) ($input['bucket_minutes'] ?? 60);
        if (!in_array($bucketMinutes, [30, 60], true)) {
            $bucketMinutes = 60;
        }

        return [
            'start_date' => $startDate,
            'end_date' => $endDate,
            'time_window' => $timeWindow,
            'day_type' => $dayType,
            'visit_group' => $visitGroup,
            'lab_filter' => $labFilter,
            'depcode' => $depcode,
            'opd_only' => $excludeOneStop,
            'exclude_one_stop' => $excludeOneStop,
            'exclude_annual_blood' => $excludeAnnualBlood,
            'exclude_abnormal' => $excludeAbnormal,
            'exclude_lunch_break' => $excludeLunchBreak,
            'only_lunch_break' => $onlyLunchBreak,
            'exclude_retroactive' => $excludeRetroactive,
            'include_outliers' => $includeOutliers,
            'bucket_minutes' => $bucketMinutes,
            'min_valid_total_minutes' => $this->minValidTotalMinutes,
            'max_segment_minutes' => $this->maxSegmentMinutes,
        ];
    }

    public function getAnalyticsReport(array $rawFilters, bool $bypassCache = false): array
    {
        $tz = new DateTimeZone($this->timezone);
        $now = new DateTimeImmutable('now', $tz);
        $today = $now->format('Y-m-d');
        $filters = $this->normalizeFilters($rawFilters, $now);

        $cacheKey = 'queue_flow_v9:' . md5(json_encode($filters));
        $ttl = $filters['end_date'] < $today
            ? (int) ($this->config['cache_ttl_past'] ?? 300)
            : (int) ($this->config['cache_ttl_today'] ?? 60);

        $runner = function () use ($filters, $now): array {
            $sql = $this->readSqlFile('queue-flow-analytics.sql');
            $bindings = [
                'start_date' => $filters['start_date'],
                'end_date' => $filters['end_date'],
                'time_window' => $filters['time_window'],
                'day_type' => $filters['day_type'],
                'visit_group' => $filters['visit_group'],
                'lab_filter' => $filters['lab_filter'],
                'depcode' => $filters['depcode'],
                'exclude_one_stop' => $filters['exclude_one_stop'] ? 1 : 0,
                'exclude_annual_blood' => $filters['exclude_annual_blood'] ? 1 : 0,
                'exclude_abnormal' => $filters['exclude_abnormal'] ? 1 : 0,
                'exclude_lunch_break' => $filters['exclude_lunch_break'] ? 1 : 0,
                'only_lunch_break' => !empty($filters['only_lunch_break']) ? 1 : 0,
                'exclude_retroactive' => $filters['exclude_retroactive'] ? 1 : 0,
                'include_outliers' => $filters['include_outliers'] ? 1 : 0,
                'min_valid_total_minutes' => $filters['min_valid_total_minutes'],
                'max_segment_minutes' => $filters['max_segment_minutes'],
                'bucket_minutes' => $filters['bucket_minutes'],
            ];

            $rows = DB::connection($this->connection)->select($sql, $bindings);

            return $this->buildReportFromQueryResults($rows, $filters, $now->format('d/m/Y H:i:s'));
        };

        if ($bypassCache && Cache::store('file')->add($cacheKey . ':refresh_cd', 1, 15)) {
            $fresh = $runner();
            Cache::store('file')->put($cacheKey, $fresh, $ttl);

            return $fresh;
        }

        return Cache::store('file')->remember($cacheKey, $ttl, $runner);
    }

    public function getVisits(array $rawFilters): array
    {
        $tz = new DateTimeZone($this->timezone);
        $now = new DateTimeImmutable('now', $tz);
        $filters = $this->normalizeFilters($rawFilters, $now);

        $page = max(1, min(500, (int) ($rawFilters['page'] ?? 1)));
        $perPage = (int) ($rawFilters['per_page'] ?? 25);
        $perPage = max(1, min(100, $perPage));
        $offset = ($page - 1) * $perPage;

        $search = trim((string) ($rawFilters['search'] ?? $rawFilters['q'] ?? ''));
        $search = str_replace(['\\', '%', '_'], '', $search);
        if (mb_strlen($search) > 40) {
            $search = mb_substr($search, 0, 40);
        }

        $nodeId = trim((string) ($rawFilters['node_id'] ?? 'all'));
        if ($nodeId === '' || !preg_match('/^[a-z0-9_]{1,32}$/', $nodeId)) {
            $nodeId = 'all';
        }

        $minWait = (float) ($rawFilters['min_wait'] ?? 0);
        if ($minWait < 0) {
            $minWait = 0.0;
        }

        $sort = (string) ($rawFilters['sort'] ?? 'total_desc');
        if (!in_array($sort, ['total_desc', 'total_asc', 'open_asc', 'open_desc'], true)) {
            $sort = 'total_desc';
        }

        $sql = $this->readSqlFile('queue-flow-visits.sql');
        $bindings = [
            'start_date' => $filters['start_date'],
            'end_date' => $filters['end_date'],
            'time_window' => $filters['time_window'],
            'day_type' => $filters['day_type'],
            'visit_group' => $filters['visit_group'],
            'lab_filter' => $filters['lab_filter'],
            'depcode' => $filters['depcode'],
            'exclude_one_stop' => $filters['exclude_one_stop'] ? 1 : 0,
            'exclude_annual_blood' => $filters['exclude_annual_blood'] ? 1 : 0,
            'exclude_abnormal' => $filters['exclude_abnormal'] ? 1 : 0,
            'exclude_lunch_break' => $filters['exclude_lunch_break'] ? 1 : 0,
            'only_lunch_break' => !empty($filters['only_lunch_break']) ? 1 : 0,
            'exclude_retroactive' => $filters['exclude_retroactive'] ? 1 : 0,
            'node_id' => $nodeId,
            'include_outliers' => $filters['include_outliers'] ? 1 : 0,
            'min_valid_total_minutes' => $filters['min_valid_total_minutes'],
            'max_segment_minutes' => $filters['max_segment_minutes'],
            'search' => $search,
            'min_wait' => $minWait,
            'sort' => $sort,
            'limit' => $perPage,
            'offset' => $offset,
        ];

        $rows = DB::connection($this->connection)->select($sql, $bindings);

        $total = 0;
        $items = [];
        foreach ($rows as $record) {
            $row = (array) $record;
            $total = (int) ($row['total_rows'] ?? $total);
            $totalMin = $row['total_min'] !== null ? round((float) $row['total_min'], 2) : null;
            $rawVn = trim((string) ($row['vn'] ?? ''));
            $vstDateStr = (string) ($row['vstdate'] ?? '');

            $items[] = [
                'visit_token' => $rawVn !== '' ? $this->issueVisitToken($rawVn, $vstDateStr) : '',
                'visit_ref' => $this->maskVisitRef($rawVn),
                'oqueue' => (string) ($row['oqueue'] ?? '-'),
                'vstdate' => $vstDateStr,
                'vstdate_th' => (string) ($row['vstdate_th'] ?? ''),
                'open_time' => (string) ($row['open_time'] ?? '-'),
                'last_time' => (string) ($row['last_time'] ?? '-'),
                'main_dep' => (string) ($row['main_dep'] ?? ''),
                'main_department' => (string) ($row['main_department'] ?? 'ไม่ระบุแผนก'),
                'visit_type' => (string) ($row['visit_type'] ?? 'walk_in'),
                'has_lab' => $this->toBool($row['has_lab'] ?? false),
                'has_xray' => $this->toBool($row['has_xray'] ?? false),
                'step_count' => (int) ($row['step_count'] ?? 0),
                'wait_open_to_screen_min' => $this->nullableFloat($row['wait_open_to_screen_min'] ?? null),
                'service_screen_min' => $this->nullableFloat($row['service_screen_min'] ?? null),
                'wait_to_doctor_min' => $this->nullableFloat($row['wait_to_doctor_min'] ?? null),
                'lab_total_min' => $this->nullableFloat($row['lab_total_min'] ?? null),
                'service_doctor_min' => $this->nullableFloat($row['service_doctor_min'] ?? null),
                'post_doctor_min' => $this->nullableFloat($row['post_doctor_min'] ?? null),
                'wait_finance_min' => $this->nullableFloat($row['wait_finance_min'] ?? null),
                'wait_rx_min' => $this->nullableFloat($row['wait_rx_min'] ?? null),
                'total_min' => $totalMin,
                'severity' => $this->classifySeverity($totalMin, 'total_visit'),
                'path_summary' => str_replace(' -> ', ' → ', (string) ($row['path_summary'] ?? '-')),
            ];
        }

        $lastPage = max(1, (int) ceil($total / $perPage));

        return [
            'ok' => true,
            'page' => $page,
            'per_page' => $perPage,
            'total' => $total,
            'last_page' => $lastPage,
            'items' => $items,
        ];
    }

    private function visitTokenSecret(): string
    {
        $configured = function_exists('env') ? trim((string) env('QUEUE_FLOW_TOKEN_KEY', '')) : '';
        if ($configured !== '') {
            return $configured;
        }
        $appKey = function_exists('config') ? (string) config('app.key', '') : '';

        return hash('sha256', 'queue_flow_visit_token_v1|' . $appKey);
    }

    public function issueVisitToken(string $vn, string $vstdate): string
    {
        $cleanVn = trim($vn);
        $cleanDate = trim($vstdate);
        $token = hash_hmac('sha256', 'qf_v1|' . $cleanDate . '|' . $cleanVn, $this->visitTokenSecret());
        if (class_exists(Cache::class)) {
            Cache::store('file')->put('qf_vtok:' . $token, [
                'vn' => $cleanVn,
                'vstdate' => $cleanDate,
            ], 1800);
        }

        return $token;
    }

    public function resolveVisitToken(string $token): ?string
    {
        $clean = strtolower(trim($token));
        if (!preg_match('/^[a-f0-9]{64}$/', $clean)) {
            return null;
        }
        if (!class_exists(Cache::class)) {
            return null;
        }
        $entry = Cache::store('file')->get('qf_vtok:' . $clean);
        if (!is_array($entry) || empty($entry['vn'])) {
            return null;
        }
        $expected = hash_hmac('sha256', 'qf_v1|' . ($entry['vstdate'] ?? '') . '|' . $entry['vn'], $this->visitTokenSecret());
        if (!hash_equals($expected, $clean)) {
            return null;
        }

        return (string) $entry['vn'];
    }

    public function maskVisitRef(string $vn): string
    {
        $clean = trim($vn);
        if ($clean === '') {
            return '—';
        }
        if (strlen($clean) <= 4) {
            return '••••';
        }

        return '••••' . substr($clean, -4);
    }

    public function getVisitTimeline(string $visitToken): ?array
    {
        $vn = $this->resolveVisitToken($visitToken);
        if ($vn === null || !preg_match('/^[A-Za-z0-9_-]{1,32}$/', $vn)) {
            return null;
        }

        $db = DB::connection($this->connection);

        $visitRow = $db->selectOne(<<<'SQL'
SELECT
    o.vn,
    COALESCE(NULLIF(btrim(o.oqueue::text), ''), '-') AS oqueue,
    o.vstdate::date::text AS vstdate,
    to_char(o.vstdate::date, 'DD/MM/') || (extract(year FROM o.vstdate::date)::int + 543)::text AS vstdate_th,
    substring(o.vsttime::text FROM '([0-9]{1,2}:[0-9]{2}:[0-9]{2})') AS open_time,
    CASE
        WHEN NULLIF(btrim(COALESCE(o.main_dep::text, '')), '') IS NOT NULL
            THEN lpad(btrim(o.main_dep::text), 3, '0')
        ELSE ''
    END AS main_dep,
    COALESCE(NULLIF(btrim(k.department::text), ''), 'ไม่ระบุแผนก') AS main_department
FROM ovst o
LEFT JOIN kskdepartment k
    ON lpad(btrim(COALESCE(k.depcode::text, '')), 3, '0') = lpad(btrim(COALESCE(o.main_dep::text, '')), 3, '0')
WHERE o.vn = :vn
LIMIT 1
SQL
            , ['vn' => $vn]);

        if (!$visitRow) {
            return null;
        }

        $serviceRows = $db->select(<<<'SQL'
SELECT
    ost.ovst_service_time_id AS event_id,
    CASE
        WHEN NULLIF(btrim(COALESCE(ost.depcode::text, '')), '') IS NOT NULL
            THEN lpad(btrim(ost.depcode::text), 3, '0')
        ELSE ''
    END AS depcode,
    COALESCE(NULLIF(btrim(k.department::text), ''), 'แผนก ' || lpad(btrim(COALESCE(ost.depcode::text, '')), 3, '0'), 'ไม่ระบุแผนก') AS department,
    UPPER(btrim(COALESCE(ost.ovst_service_time_type_code::text, ''))) AS type_code,
    to_char(ost.service_begin_datetime::timestamp, 'YYYY-MM-DD HH24:MI:SS') AS service_begin_datetime,
    CASE
        WHEN ost.service_end_datetime IS NOT NULL
            THEN to_char(ost.service_end_datetime::timestamp, 'YYYY-MM-DD HH24:MI:SS')
    END AS service_end_datetime,
    ost.service_time_second
FROM ovst_service_time ost
LEFT JOIN kskdepartment k
    ON lpad(btrim(COALESCE(k.depcode::text, '')), 3, '0') = lpad(btrim(COALESCE(ost.depcode::text, '')), 3, '0')
WHERE ost.vn = :vn
  AND ost.service_begin_datetime IS NOT NULL
ORDER BY ost.service_begin_datetime ASC, ost.ovst_service_time_id ASC
SQL
            , ['vn' => $vn]);

        $hasFinance = false;
        foreach ($serviceRows as $sr) {
            $tc = strtoupper(trim((string) ($sr->type_code ?? '')));
            $dc = (string) ($sr->depcode ?? '');
            if ($tc === 'OPD-FINANCE' || in_array($dc, ['007', '039'], true)) {
                $hasFinance = true;
                break;
            }
        }

        $rawEvents = [];
        foreach ($serviceRows as $sr) {
            $rawEvents[] = [
                'source' => 'ovst_service_time',
                'depcode' => (string) ($sr->depcode ?? ''),
                'department' => (string) ($sr->department ?? 'ไม่ระบุแผนก'),
                'type_code' => (string) ($sr->type_code ?? ''),
                'service_begin_datetime' => (string) $sr->service_begin_datetime,
                'service_end_datetime' => $sr->service_end_datetime !== null ? (string) $sr->service_end_datetime : null,
                'service_time_second' => $sr->service_time_second !== null ? (int) $sr->service_time_second : null,
            ];
        }

        if (!$hasFinance) {
            $rcptRow = $db->selectOne(<<<'SQL'
SELECT
    to_char(
        COALESCE(
            CASE
                WHEN rp.bill_date_time IS NOT NULL
                     AND btrim(rp.bill_date_time::text) ~ '^[0-9]{4}-[0-9]{2}-[0-9]{2}[ T][0-9]{1,2}:[0-9]{2}'
                    THEN btrim(rp.bill_date_time::text)::timestamp
            END,
            CASE
                WHEN rp.bill_date IS NOT NULL
                     AND btrim(rp.bill_date::text) ~ '^[0-9]{4}-[0-9]{2}-[0-9]{2}'
                     AND substring(rp.bill_time::text FROM '([0-9]{1,2}:[0-9]{2}:[0-9]{2})') IS NOT NULL
                    THEN rp.bill_date::date + substring(rp.bill_time::text FROM '([0-9]{1,2}:[0-9]{2}:[0-9]{2})')::time
            END
        ),
        'YYYY-MM-DD HH24:MI:SS'
    ) AS bill_datetime
FROM rcpt_print rp
WHERE rp.vn = :vn
ORDER BY bill_datetime ASC NULLS LAST
LIMIT 1
SQL
                , ['vn' => $vn]);

            if ($rcptRow && !empty($rcptRow->bill_datetime)) {
                $rawEvents[] = [
                    'source' => 'rcpt_print',
                    'depcode' => '007',
                    'department' => 'ห้องการเงิน',
                    'type_code' => 'OPD-FINANCE',
                    'service_begin_datetime' => (string) $rcptRow->bill_datetime,
                    'service_end_datetime' => (string) $rcptRow->bill_datetime,
                    'service_time_second' => 0,
                ];
            }
        }

        $labRows = $db->select(<<<'SQL'
SELECT
    CASE
        WHEN lh.order_date IS NOT NULL
             AND substring(lh.order_time::text FROM '([0-9]{1,2}:[0-9]{2}:[0-9]{2})') IS NOT NULL
            THEN to_char(lh.order_date::date + substring(lh.order_time::text FROM '([0-9]{1,2}:[0-9]{2}:[0-9]{2})')::time, 'YYYY-MM-DD HH24:MI:SS')
    END AS order_datetime,
    CASE
        WHEN lh.receive_date IS NOT NULL
             AND substring(lh.receive_time::text FROM '([0-9]{1,2}:[0-9]{2}:[0-9]{2})') IS NOT NULL
            THEN to_char(lh.receive_date::date + substring(lh.receive_time::text FROM '([0-9]{1,2}:[0-9]{2}:[0-9]{2})')::time, 'YYYY-MM-DD HH24:MI:SS')
    END AS receive_datetime,
    CASE
        WHEN lh.report_date IS NOT NULL
             AND substring(lh.report_time::text FROM '([0-9]{1,2}:[0-9]{2}:[0-9]{2})') IS NOT NULL
            THEN to_char(lh.report_date::date + substring(lh.report_time::text FROM '([0-9]{1,2}:[0-9]{2}:[0-9]{2})')::time, 'YYYY-MM-DD HH24:MI:SS')
    END AS report_datetime
FROM lab_head lh
WHERE lh.vn = :vn
ORDER BY order_datetime ASC NULLS LAST
SQL
            , ['vn' => $vn]);

        $rawLabs = array_map(static fn ($r) => (array) $r, $labRows);

        return $this->buildVisitTimelinePayload((array) $visitRow, $rawEvents, $rawLabs);
    }

    public function buildVisitTimelinePayload(array $visitRow, array $rawEvents, array $rawLabs): array
    {
        $vstDate = (string) ($visitRow['vstdate'] ?? '');
        $openTime = (string) ($visitRow['open_time'] ?? '00:00:00');
        $openTs = $this->parseTimestamp($vstDate !== '' ? "{$vstDate} {$openTime}" : null);

        usort($rawEvents, static function (array $a, array $b): int {
            return strcmp((string) ($a['service_begin_datetime'] ?? ''), (string) ($b['service_begin_datetime'] ?? ''));
        });

        // Detect anchor timestamps to flag ALL retroactive / batch logging (billing, late rx dispense, post-doctor audit edits, cross-day edits).
        $rxDispenseEndTs = null;
        $firstDoctorEndTs = null;
        $firstFinanceEndTs = null;
        $firstRxEntryEndTs = null;
        foreach ($rawEvents as $evCheck) {
            $bStr = (string) ($evCheck['service_begin_datetime'] ?? '');
            if ($bStr === '') {
                continue;
            }
            $tcCheck = strtoupper(trim((string) ($evCheck['type_code'] ?? $evCheck['ovst_service_time_type_code'] ?? '')));
            $dcCheck = $this->padDepcode((string) ($evCheck['depcode'] ?? ''));
            $tCheck = $this->computeEventTiming(
                $bStr,
                $evCheck['service_end_datetime'] ?? null,
                isset($evCheck['service_time_second']) ? (int) $evCheck['service_time_second'] : null
            );
            $effEnd = $tCheck['effective_end_ts'];
            if ($effEnd === null) {
                continue;
            }
            if ($tcCheck === 'OPD-RX-DISPENSE' && ($rxDispenseEndTs === null || $effEnd > $rxDispenseEndTs)) {
                $rxDispenseEndTs = $effEnd;
            }
            if (($tcCheck === 'OPD-DOCTOR' || $dcCheck === '009') && ($firstDoctorEndTs === null || $effEnd < $firstDoctorEndTs)) {
                $firstDoctorEndTs = $effEnd;
            }
            if (($tcCheck === 'OPD-FINANCE' || in_array($dcCheck, ['007', '039'], true)) && ($firstFinanceEndTs === null || $effEnd < $firstFinanceEndTs)) {
                $firstFinanceEndTs = $effEnd;
            }
            if ($tcCheck === 'OPD-RX-ENTRY' && ($firstRxEntryEndTs === null || $effEnd < $firstRxEntryEndTs)) {
                $firstRxEntryEndTs = $effEnd;
            }
        }

        $steps = [];
        $prevEndTs = $openTs;
        $rawPrevEndTs = null;
        $lastEndTs = $openTs;
        $stepIndex = 0;

        foreach ($rawEvents as $ev) {
            $beginStr = (string) ($ev['service_begin_datetime'] ?? '');
            if ($beginStr === '') {
                continue;
            }
            $timing = $this->computeEventTiming(
                $beginStr,
                $ev['service_end_datetime'] ?? null,
                isset($ev['service_time_second']) ? (int) $ev['service_time_second'] : null
            );

            $stepIndex++;
            $typeCode = strtoupper(trim((string) ($ev['type_code'] ?? $ev['ovst_service_time_type_code'] ?? '')));
            $depCode = $this->padDepcode((string) ($ev['depcode'] ?? ''));

            $isBatchBilling = ($typeCode === 'OPD-FINANCE' || in_array($depCode, ['007', '039'], true))
                && $rxDispenseEndTs !== null
                && $timing['begin_ts'] !== null
                && ($timing['begin_ts'] - $rxDispenseEndTs) > 1800;

            $isRetroactiveRx = in_array($typeCode, ['OPD-RX-DISPENSE', 'OPD-RX-CHECK'], true)
                && $timing['begin_ts'] !== null
                && (
                    ($firstFinanceEndTs !== null && ($timing['begin_ts'] - $firstFinanceEndTs) > 3600)
                    || ($firstRxEntryEndTs !== null && ($timing['begin_ts'] - $firstRxEntryEndTs) > 9000)
                );

            $isPostDoctorLateLog = $rawPrevEndTs !== null
                && $timing['begin_ts'] !== null
                && ($timing['begin_ts'] - $rawPrevEndTs) > 7200
                && (
                    ($firstDoctorEndTs !== null && $timing['begin_ts'] > $firstDoctorEndTs)
                    || ($firstFinanceEndTs !== null && $timing['begin_ts'] > $firstFinanceEndTs)
                    || ($rxDispenseEndTs !== null && $timing['begin_ts'] > $rxDispenseEndTs)
                );

            $isAuditAnomaly = ($openTs !== null && $timing['begin_ts'] !== null && (
                $timing['begin_ts'] < ($openTs - 300)
                || (
                    date('Y-m-d', $timing['begin_ts']) > date('Y-m-d', $openTs)
                    && ($timing['begin_ts'] - $openTs) > 14400
                )
            )) || $isRetroactiveRx || $isPostDoctorLateLog;

            $excludedFromTotal = $isBatchBilling || $isAuditAnomaly;
            $waitBefore = null;
            if (!$excludedFromTotal && $prevEndTs !== null && $timing['begin_ts'] !== null) {
                $waitBefore = round(($timing['begin_ts'] - $prevEndTs) / 60.0, 2);
            }

            $steps[] = [
                'step' => $stepIndex,
                'source' => (string) ($ev['source'] ?? 'ovst_service_time'),
                'depcode' => (string) ($ev['depcode'] ?? ''),
                'department' => (string) ($ev['department'] ?? 'ไม่ระบุแผนก'),
                'type_code' => $typeCode,
                'type_label' => $this->resolveTypeLabel($typeCode),
                'begin_time' => $timing['begin_ts'] !== null ? $this->formatTime($timing['begin_ts']) : '-',
                'end_time' => $timing['effective_end_ts'] !== null ? $this->formatTime($timing['effective_end_ts']) : '-',
                'wait_before_min' => $waitBefore,
                'service_min' => round($timing['service_min'], 2),
                'wait_severity' => $this->classifySeverity($waitBefore, 'wait_between_points'),
                'is_batch_billing' => $isBatchBilling,
                'is_audit_anomaly' => $isAuditAnomaly,
                'is_retroactive_rx' => $isRetroactiveRx,
            ];

            if ($timing['effective_end_ts'] !== null) {
                $rawPrevEndTs = $timing['effective_end_ts'];
            }
            if (!$excludedFromTotal && $timing['effective_end_ts'] !== null) {
                $prevEndTs = $timing['effective_end_ts'];
                if ($lastEndTs === null || $timing['effective_end_ts'] > $lastEndTs) {
                    $lastEndTs = $timing['effective_end_ts'];
                }
            }
        }

        $labs = [];
        foreach ($rawLabs as $lr) {
            $orderTs = $this->parseTimestamp($lr['order_datetime'] ?? null);
            $receiveTs = $this->parseTimestamp($lr['receive_datetime'] ?? null);
            $reportTs = $this->parseTimestamp($lr['report_datetime'] ?? null);

            $waitReceive = ($orderTs !== null && $receiveTs !== null)
                ? round(($receiveTs - $orderTs) / 60.0, 2)
                : null;
            $processReport = ($receiveTs !== null && $reportTs !== null)
                ? round(($reportTs - $receiveTs) / 60.0, 2)
                : null;
            $labTotal = ($orderTs !== null && $reportTs !== null)
                ? round(($reportTs - $orderTs) / 60.0, 2)
                : null;

            if ($reportTs !== null && ($lastEndTs === null || $reportTs > $lastEndTs)) {
                $lastEndTs = $reportTs;
            }

            $labs[] = [
                'order_time' => $orderTs !== null ? $this->formatTime($orderTs) : '-',
                'receive_time' => $receiveTs !== null ? $this->formatTime($receiveTs) : '-',
                'report_time' => $reportTs !== null ? $this->formatTime($reportTs) : '-',
                'wait_receive_min' => $waitReceive,
                'process_report_min' => $processReport,
                'total_min' => $labTotal,
            ];
        }

        $totalMin = ($openTs !== null && $lastEndTs !== null)
            ? round(($lastEndTs - $openTs) / 60.0, 2)
            : 0.0;

        return [
            'ok' => true,
            'visit' => [
                'visit_ref' => $this->maskVisitRef((string) ($visitRow['vn'] ?? '')),
                'oqueue' => (string) ($visitRow['oqueue'] ?? '-'),
                'vstdate_th' => (string) ($visitRow['vstdate_th'] ?? $this->formatThaiDate($vstDate)),
                'open_time' => $openTime !== '' ? $openTime : '-',
                'main_department' => (string) ($visitRow['main_department'] ?? 'ไม่ระบุแผนก'),
                'total_min' => $totalMin,
                'has_lab' => count($labs) > 0,
            ],
            'steps' => $steps,
            'labs' => $labs,
        ];
    }

    /**
     * Critical accuracy rule for HOSxP XE v4 `ovst_service_time`.
     * Prevents re-opened screens from inflating active service time or corrupting
     * subsequent wait times.
     */
    public function computeEventTiming(
        string $beginDatetime,
        ?string $endDatetime,
        ?int $serviceTimeSecond
    ): array {
        $beginTs = $this->parseTimestamp($beginDatetime);
        $endTs = $this->parseTimestamp($endDatetime);

        if ($beginTs === null) {
            return [
                'begin_ts' => null,
                'effective_end_ts' => null,
                'effective_end_datetime' => null,
                'service_min' => 0.0,
            ];
        }

        if ($serviceTimeSecond !== null && $serviceTimeSecond > 0) {
            $serviceMin = $serviceTimeSecond / 60.0;
            $cappedEnd = $beginTs + $serviceTimeSecond;
            $effectiveEndTs = $endTs !== null ? min($endTs, $cappedEnd) : $cappedEnd;
        } else {
            if ($endTs !== null && $endTs >= $beginTs) {
                $effectiveEndTs = $endTs;
                $serviceMin = ($endTs - $beginTs) / 60.0;
            } else {
                $effectiveEndTs = $beginTs;
                $serviceMin = 0.0;
            }
        }

        return [
            'begin_ts' => $beginTs,
            'effective_end_ts' => $effectiveEndTs,
            'effective_end_datetime' => $this->formatTimestamp($effectiveEndTs),
            'service_min' => round($serviceMin, 4),
        ];
    }

    public function classifySeverity(?float $minutes, string $slaGroup = 'wait_between_points'): string
    {
        if ($minutes === null || $minutes < 0) {
            return 'ok';
        }

        $sla = $this->getSlaConfig();
        $thresholds = $sla[$slaGroup] ?? $sla['wait_between_points'] ?? ['ok' => 15, 'warn' => 30];
        $okMax = (float) ($thresholds['ok'] ?? 15);
        $warnMax = (float) ($thresholds['warn'] ?? 30);

        if ($minutes <= $okMax) {
            return 'ok';
        }
        if ($minutes <= $warnMax) {
            return 'warn';
        }

        return 'critical';
    }

    public function resolveDepartmentGroup(string $depcode): string
    {
        $code = $this->padDepcode($depcode);
        $groups = $this->config['department_groups'] ?? [];
        foreach ($groups as $groupName => $codes) {
            if (is_array($codes) && in_array($code, $codes, true)) {
                return (string) $groupName;
            }
        }

        return (string) ($this->config['default_group'] ?? 'main_opd');
    }

    public function resolveGroupLabel(string $group): string
    {
        $labels = $this->config['group_labels'] ?? [];

        return (string) ($labels[$group] ?? 'OPD หลัก');
    }

    public function resolveTypeLabel(string $typeCode): string
    {
        $code = strtoupper(trim($typeCode));
        $labels = $this->config['type_labels'] ?? [];
        if (isset($labels[$code])) {
            return (string) $labels[$code];
        }

        return $code !== '' ? $code : 'บริการทั่วไป';
    }

    public function resolveNodeId(string $depcode, string $typeCode = ''): string
    {
        $dep = $this->padDepcode($depcode);
        $tc = strtoupper(trim($typeCode));

        $opdAllowed = array_map(
            fn ($c): string => $this->padDepcode((string) $c),
            (array) ($this->config['opd_allowed_depcodes'] ?? ['006', '031', '024', '026', '027', '038', '041', '042', '040', '043', '001', '017', '009', '008', '007', '039', '010', '034', '046'])
        );
        $excludedOneStopTypes = array_map(
            static fn ($c): string => strtoupper(trim((string) $c)),
            (array) ($this->config['excluded_one_stop_type_codes'] ?? ['OPD-ER', 'OPD-DENTAL', 'OPD-PCU'])
        );

        if (in_array($tc, $excludedOneStopTypes, true) || ($dep !== '' && !in_array($dep, $opdAllowed, true))) {
            return 'one_stop_' . ($dep !== '' ? $dep : 'other');
        }

        if ($tc === 'OPD-NEW-VISIT' || $dep === '006') {
            return 'open_visit';
        }
        if (in_array($tc, ['OPD-RX-ENTRY', 'OPD-RX-CHECK', 'OPD-RX-DISPENSE'], true) || in_array($dep, ['010', '034'], true)) {
            return 'pharmacy';
        }
        if ($tc === 'OPD-FINANCE' || in_array($dep, ['007', '039'], true)) {
            return 'finance';
        }
        if (in_array($dep, ['008', '046'], true)) {
            return 'post_doctor';
        }
        if (in_array($dep, ['001', '017'], true)) {
            return 'lab';
        }
        if (in_array($dep, ['031', '024', '026', '027', '038', '041', '042', '040', '043'], true)) {
            return 'screen';
        }
        if ($dep === '009') {
            return 'doctor';
        }
        if ($tc === 'OPD-SCREEN') {
            return 'screen';
        }
        if ($tc === 'OPD-DOCTOR') {
            return 'doctor';
        }

        return 'screen';
    }

    /**
     * Pure report assembler. Accepts either flat PG rows (`[{section, payload}]`)
     * or a pre-grouped associative array of sections.
     */
    public function buildReportFromQueryResults(
        array $queryResults,
        array $filters,
        ?string $updatedAt = null
    ): array {
        $sections = $this->unpackQuerySections($queryResults);
        $tz = new DateTimeZone($this->timezone);
        $updatedAt = $updatedAt ?? (new DateTimeImmutable('now', $tz))->format('d/m/Y H:i:s');

        $bucketMinutes = (int) ($filters['bucket_minutes'] ?? 60);
        $rawSummary = $sections['summary'] ?? [];
        $visitCount = (int) ($rawSummary['visit_count'] ?? 0);
        $totalSamples = (int) ($rawSummary['total_samples'] ?? 0);
        $validTimedVisits = isset($rawSummary['valid_timed_visits'])
            ? (int) $rawSummary['valid_timed_visits']
            : $totalSamples;
        $timedCoveragePct = $visitCount > 0 ? round(($validTimedVisits * 100.0) / $visitCount, 2) : 0.0;
        $targetTotalMin = (float) ($this->getSlaConfig()['total_visit']['target'] ?? 120);
        $within60Count = (int) ($rawSummary['within_60_count'] ?? 0);
        $within90Count = (int) ($rawSummary['within_90_count'] ?? 0);
        $over90Count = (int) ($rawSummary['over_90_count'] ?? 0);
        $band61To90Count = isset($rawSummary['band_61_90_count'])
            ? (int) $rawSummary['band_61_90_count']
            : max(0, $within90Count - $within60Count);
        $within120Count = isset($rawSummary['within_120_count'])
            ? (int) $rawSummary['within_120_count']
            : $within90Count;
        $over120Count = isset($rawSummary['over_120_count'])
            ? (int) $rawSummary['over_120_count']
            : max(0, $totalSamples - $within120Count);
        $band91To120Count = isset($rawSummary['band_91_120_count'])
            ? (int) $rawSummary['band_91_120_count']
            : max(0, $within120Count - $within90Count);
        $band121To150Count = isset($rawSummary['band_121_150_count'])
            ? (int) $rawSummary['band_121_150_count']
            : 0;
        $over150Count = isset($rawSummary['over_150_count'])
            ? (int) $rawSummary['over_150_count']
            : max(0, $over120Count - $band121To150Count);

        $within60Pct = $totalSamples > 0 ? round(($within60Count * 100.0) / $totalSamples, 2) : 0.0;
        $band61To90Pct = $totalSamples > 0 ? round(($band61To90Count * 100.0) / $totalSamples, 2) : 0.0;
        $band91To120Pct = $totalSamples > 0 ? round(($band91To120Count * 100.0) / $totalSamples, 2) : 0.0;
        $within90Pct = $totalSamples > 0 ? round(($within90Count * 100.0) / $totalSamples, 2) : 0.0;
        $over90Pct = $totalSamples > 0 ? round(($over90Count * 100.0) / $totalSamples, 2) : 0.0;
        $within120Pct = $totalSamples > 0 ? round(($within120Count * 100.0) / $totalSamples, 2) : 0.0;
        $band121To150Pct = $totalSamples > 0 ? round(($band121To150Count * 100.0) / $totalSamples, 2) : 0.0;
        $over150Pct = $totalSamples > 0 ? round(($over150Count * 100.0) / $totalSamples, 2) : 0.0;
        $over120Pct = $totalSamples > 0 ? round(($over120Count * 100.0) / $totalSamples, 2) : 0.0;
        $avgTotalMin = round((float) ($rawSummary['avg_total_min'] ?? 0), 2);

        $rawRecon = is_array($rawSummary['reconciliation'] ?? null) ? $rawSummary['reconciliation'] : [];
        $exclOneStop = (int) ($rawRecon['excluded_one_stop'] ?? $rawSummary['excluded_one_stop_visits'] ?? 0);
        $exclAnnualBlood = (int) ($rawRecon['excluded_annual_blood'] ?? $rawSummary['excluded_annual_blood_visits'] ?? 0);
        $exclAdmit = (int) ($rawRecon['excluded_admit'] ?? 0);
        $exclEr = (int) ($rawRecon['excluded_er'] ?? 0);
        $exclCancelled = (int) ($rawRecon['excluded_cancelled'] ?? 0);
        $exclLeftWithoutSeen = (int) ($rawRecon['excluded_left_without_seen'] ?? 0);
        $exclAbnormalTotal = isset($rawRecon['excluded_abnormal_total'])
            ? (int) $rawRecon['excluded_abnormal_total']
            : (int) ($rawSummary['excluded_abnormal_visits'] ?? ($exclAdmit + $exclEr + $exclCancelled + $exclLeftWithoutSeen));
        $exclLunchBreak = (int) ($rawRecon['excluded_lunch_break'] ?? $rawSummary['excluded_lunch_break_visits'] ?? 0);
        $exclShortOrOutlier = isset($rawRecon['excluded_short_or_outlier_visits'])
            ? (int) $rawRecon['excluded_short_or_outlier_visits']
            : max(0, $visitCount - $validTimedVisits);
        $analyzedVisits = isset($rawRecon['analyzed_visits'])
            ? (int) $rawRecon['analyzed_visits']
            : $validTimedVisits;
        $rawTotalVisits = isset($rawRecon['raw_total_visits'])
            ? (int) $rawRecon['raw_total_visits']
            : ($visitCount + $exclOneStop + $exclAnnualBlood + $exclAbnormalTotal + $exclLunchBreak);
        $exclRetroactiveEvents = isset($rawRecon['excluded_retroactive_events'])
            ? (int) $rawRecon['excluded_retroactive_events']
            : ((int) ($rawSummary['excluded_batch_billing_events'] ?? 0) + (int) ($rawSummary['excluded_audit_events'] ?? 0));

        $reconciliation = [
            'raw_total_visits' => $rawTotalVisits,
            'excluded_one_stop' => $exclOneStop,
            'excluded_annual_blood' => $exclAnnualBlood,
            'excluded_admit' => $exclAdmit,
            'excluded_er' => $exclEr,
            'excluded_cancelled' => $exclCancelled,
            'excluded_left_without_seen' => $exclLeftWithoutSeen,
            'excluded_abnormal_total' => $exclAbnormalTotal,
            'excluded_lunch_break' => $exclLunchBreak,
            'excluded_short_or_outlier_visits' => $exclShortOrOutlier,
            'analyzed_visits' => $analyzedVisits,
            'excluded_retroactive_events' => $exclRetroactiveEvents,
        ];

        $summary = [
            'visit_count' => $visitCount,
            'patient_count' => (int) ($rawSummary['patient_count'] ?? 0),
            'department_count' => (int) ($rawSummary['department_count'] ?? 0),
            'lab_visit_count' => (int) ($rawSummary['lab_visit_count'] ?? 0),
            'xray_visit_count' => (int) ($rawSummary['xray_visit_count'] ?? 0),
            'target_total_min' => $targetTotalMin,
            'total_samples' => $totalSamples,
            'valid_timed_visits' => $validTimedVisits,
            'timed_coverage_pct' => $timedCoveragePct,
            'avg_total_min' => $avgTotalMin,
            'avg_vs_target_min' => $totalSamples > 0 ? round($avgTotalMin - $targetTotalMin, 2) : 0.0,
            'median_total_min' => round((float) ($rawSummary['median_total_min'] ?? 0), 2),
            'p90_total_min' => round((float) ($rawSummary['p90_total_min'] ?? 0), 2),
            'min_total_min' => round((float) ($rawSummary['min_total_min'] ?? 0), 2),
            'max_total_min' => round((float) ($rawSummary['max_total_min'] ?? 0), 2),
            'within_60_count' => $within60Count,
            'band_61_90_count' => $band61To90Count,
            'band_91_120_count' => $band91To120Count,
            'within_90_count' => $within90Count,
            'within_120_count' => $within120Count,
            'band_121_150_count' => $band121To150Count,
            'over_150_count' => $over150Count,
            'over_120_count' => $over120Count,
            'within_60_pct' => $within60Pct,
            'band_61_90_pct' => $band61To90Pct,
            'band_91_120_pct' => $band91To120Pct,
            'within_90_pct' => $within90Pct,
            'over_90_pct' => $over90Pct,
            'within_120_pct' => $within120Pct,
            'band_121_150_pct' => $band121To150Pct,
            'over_150_pct' => $over150Pct,
            'over_120_pct' => $over120Pct,
            'excluded_outlier_segments' => (int) ($rawSummary['excluded_outlier_segments'] ?? 0),
            'excluded_outlier_visits' => (int) ($rawSummary['excluded_outlier_visits'] ?? 0),
            'excluded_annual_blood_visits' => $exclAnnualBlood,
            'excluded_one_stop_visits' => $exclOneStop,
            'excluded_abnormal_visits' => $exclAbnormalTotal,
            'excluded_batch_billing_events' => (int) ($rawSummary['excluded_batch_billing_events'] ?? 0),
            'excluded_audit_events' => (int) ($rawSummary['excluded_audit_events'] ?? 0),
            'excluded_lunch_break_visits' => $exclLunchBreak,
            'reconciliation' => $reconciliation,
            'top_bottleneck' => [
                'label' => '-',
                'avg_min' => 0.0,
                'median_min' => 0.0,
                'p90_min' => 0.0,
                'count' => 0,
                'severity' => 'ok',
            ],
            'peak_slot' => [
                'slot' => '-',
                'label' => '-',
                'count' => 0,
                'avg_wait_min' => 0.0,
            ],
        ];

        $stages = $this->buildStages($sections['stages'] ?? []);
        $labDetail = $this->buildLabDetail($sections['lab_detail'] ?? []);
        $departments = $this->buildDepartments($sections['departments'] ?? []);
        $density = $this->buildDensityMatrix(
            $sections['density_wave'] ?? [],
            $sections['density_cells'] ?? [],
            $bucketMinutes
        );

        $peakWave = null;
        foreach ($density['hospital_wave'] as $w) {
            if ($w['visit_count'] <= 0 && $w['event_count'] <= 0) {
                continue;
            }
            if (
                $peakWave === null
                || $w['visit_count'] > $peakWave['visit_count']
                || ($w['visit_count'] === $peakWave['visit_count'] && $w['event_count'] > $peakWave['event_count'])
            ) {
                $peakWave = $w;
            }
        }
        if ($peakWave !== null) {
            $summary['peak_slot'] = [
                'slot' => $peakWave['slot'],
                'label' => $this->formatSlotRangeLabel($peakWave['slot'], $bucketMinutes),
                'count' => (int) $peakWave['visit_count'],
                'avg_wait_min' => round((float) $peakWave['avg_wait_min'], 2),
            ];
        }

        $excludeOneStop = (bool) ($filters['exclude_one_stop'] ?? true);
        $mindmap = $this->buildMindMap(
            $sections['nodes'] ?? [],
            $sections['node_sub_items'] ?? [],
            $sections['edges'] ?? [],
            $summary,
            $labDetail,
            $excludeOneStop
        );
        $bottlenecks = $this->buildBottlenecks($stages, $mindmap['edges']);
        $cohortMatrix = $this->buildCohortMatrix($sections['cohort_groups'] ?? []);
        $dataQuality = $this->buildDataQuality($sections['data_quality'] ?? [], $visitCount);
        $timePeriods = $this->buildTimePeriods($sections['time_periods'] ?? []);
        $trends = $this->buildTrends($sections['trend_daily'] ?? [], $sections['trend_weekly'] ?? []);

        if (!empty($bottlenecks)) {
            $top = $bottlenecks[0];
            $summary['top_bottleneck'] = [
                'label' => $top['label'],
                'avg_min' => $top['avg_min'],
                'median_min' => $top['median_min'],
                'p90_min' => $top['p90_min'],
                'count' => $top['visit_count'],
                'severity' => $top['severity'],
            ];
        }

        $filterDepartments = [];
        $seenFilterDep = [];
        foreach ($sections['filter_departments'] ?? [] as $fd) {
            $code = $this->padDepcode((string) ($fd['depcode'] ?? ''));
            if ($code === '' || isset($seenFilterDep[$code])) {
                continue;
            }
            $seenFilterDep[$code] = true;
            $filterDepartments[] = [
                'depcode' => $code,
                'department' => (string) ($fd['department'] ?? "แผนก {$code}"),
            ];
        }
        if (empty($filterDepartments) && !empty($departments)) {
            foreach ($departments as $d) {
                $filterDepartments[] = [
                    'depcode' => $d['depcode'],
                    'department' => $d['department'],
                ];
            }
        }
        usort($filterDepartments, static fn (array $a, array $b): int => strcmp($a['depcode'], $b['depcode']));

        return [
            'ok' => true,
            'filters' => [
                'start_date' => (string) ($filters['start_date'] ?? ''),
                'end_date' => (string) ($filters['end_date'] ?? ''),
                'time_window' => (string) ($filters['time_window'] ?? 'all'),
                'day_type' => (string) ($filters['day_type'] ?? 'all'),
                'visit_group' => (string) ($filters['visit_group'] ?? 'all'),
                'lab_filter' => (string) ($filters['lab_filter'] ?? 'all'),
                'depcode' => (string) ($filters['depcode'] ?? 'all'),
                'opd_only' => $excludeOneStop,
                'exclude_one_stop' => $excludeOneStop,
                'exclude_annual_blood' => (bool) ($filters['exclude_annual_blood'] ?? true),
                'exclude_abnormal' => (bool) ($filters['exclude_abnormal'] ?? true),
                'exclude_lunch_break' => (bool) ($filters['exclude_lunch_break'] ?? true),
                'only_lunch_break' => (bool) ($filters['only_lunch_break'] ?? false),
                'exclude_retroactive' => (bool) ($filters['exclude_retroactive'] ?? true),
                'include_outliers' => (bool) ($filters['include_outliers'] ?? false),
                'bucket_minutes' => $bucketMinutes,
                'min_valid_total_minutes' => (int) ($filters['min_valid_total_minutes'] ?? $this->minValidTotalMinutes),
                'max_segment_minutes' => (int) ($filters['max_segment_minutes'] ?? $this->maxSegmentMinutes),
                'updated_at' => $updatedAt,
            ],
            'sla' => $this->getSlaConfig(),
            'summary' => $summary,
            'cohort_matrix' => $cohortMatrix,
            'data_quality' => $dataQuality,
            'time_periods' => $timePeriods,
            'trends' => $trends,
            'stages' => $stages,
            'lab_detail' => $labDetail,
            'mindmap' => $mindmap,
            'departments' => $departments,
            'bottlenecks' => $bottlenecks,
            'density' => $density,
            'filter_options' => [
                'departments' => $filterDepartments,
            ],
        ];
    }

    public function buildStages(array $rawStages): array
    {
        $byKey = [];
        foreach ($rawStages as $row) {
            if (!is_array($row)) {
                continue;
            }
            $k = (string) ($row['key'] ?? '');
            if ($k !== '') {
                $byKey[$k] = $row;
            }
        }

        $out = [];
        foreach (self::STAGE_DEFINITIONS as $def) {
            $r = $byKey[$def['key']] ?? [];
            $visitCount = (int) ($r['visit_count'] ?? 0);
            $avgMin = round((float) ($r['avg_min'] ?? 0), 2);
            $out[] = [
                'key' => $def['key'],
                'label' => $def['label'],
                'category' => $def['category'],
                'visit_count' => $visitCount,
                'avg_min' => $avgMin,
                'median_min' => round((float) ($r['median_min'] ?? 0), 2),
                'p90_min' => round((float) ($r['p90_min'] ?? 0), 2),
                'min_min' => round((float) ($r['min_min'] ?? 0), 2),
                'max_min' => round((float) ($r['max_min'] ?? 0), 2),
                'severity' => $visitCount > 0
                    ? $this->classifySeverity($avgMin, $def['sla_group'])
                    : 'ok',
                'sla_group' => $def['sla_group'],
            ];
        }

        return $out;
    }

    public function buildLabDetail(array $rawLab): array
    {
        $waitReceive = $rawLab['wait_receive'] ?? [];
        $processReport = $rawLab['process_report'] ?? [];
        $totalTurnaround = $rawLab['total_turnaround'] ?? [];

        $totalAvg = round((float) ($totalTurnaround['avg_min'] ?? 0), 2);
        $totalCount = (int) ($totalTurnaround['count'] ?? 0);

        return [
            'visit_count' => (int) ($rawLab['visit_count'] ?? 0),
            'order_count' => (int) ($rawLab['order_count'] ?? 0),
            'wait_receive' => [
                'avg_min' => round((float) ($waitReceive['avg_min'] ?? 0), 2),
                'median_min' => round((float) ($waitReceive['median_min'] ?? 0), 2),
                'p90_min' => round((float) ($waitReceive['p90_min'] ?? 0), 2),
                'count' => (int) ($waitReceive['count'] ?? 0),
            ],
            'process_report' => [
                'avg_min' => round((float) ($processReport['avg_min'] ?? 0), 2),
                'median_min' => round((float) ($processReport['median_min'] ?? 0), 2),
                'p90_min' => round((float) ($processReport['p90_min'] ?? 0), 2),
                'count' => (int) ($processReport['count'] ?? 0),
            ],
            'total_turnaround' => [
                'avg_min' => $totalAvg,
                'median_min' => round((float) ($totalTurnaround['median_min'] ?? 0), 2),
                'p90_min' => round((float) ($totalTurnaround['p90_min'] ?? 0), 2),
                'count' => $totalCount,
                'severity' => $totalCount > 0
                    ? $this->classifySeverity($totalAvg, 'lab_turnaround')
                    : 'ok',
            ],
        ];
    }

    public function buildDepartments(array $rawDepartments): array
    {
        $departments = [];
        foreach ($rawDepartments as $row) {
            if (!is_array($row)) {
                continue;
            }
            $depcode = $this->padDepcode((string) ($row['depcode'] ?? ''));
            if ($depcode === '') {
                continue;
            }
            $group = $this->resolveDepartmentGroup($depcode);
            $avgWait = round((float) ($row['avg_wait_in_min'] ?? 0), 2);
            $avgTotal = round((float) ($row['avg_total_visit_min'] ?? 0), 2);
            $visitCount = (int) ($row['visit_count'] ?? 0);

            $sb = is_array($row['stage_breakdown'] ?? null) ? $row['stage_breakdown'] : [];
            $typeCodes = is_array($row['type_codes'] ?? null) ? array_values($row['type_codes']) : [];

            $deptSamples = (int) ($row['total_visit_samples'] ?? 0);
            $deptWithin120 = (int) ($row['within_120_count'] ?? 0);
            $deptOver120 = (int) ($row['over_120_count'] ?? 0);
            $deptWithin120Pct = $deptSamples > 0
                ? round(($deptWithin120 * 100.0) / $deptSamples, 2)
                : ($visitCount > 0 ? ($avgTotal <= 120.0 ? 100.0 : 0.0) : 0.0);

            $departments[] = [
                'depcode' => $depcode,
                'department' => (string) ($row['department'] ?? "แผนก {$depcode}"),
                'group' => $group,
                'group_label' => $this->resolveGroupLabel($group),
                'type_codes' => $typeCodes,
                'visit_count' => $visitCount,
                'event_count' => (int) ($row['event_count'] ?? 0),
                'avg_wait_in_min' => $avgWait,
                'median_wait_in_min' => round((float) ($row['median_wait_in_min'] ?? 0), 2),
                'p90_wait_in_min' => round((float) ($row['p90_wait_in_min'] ?? 0), 2),
                'avg_service_min' => round((float) ($row['avg_service_min'] ?? 0), 2),
                'median_service_min' => round((float) ($row['median_service_min'] ?? 0), 2),
                'p90_service_min' => round((float) ($row['p90_service_min'] ?? 0), 2),
                'avg_total_visit_min' => $avgTotal,
                'median_total_visit_min' => round((float) ($row['median_total_visit_min'] ?? 0), 2),
                'p90_total_visit_min' => round((float) ($row['p90_total_visit_min'] ?? 0), 2),
                'within_120_count' => $deptWithin120,
                'over_120_count' => $deptOver120,
                'within_120_pct' => $deptWithin120Pct,
                'total_visit_severity' => $visitCount > 0
                    ? $this->classifySeverity($avgTotal, 'total_visit')
                    : 'ok',
                'peak_slot' => (string) ($row['peak_slot'] ?? '-'),
                'peak_count' => (int) ($row['peak_count'] ?? 0),
                'severity' => $visitCount > 0
                    ? $this->classifySeverity($avgWait, 'wait_between_points')
                    : 'ok',
                'stage_breakdown' => [
                    'wait_open_to_screen' => round((float) ($sb['wait_open_to_screen'] ?? 0), 2),
                    'service_screen' => round((float) ($sb['service_screen'] ?? 0), 2),
                    'wait_to_doctor' => round((float) ($sb['wait_to_doctor'] ?? 0), 2),
                    'lab_turnaround' => round((float) ($sb['lab_turnaround'] ?? 0), 2),
                    'service_doctor' => round((float) ($sb['service_doctor'] ?? 0), 2),
                    'post_doctor' => round((float) ($sb['post_doctor'] ?? 0), 2),
                    'wait_and_finance' => round((float) ($sb['wait_and_finance'] ?? 0), 2),
                    'wait_and_rx' => round((float) ($sb['wait_and_rx'] ?? 0), 2),
                ],
            ];
        }

        usort($departments, static function (array $a, array $b): int {
            if ($b['visit_count'] !== $a['visit_count']) {
                return $b['visit_count'] <=> $a['visit_count'];
            }

            return strcmp($a['depcode'], $b['depcode']);
        });

        return $departments;
    }

    public function buildMindMap(
        array $rawNodes,
        array $rawSubItems,
        array $rawEdges,
        array $summary,
        array $labDetail,
        bool $excludeOneStop = true
    ): array {
        $totalVisits = max(0, (int) ($summary['visit_count'] ?? 0));
        $rawNodeMap = [];
        foreach ($rawNodes as $rn) {
            if (!is_array($rn)) {
                continue;
            }
            $id = (string) ($rn['node_id'] ?? $rn['id'] ?? '');
            if ($id !== '') {
                $rawNodeMap[$id] = $rn;
            }
        }

        $subItemsByNode = [];
        foreach ($rawSubItems as $si) {
            if (!is_array($si)) {
                continue;
            }
            $nid = (string) ($si['node_id'] ?? '');
            if ($nid === '') {
                continue;
            }
            $tc = strtoupper(trim((string) ($si['type_code'] ?? '')));
            $subItemsByNode[$nid][] = [
                'depcode' => (string) ($si['depcode'] ?? ''),
                'name' => (string) ($si['name'] ?? 'ไม่ระบุแผนก'),
                'type_code' => $tc,
                'type_label' => $this->resolveTypeLabel($tc),
                'visit_count' => (int) ($si['visit_count'] ?? 0),
                'avg_service_min' => round((float) ($si['avg_service_min'] ?? 0), 2),
                'median_service_min' => round((float) ($si['median_service_min'] ?? 0), 2),
                'p90_service_min' => round((float) ($si['p90_service_min'] ?? 0), 2),
                'avg_wait_in_min' => round((float) ($si['avg_wait_in_min'] ?? 0), 2),
            ];
        }

        foreach ($subItemsByNode as $nid => &$list) {
            usort($list, static fn (array $a, array $b): int => $b['visit_count'] <=> $a['visit_count']);
        }
        unset($list);

        $nodes = [];
        $nodeLabels = [];

        foreach (self::CANONICAL_NODES as $nodeId => $def) {
            $rn = $rawNodeMap[$nodeId] ?? [];
            $depcodes = is_array($rn['depcodes'] ?? null) && !empty($rn['depcodes'])
                ? array_values($rn['depcodes'])
                : $def['depcodes'];

            if ($nodeId === 'open_visit') {
                $visitCount = $totalVisits;
                $sharePct = $totalVisits > 0 ? 100.0 : 0.0;
                $avgService = round((float) ($rn['avg_service_min'] ?? 0), 2);
                $medService = round((float) ($rn['median_service_min'] ?? 0), 2);
                $p90Service = round((float) ($rn['p90_service_min'] ?? 0), 2);
                $avgWaitIn = round((float) ($rn['avg_wait_in_min'] ?? 0), 2);
                $medWaitIn = round((float) ($rn['median_wait_in_min'] ?? 0), 2);
                $p90WaitIn = round((float) ($rn['p90_wait_in_min'] ?? 0), 2);
                $avgTotalVisit = (float) ($summary['avg_total_min'] ?? 0);
                $peakSlot = (string) ($summary['peak_slot']['slot'] ?? '-');
                $severity = $totalVisits > 0
                    ? $this->classifySeverity($avgTotalVisit, 'total_visit')
                    : 'ok';
                $subItems = $subItemsByNode['open_visit'] ?? [];
            } elseif ($nodeId === 'lab') {
                $labVisits = max((int) ($labDetail['visit_count'] ?? 0), (int) ($rn['visit_count'] ?? 0));
                $visitCount = $labVisits;
                $sharePct = $totalVisits > 0 ? round(($visitCount * 100.0) / $totalVisits, 1) : 0.0;
                $avgService = round((float) ($labDetail['total_turnaround']['avg_min'] ?? $rn['avg_service_min'] ?? 0), 2);
                $medService = round((float) ($labDetail['total_turnaround']['median_min'] ?? $rn['median_service_min'] ?? 0), 2);
                $p90Service = round((float) ($labDetail['total_turnaround']['p90_min'] ?? $rn['p90_service_min'] ?? 0), 2);
                $avgWaitIn = round((float) ($labDetail['wait_receive']['avg_min'] ?? $rn['avg_wait_in_min'] ?? 0), 2);
                $medWaitIn = round((float) ($labDetail['wait_receive']['median_min'] ?? $rn['median_wait_in_min'] ?? 0), 2);
                $p90WaitIn = round((float) ($labDetail['wait_receive']['p90_min'] ?? $rn['p90_wait_in_min'] ?? 0), 2);
                $avgTotalVisit = round((float) ($rn['avg_total_visit_min'] ?? 0), 2);
                $peakSlot = (string) ($rn['peak_slot'] ?? '-');
                $severity = $visitCount > 0
                    ? $this->classifySeverity($avgService, 'lab_turnaround')
                    : 'ok';
                $subItems = [
                    [
                        'depcode' => 'LAB',
                        'name' => 'สั่งตรวจ → รับสิ่งส่งตรวจ',
                        'type_code' => 'LAB-RECEIVE',
                        'type_label' => 'รอรับสิ่งส่งตรวจ',
                        'visit_count' => (int) ($labDetail['wait_receive']['count'] ?? 0),
                        'avg_service_min' => round((float) ($labDetail['wait_receive']['avg_min'] ?? 0), 2),
                        'median_service_min' => round((float) ($labDetail['wait_receive']['median_min'] ?? 0), 2),
                        'p90_service_min' => round((float) ($labDetail['wait_receive']['p90_min'] ?? 0), 2),
                        'avg_wait_in_min' => 0.0,
                    ],
                    [
                        'depcode' => 'LAB',
                        'name' => 'รับสิ่งส่งตรวจ → รายงานผล',
                        'type_code' => 'LAB-PROCESS',
                        'type_label' => 'วิเคราะห์ / รายงานผล',
                        'visit_count' => (int) ($labDetail['process_report']['count'] ?? 0),
                        'avg_service_min' => round((float) ($labDetail['process_report']['avg_min'] ?? 0), 2),
                        'median_service_min' => round((float) ($labDetail['process_report']['median_min'] ?? 0), 2),
                        'p90_service_min' => round((float) ($labDetail['process_report']['p90_min'] ?? 0), 2),
                        'avg_wait_in_min' => 0.0,
                    ],
                    [
                        'depcode' => 'LAB',
                        'name' => 'รวมเวลาแลป (Order → Report)',
                        'type_code' => 'LAB-TOTAL',
                        'type_label' => 'รวมผลแลปทั้งหมด',
                        'visit_count' => (int) ($labDetail['total_turnaround']['count'] ?? 0),
                        'avg_service_min' => round((float) ($labDetail['total_turnaround']['avg_min'] ?? 0), 2),
                        'median_service_min' => round((float) ($labDetail['total_turnaround']['median_min'] ?? 0), 2),
                        'p90_service_min' => round((float) ($labDetail['total_turnaround']['p90_min'] ?? 0), 2),
                        'avg_wait_in_min' => 0.0,
                    ],
                ];
            } else {
                $visitCount = (int) ($rn['visit_count'] ?? 0);
                $sharePct = $totalVisits > 0 ? round(($visitCount * 100.0) / $totalVisits, 1) : 0.0;
                $avgService = round((float) ($rn['avg_service_min'] ?? 0), 2);
                $medService = round((float) ($rn['median_service_min'] ?? 0), 2);
                $p90Service = round((float) ($rn['p90_service_min'] ?? 0), 2);
                $avgWaitIn = round((float) ($rn['avg_wait_in_min'] ?? 0), 2);
                $medWaitIn = round((float) ($rn['median_wait_in_min'] ?? 0), 2);
                $p90WaitIn = round((float) ($rn['p90_wait_in_min'] ?? 0), 2);
                $avgTotalVisit = round((float) ($rn['avg_total_visit_min'] ?? 0), 2);
                $peakSlot = (string) ($rn['peak_slot'] ?? '-');
                $severity = $visitCount > 0
                    ? $this->classifySeverity($avgWaitIn, 'wait_between_points')
                    : 'ok';
                $subItems = $subItemsByNode[$nodeId] ?? [];
            }

            $nodes[] = [
                'id' => $nodeId,
                'code' => $def['code'],
                'label' => $def['label'],
                'sublabel' => $def['sublabel'],
                'lane' => $def['lane'],
                'order' => $def['order'],
                'visit_count' => $visitCount,
                'share_pct' => $sharePct,
                'avg_service_min' => $avgService,
                'median_service_min' => $medService,
                'p90_service_min' => $p90Service,
                'avg_wait_in_min' => $avgWaitIn,
                'median_wait_in_min' => $medWaitIn,
                'p90_wait_in_min' => $p90WaitIn,
                'avg_total_visit_min' => $avgTotalVisit,
                'peak_slot' => $peakSlot,
                'severity' => $severity,
                'depcodes' => $depcodes,
                'sub_items' => $subItems,
            ];
            $nodeLabels[$nodeId] = $def['label'];
        }

        // When exclude_one_stop is OFF, emit dynamic lane === 'one_stop' nodes for non-OPD points.
        if (!$excludeOneStop) {
            $oneStopOrder = 100;
            foreach ($rawNodeMap as $nodeId => $rn) {
                if (isset($nodeLabels[$nodeId]) || !str_starts_with($nodeId, 'one_stop_')) {
                    continue;
                }
                $visitCount = (int) ($rn['visit_count'] ?? 0);
                if ($visitCount <= 0) {
                    continue;
                }
                $depcodes = is_array($rn['depcodes'] ?? null) ? array_values($rn['depcodes']) : [];
                $code = $depcodes[0] ?? strtoupper(str_replace('one_stop_', '', $nodeId));
                $label = trim((string) ($rn['department_name'] ?? ''));
                if ($label === '') {
                    $label = "จุดบริการ {$code}";
                }
                $avgWaitIn = round((float) ($rn['avg_wait_in_min'] ?? 0), 2);
                $nodes[] = [
                    'id' => $nodeId,
                    'code' => $code,
                    'label' => $label,
                    'sublabel' => 'One-Stop / คลินิกเฉพาะทาง',
                    'lane' => 'one_stop',
                    'order' => $oneStopOrder++,
                    'visit_count' => $visitCount,
                    'share_pct' => $totalVisits > 0 ? round(($visitCount * 100.0) / $totalVisits, 1) : 0.0,
                    'avg_service_min' => round((float) ($rn['avg_service_min'] ?? 0), 2),
                    'median_service_min' => round((float) ($rn['median_service_min'] ?? 0), 2),
                    'p90_service_min' => round((float) ($rn['p90_service_min'] ?? 0), 2),
                    'avg_wait_in_min' => $avgWaitIn,
                    'median_wait_in_min' => round((float) ($rn['median_wait_in_min'] ?? 0), 2),
                    'p90_wait_in_min' => round((float) ($rn['p90_wait_in_min'] ?? 0), 2),
                    'avg_total_visit_min' => round((float) ($rn['avg_total_visit_min'] ?? 0), 2),
                    'peak_slot' => (string) ($rn['peak_slot'] ?? '-'),
                    'severity' => $this->classifySeverity($avgWaitIn, 'wait_between_points'),
                    'depcodes' => $depcodes,
                    'sub_items' => $subItemsByNode[$nodeId] ?? [],
                ];
                $nodeLabels[$nodeId] = $label;
            }
        }

        $edges = [];
        foreach ($rawEdges as $re) {
            if (!is_array($re)) {
                continue;
            }
            $from = (string) ($re['from'] ?? $re['from_node'] ?? '');
            $to = (string) ($re['to'] ?? $re['to_node'] ?? '');
            $count = (int) ($re['transition_count'] ?? 0);
            if ($from === '' || $to === '' || $from === $to || $count <= 0) {
                continue;
            }
            if (!isset($nodeLabels[$from]) || !isset($nodeLabels[$to])) {
                continue;
            }

            $avgWait = round((float) ($re['avg_wait_min'] ?? 0), 2);
            $slaGroup = ($from === 'lab' || $to === 'lab') ? 'wait_between_points' : 'wait_between_points';
            $edges[] = [
                'id' => "{$from}_to_{$to}",
                'from' => $from,
                'to' => $to,
                'label' => $nodeLabels[$from] . ' → ' . $nodeLabels[$to],
                'transition_count' => $count,
                'share_pct' => $totalVisits > 0 ? round(($count * 100.0) / $totalVisits, 1) : 0.0,
                'avg_wait_min' => $avgWait,
                'median_wait_min' => round((float) ($re['median_wait_min'] ?? 0), 2),
                'p90_wait_min' => round((float) ($re['p90_wait_min'] ?? 0), 2),
                'severity' => $this->classifySeverity($avgWait, $slaGroup),
            ];
        }

        usort($edges, static function (array $a, array $b): int {
            if ($b['transition_count'] !== $a['transition_count']) {
                return $b['transition_count'] <=> $a['transition_count'];
            }

            return $b['avg_wait_min'] <=> $a['avg_wait_min'];
        });

        return [
            'nodes' => $nodes,
            'edges' => $edges,
        ];
    }

    public function buildBottlenecks(array $stages, array $edges): array
    {
        $candidates = [];

        foreach ($stages as $s) {
            if ((int) ($s['visit_count'] ?? 0) <= 0 || (float) ($s['avg_min'] ?? 0) <= 0) {
                continue;
            }
            $category = (string) ($s['category'] ?? '');
            $key = (string) ($s['key'] ?? '');
            if ($category === 'wait' || $key === 'lab_total') {
                $candidates[] = [
                    'kind' => 'stage',
                    'key' => $key,
                    'label' => (string) $s['label'],
                    'visit_count' => (int) $s['visit_count'],
                    'avg_min' => round((float) $s['avg_min'], 2),
                    'median_min' => round((float) $s['median_min'], 2),
                    'p90_min' => round((float) $s['p90_min'], 2),
                    'severity' => (string) $s['severity'],
                ];
            }
        }

        foreach ($edges as $e) {
            if ((int) ($e['transition_count'] ?? 0) <= 0 || (float) ($e['avg_wait_min'] ?? 0) <= 0) {
                continue;
            }
            $candidates[] = [
                'kind' => 'transition',
                'key' => (string) $e['id'],
                'label' => 'รอยต่อ: ' . (string) $e['label'],
                'visit_count' => (int) $e['transition_count'],
                'avg_min' => round((float) $e['avg_wait_min'], 2),
                'median_min' => round((float) $e['median_wait_min'], 2),
                'p90_min' => round((float) $e['p90_wait_min'], 2),
                'severity' => (string) $e['severity'],
            ];
        }

        usort($candidates, static function (array $a, array $b): int {
            if ($b['avg_min'] !== $a['avg_min']) {
                return $b['avg_min'] <=> $a['avg_min'];
            }

            return $b['visit_count'] <=> $a['visit_count'];
        });

        $top = array_slice($candidates, 0, 10);
        foreach ($top as $idx => &$item) {
            $item = ['rank' => $idx + 1] + $item;
        }
        unset($item);

        return $top;
    }

    public function buildDensityMatrix(array $rawWave, array $rawCells, int $bucketMinutes = 60): array
    {
        $bucketMinutes = $bucketMinutes === 30 ? 30 : 60;

        $slotSet = [];
        for ($h = 6; $h <= 20; $h++) {
            $hh = str_pad((string) $h, 2, '0', STR_PAD_LEFT);
            $slotSet["{$hh}:00"] = true;
            if ($bucketMinutes === 30 && $h < 20) {
                $slotSet["{$hh}:30"] = true;
            }
        }

        $waveBySlot = [];
        foreach ($rawWave as $w) {
            if (!is_array($w) || empty($w['slot'])) {
                continue;
            }
            $slot = (string) $w['slot'];
            $slotSet[$slot] = true;
            $waveBySlot[$slot] = [
                'slot' => $slot,
                'visit_count' => (int) ($w['visit_count'] ?? 0),
                'event_count' => (int) ($w['event_count'] ?? 0),
                'avg_wait_min' => round((float) ($w['avg_wait_min'] ?? 0), 2),
            ];
        }

        $deptBuckets = [];
        foreach ($rawCells as $c) {
            if (!is_array($c) || empty($c['slot'])) {
                continue;
            }
            $depcode = $this->padDepcode((string) ($c['depcode'] ?? ''));
            if ($depcode === '') {
                continue;
            }
            $slot = (string) $c['slot'];
            $slotSet[$slot] = true;

            if (!isset($deptBuckets[$depcode])) {
                $deptBuckets[$depcode] = [
                    'depcode' => $depcode,
                    'department' => (string) ($c['department'] ?? "แผนก {$depcode}"),
                    'group' => $this->resolveDepartmentGroup($depcode),
                    'total_events' => 0,
                    'peak_slot' => '-',
                    'peak_count' => 0,
                    'cells' => [],
                ];
            }

            $count = (int) ($c['count'] ?? 0);
            $deptBuckets[$depcode]['total_events'] += $count;
            if (
                $count > $deptBuckets[$depcode]['peak_count']
                || ($count === $deptBuckets[$depcode]['peak_count'] && $count > 0 && strcmp($slot, $deptBuckets[$depcode]['peak_slot']) < 0)
            ) {
                $deptBuckets[$depcode]['peak_count'] = $count;
                $deptBuckets[$depcode]['peak_slot'] = $slot;
            }

            $deptBuckets[$depcode]['cells'][$slot] = [
                'count' => $count,
                'avg_wait_min' => round((float) ($c['avg_wait_min'] ?? 0), 2),
                'avg_service_min' => round((float) ($c['avg_service_min'] ?? 0), 2),
            ];
        }

        $slots = array_keys($slotSet);
        sort($slots);

        $hospitalWave = [];
        foreach ($slots as $slot) {
            $hospitalWave[] = $waveBySlot[$slot] ?? [
                'slot' => $slot,
                'visit_count' => 0,
                'event_count' => 0,
                'avg_wait_min' => 0.0,
            ];
        }

        $rows = array_values($deptBuckets);
        usort($rows, static function (array $a, array $b): int {
            if ($b['total_events'] !== $a['total_events']) {
                return $b['total_events'] <=> $a['total_events'];
            }

            return strcmp($a['depcode'], $b['depcode']);
        });

        return [
            'bucket_minutes' => $bucketMinutes,
            'slots' => $slots,
            'hospital_wave' => $hospitalWave,
            'rows' => $rows,
        ];
    }

    public function buildCohortMatrix(array $rawCohorts): array
    {
        $defs = [
            'walk_in_no_ancillary' => 'Walk-in ไม่มี Lab/X-Ray',
            'walk_in_with_ancillary' => 'Walk-in มี Lab/X-Ray',
            'appointed_no_ancillary' => 'ผู้ป่วยนัด ไม่มี Lab/X-Ray',
            'appointed_with_ancillary' => 'ผู้ป่วยนัด มี Lab/X-Ray',
        ];

        $byKey = [];
        foreach ($rawCohorts as $row) {
            if (!is_array($row)) {
                continue;
            }
            $k = (string) ($row['group_key'] ?? '');
            if ($k !== '') {
                $byKey[$k] = $row;
            }
        }

        $out = [];
        foreach ($defs as $key => $label) {
            $r = $byKey[$key] ?? [];
            $visitCount = (int) ($r['visit_count'] ?? 0);
            $validVisits = (int) ($r['valid_visits'] ?? 0);
            $within120 = (int) ($r['within_120_count'] ?? 0);
            $pass120Pct = isset($r['pass_120_pct'])
                ? round((float) $r['pass_120_pct'], 2)
                : ($validVisits > 0 ? round(($within120 * 100.0) / $validVisits, 2) : 0.0);

            $avgWaitScreen = round((float) ($r['avg_wait_screen_min'] ?? 0), 2);
            $avgWaitDoctor = round((float) ($r['avg_wait_doctor_min'] ?? 0), 2);
            $avgLab = round((float) ($r['avg_lab_min'] ?? 0), 2);
            $avgPharmacy = round((float) ($r['avg_pharmacy_min'] ?? 0), 2);

            $candidates = [
                'รอซักประวัติ' => $avgWaitScreen,
                'รอพบแพทย์' => $avgWaitDoctor,
                'ห้องยา' => $avgPharmacy,
            ];
            if (str_contains($key, 'with_ancillary') && $avgLab > 0) {
                $candidates['ห้องแลป'] = $avgLab;
            }

            $mainBottleneck = '-';
            $maxVal = 0.0;
            foreach ($candidates as $bnLabel => $bnVal) {
                if ($bnVal > $maxVal) {
                    $maxVal = $bnVal;
                    $mainBottleneck = $bnLabel;
                }
            }

            $out[] = [
                'group_key' => $key,
                'label' => $label,
                'visit_count' => $visitCount,
                'valid_visits' => $validVisits,
                'pass_120_pct' => $pass120Pct,
                'avg_total_min' => round((float) ($r['avg_total_min'] ?? 0), 2),
                'median_total_min' => round((float) ($r['median_total_min'] ?? 0), 2),
                'avg_wait_screen_min' => $avgWaitScreen,
                'avg_wait_doctor_min' => $avgWaitDoctor,
                'avg_pharmacy_min' => $avgPharmacy,
                'main_bottleneck' => $mainBottleneck,
            ];
        }

        return $out;
    }

    public function buildDataQuality(array $rawQuality, int $fallbackTotalVisits = 0): array
    {
        $totalVisits = isset($rawQuality['total_visits'])
            ? (int) $rawQuality['total_visits']
            : $fallbackTotalVisits;
        $screenCount = (int) ($rawQuality['screen_count'] ?? 0);
        $doctorCount = (int) ($rawQuality['doctor_count'] ?? 0);
        $exitCount = (int) ($rawQuality['exit_count'] ?? 0);
        $fullCount = (int) ($rawQuality['full_count'] ?? 0);

        $pctScreen = isset($rawQuality['pct_screen'])
            ? round((float) $rawQuality['pct_screen'], 2)
            : ($totalVisits > 0 ? round(($screenCount * 100.0) / $totalVisits, 2) : 0.0);
        $pctDoctor = isset($rawQuality['pct_doctor'])
            ? round((float) $rawQuality['pct_doctor'], 2)
            : ($totalVisits > 0 ? round(($doctorCount * 100.0) / $totalVisits, 2) : 0.0);
        $pctExit = isset($rawQuality['pct_exit'])
            ? round((float) $rawQuality['pct_exit'], 2)
            : ($totalVisits > 0 ? round(($exitCount * 100.0) / $totalVisits, 2) : 0.0);
        $fullPct = isset($rawQuality['full_completeness_pct'])
            ? round((float) $rawQuality['full_completeness_pct'], 2)
            : ($totalVisits > 0 ? round(($fullCount * 100.0) / $totalVisits, 2) : 0.0);

        $passes80 = $totalVisits > 0 && $fullPct >= 80.0;
        if ($totalVisits <= 0) {
            $statusLabel = 'ไม่มีข้อมูล';
        } elseif ($passes80) {
            $statusLabel = 'ผ่านเกณฑ์ สธ. (≥ 80%)';
        } else {
            $statusLabel = 'ต่ำกว่าเกณฑ์ สธ. (< 80%)';
        }

        return [
            'total_visits' => $totalVisits,
            'pct_screen' => $pctScreen,
            'pct_doctor' => $pctDoctor,
            'pct_exit' => $pctExit,
            'full_completeness_pct' => $fullPct,
            'passes_80_pct' => $passes80,
            'status_label' => $statusLabel,
        ];
    }

    public function buildTimePeriods(array $rawPeriods): array
    {
        $defs = [
            ['order' => 1, 'key' => 'early_morning', 'label' => 'เช้ามืด (< 08:00 น.)'],
            ['order' => 2, 'key' => 'morning_peak', 'label' => 'เช้าหลัก (08:00–10:59 น.)'],
            ['order' => 3, 'key' => 'late_morning', 'label' => 'ใกล้เที่ยง (11:00–12:59 น.)'],
            ['order' => 4, 'key' => 'afternoon', 'label' => 'บ่าย (13:00–15:59 น.)'],
            ['order' => 5, 'key' => 'after_hours', 'label' => 'นอกเวลา (≥ 16:00 น.)'],
        ];

        $byKey = [];
        foreach ($rawPeriods as $row) {
            if (!is_array($row)) {
                continue;
            }
            $k = (string) ($row['key'] ?? '');
            if ($k !== '') {
                $byKey[$k] = $row;
            }
        }

        $out = [];
        foreach ($defs as $def) {
            $r = $byKey[$def['key']] ?? [];
            $visitCount = (int) ($r['visit_count'] ?? 0);
            $validVisits = (int) ($r['valid_visits'] ?? 0);
            $within120 = (int) ($r['within_120_count'] ?? 0);
            $pass120Pct = isset($r['pass_120_pct'])
                ? round((float) $r['pass_120_pct'], 2)
                : ($validVisits > 0 ? round(($within120 * 100.0) / $validVisits, 2) : 0.0);

            $out[] = [
                'order' => $def['order'],
                'key' => $def['key'],
                'label' => $def['label'],
                'visit_count' => $visitCount,
                'valid_visits' => $validVisits,
                'pass_120_pct' => $pass120Pct,
                'avg_total_min' => round((float) ($r['avg_total_min'] ?? 0), 2),
                'median_total_min' => round((float) ($r['median_total_min'] ?? 0), 2),
            ];
        }

        return $out;
    }

    public function buildTrends(array $rawDaily, array $rawWeekly): array
    {
        $daily = [];
        foreach ($rawDaily as $row) {
            if (!is_array($row)) {
                continue;
            }
            $date = (string) ($row['date'] ?? '');
            if ($date === '') {
                continue;
            }
            $validVisits = (int) ($row['valid_visits'] ?? 0);
            $within120 = (int) ($row['within_120_count'] ?? 0);
            $pass120Pct = isset($row['pass_120_pct'])
                ? round((float) $row['pass_120_pct'], 2)
                : ($validVisits > 0 ? round(($within120 * 100.0) / $validVisits, 2) : 0.0);

            $daily[] = [
                'date' => $date,
                'date_th' => $this->formatThaiDate($date),
                'visit_count' => (int) ($row['visit_count'] ?? 0),
                'valid_visits' => $validVisits,
                'pass_120_pct' => $pass120Pct,
                'avg_total_min' => round((float) ($row['avg_total_min'] ?? 0), 2),
            ];
        }
        usort($daily, static fn (array $a, array $b): int => strcmp($a['date'], $b['date']));

        $weekly = [];
        foreach ($rawWeekly as $row) {
            if (!is_array($row)) {
                continue;
            }
            $yw = (string) ($row['year_week'] ?? '');
            if ($yw === '') {
                continue;
            }
            $validVisits = (int) ($row['valid_visits'] ?? 0);
            $within120 = (int) ($row['within_120_count'] ?? 0);
            $pass120Pct = isset($row['pass_120_pct'])
                ? round((float) $row['pass_120_pct'], 2)
                : ($validVisits > 0 ? round(($within120 * 100.0) / $validVisits, 2) : 0.0);

            $weekLabel = trim((string) ($row['week_label'] ?? ''));
            if ($weekLabel === '') {
                $wStart = (string) ($row['week_start'] ?? '');
                $wEnd = (string) ($row['week_end'] ?? '');
                if ($wStart !== '' && $wEnd !== '') {
                    $sShort = substr($this->formatThaiDate($wStart), 0, 5);
                    $eShort = substr($this->formatThaiDate($wEnd), 0, 5);
                    $weekLabel = "{$yw} ({$sShort}–{$eShort})";
                } else {
                    $weekLabel = $yw;
                }
            }

            $weekly[] = [
                'year_week' => $yw,
                'week_label' => $weekLabel,
                'visit_count' => (int) ($row['visit_count'] ?? 0),
                'valid_visits' => $validVisits,
                'pass_120_pct' => $pass120Pct,
                'avg_total_min' => round((float) ($row['avg_total_min'] ?? 0), 2),
            ];
        }
        usort($weekly, static fn (array $a, array $b): int => strcmp($a['year_week'], $b['year_week']));

        return [
            'daily' => $daily,
            'weekly' => $weekly,
        ];
    }

    /**
     * Pure PHP mirror of the PostgreSQL analytics pipeline for standalone unit tests
     * and offline verification against realistic HOSxP XE v4 mock fixtures.
     */
    public function analyzeRawData(
        array $visits,
        array $serviceEvents,
        array $labOrders = [],
        array $departmentCatalog = [],
        array $rawFilters = [],
        ?string $updatedAt = null
    ): array {
        $filters = $this->normalizeFilters($rawFilters);
        $excludeOneStop = (bool) $filters['exclude_one_stop'];
        $excludeAnnualBlood = (bool) $filters['exclude_annual_blood'];
        $excludeAbnormal = (bool) $filters['exclude_abnormal'];
        $onlyLunchBreak = (bool) ($filters['only_lunch_break'] ?? false);
        $excludeLunchBreak = $onlyLunchBreak ? false : (bool) $filters['exclude_lunch_break'];
        $excludeRetroactive = (bool) $filters['exclude_retroactive'];
        $includeOutliers = (bool) $filters['include_outliers'];
        $minValidTotalMin = (float) $filters['min_valid_total_minutes'];
        $maxMin = (float) $filters['max_segment_minutes'];
        $bucketMinutes = (int) $filters['bucket_minutes'];

        $deptNames = [];
        foreach ($departmentCatalog as $code => $item) {
            if (is_array($item)) {
                $dc = $this->padDepcode((string) ($item['depcode'] ?? $code));
                if ($dc !== '') {
                    $deptNames[$dc] = (string) ($item['department'] ?? "แผนก {$dc}");
                }
            } else {
                $dc = $this->padDepcode((string) $code);
                if ($dc !== '') {
                    $deptNames[$dc] = (string) $item;
                }
            }
        }

        // Group lab orders by vn.
        $labByVn = [];
        foreach ($labOrders as $lo) {
            $vn = (string) ($lo['vn'] ?? '');
            if ($vn === '') {
                continue;
            }
            $labByVn[$vn][] = $lo;
        }

        // Group service events by vn.
        $eventsByVn = [];
        foreach ($serviceEvents as $se) {
            $vn = (string) ($se['vn'] ?? '');
            if ($vn === '' || empty($se['service_begin_datetime'])) {
                continue;
            }
            $eventsByVn[$vn][] = $se;
        }

        // Filter visits with exact sequential reconciliation matching SQL context_visits -> filtered_visits.
        $filteredVisits = [];
        $rawTotalVisits = 0;
        $excludedOneStopVisits = 0;
        $excludedAnnualBloodVisits = 0;
        $excludedAdmitVisits = 0;
        $excludedErVisits = 0;
        $excludedCancelledVisits = 0;
        $excludedLeftWithoutSeenVisits = 0;
        $excludedAbnormalVisits = 0;
        $excludedBatchBillingEvents = 0;
        $excludedAuditEvents = 0;
        $excludedRetroactiveEvents = 0;
        $excludedLunchBreakVisits = 0;
        $annualBloodCodes = array_map(
            static fn ($c): string => trim((string) $c),
            (array) ($this->config['annual_blood_spclty_codes'] ?? ['31', '031'])
        );
        $opdAllowedDepcodes = array_map(
            fn ($c): string => $this->padDepcode((string) $c),
            (array) ($this->config['opd_allowed_depcodes'] ?? ['006', '031', '024', '026', '027', '038', '041', '042', '040', '043', '001', '017', '009', '008', '007', '039', '010', '034', '046'])
        );
        $excludedOneStopTypeCodes = array_map(
            static fn ($c): string => strtoupper(trim((string) $c)),
            (array) ($this->config['excluded_one_stop_type_codes'] ?? ['OPD-ER', 'OPD-DENTAL', 'OPD-PCU'])
        );
        foreach ($visits as $v) {
            $vn = (string) ($v['vn'] ?? '');
            $vstDate = (string) ($v['vstdate'] ?? '');
            $vstTime = $this->extractTimeString((string) ($v['vsttime'] ?? ''));
            if ($vn === '' || $vstDate === '' || $vstTime === null) {
                continue;
            }
            $openTs = $this->parseTimestamp("{$vstDate} {$vstTime}");
            if ($openTs === null) {
                continue;
            }
            if ($vstDate < $filters['start_date'] || $vstDate > $filters['end_date']) {
                continue;
            }
            if ($filters['time_window'] === '0700_1630' && ($vstTime < '07:00:00' || $vstTime > '16:30:00')) {
                continue;
            }
            if ($filters['time_window'] === 'office' && ($vstTime < '08:30:00' || $vstTime > '16:30:00')) {
                continue;
            }
            if ($filters['time_window'] === 'after_hours' && ($vstTime >= '08:30:00' && $vstTime <= '16:30:00')) {
                continue;
            }
            $isHoliday = (bool) ($v['is_holiday'] ?? $this->isWeekend($vstDate));
            if ($filters['day_type'] === 'workday' && $isHoliday) {
                continue;
            }
            if ($filters['day_type'] === 'holiday' && !$isHoliday) {
                continue;
            }
            $isAppointed = (bool) ($v['is_appointed'] ?? false);
            if ($filters['visit_group'] === 'appointed' && !$isAppointed) {
                continue;
            }
            if ($filters['visit_group'] === 'walk_in' && $isAppointed) {
                continue;
            }
            $hasLab = isset($labByVn[$vn]) && count($labByVn[$vn]) > 0;
            $hasXray = (bool) ($v['has_xray'] ?? false);
            $hasLabOrXray = $hasLab || $hasXray;
            if ($filters['lab_filter'] === 'with_lab' && !$hasLab) {
                continue;
            }
            if ($filters['lab_filter'] === 'without_lab' && $hasLab) {
                continue;
            }
            $mainDep = $this->padDepcode((string) ($v['main_dep'] ?? ''));
            if ($filters['depcode'] !== 'all') {
                $matchedDep = ($mainDep === $filters['depcode']);
                if (!$matchedDep) {
                    foreach ($eventsByVn[$vn] ?? [] as $se) {
                        if ($this->padDepcode((string) ($se['depcode'] ?? '')) === $filters['depcode']) {
                            $matchedDep = true;
                            break;
                        }
                    }
                }
                if (!$matchedDep) {
                    continue;
                }
            }

            // Passed context filters -> counted in raw_total_visits!
            $rawTotalVisits++;

            // Step 1: exclude_one_stop
            $isOneStopVisit = ($mainDep !== '' && !in_array($mainDep, $opdAllowedDepcodes, true));
            $hasOpdEvent = false;
            foreach ($eventsByVn[$vn] ?? [] as $se) {
                $evDep = $this->padDepcode((string) ($se['depcode'] ?? ''));
                $evType = strtoupper(trim((string) ($se['ovst_service_time_type_code'] ?? $se['type_code'] ?? '')));
                if (in_array($evType, $excludedOneStopTypeCodes, true)) {
                    $isOneStopVisit = true;
                }
                if ($evDep !== '' && !in_array($evDep, $opdAllowedDepcodes, true)) {
                    $isOneStopVisit = true;
                }
                if ($evDep !== '' && in_array($evDep, $opdAllowedDepcodes, true)) {
                    $hasOpdEvent = true;
                }
            }
            if (!in_array($mainDep, $opdAllowedDepcodes, true) && !$hasOpdEvent) {
                $isOneStopVisit = true;
            }
            if ($excludeOneStop && $isOneStopVisit) {
                $excludedOneStopVisits++;
                continue;
            }

            // Step 2: exclude_annual_blood
            $spcltyCode = trim((string) ($v['spclty'] ?? ''));
            $isAnnualBloodSpclty = $spcltyCode !== '' && in_array($spcltyCode, $annualBloodCodes, true);
            if ($excludeAnnualBlood && $isAnnualBloodSpclty) {
                $excludedAnnualBloodVisits++;
                continue;
            }

            // Step 3: exclude_abnormal (sequential non-overlapping: admit -> er -> cancelled -> left_without_seen)
            if ($excludeAbnormal) {
                $isAdmit = trim((string) ($v['an'] ?? '')) !== '' || (bool) ($v['is_admit'] ?? false);
                $isEr = (bool) ($v['is_er'] ?? false);
                $isCancelled = (bool) ($v['is_cancelled'] ?? false);
                $isLeftWithoutSeen = (bool) ($v['is_left_without_seen'] ?? false);
                if ($isAdmit) {
                    $excludedAdmitVisits++;
                    $excludedAbnormalVisits++;
                    continue;
                }
                if ($isEr) {
                    $excludedErVisits++;
                    $excludedAbnormalVisits++;
                    continue;
                }
                if ($isCancelled) {
                    $excludedCancelledVisits++;
                    $excludedAbnormalVisits++;
                    continue;
                }
                if ($isLeftWithoutSeen) {
                    $excludedLeftWithoutSeenVisits++;
                    $excludedAbnormalVisits++;
                    continue;
                }
            }

            $filteredVisits[$vn] = [
                'vn' => $vn,
                'patient_key' => (string) ($v['hn'] ?? $vn),
                'vstdate' => $vstDate,
                'open_time' => $vstTime,
                'open_ts' => $openTs,
                'open_slot' => $this->formatSlotFromTs($openTs, $bucketMinutes),
                'main_dep' => $mainDep,
                'is_appointed' => $isAppointed,
                'has_lab' => $hasLab,
                'has_xray' => $hasXray,
                'has_lab_or_xray' => $hasLabOrXray,
            ];
        }

        $patientKeys = [];
        $activeDepcodes = [];
        $excludedOutlierSegments = 0;
        $excludedOutlierVisits = 0;

        $stageSamples = [];
        $totalVisitVals = [];
        $within60 = 0;
        $band61To90 = 0;
        $band91To120 = 0;
        $within90 = 0;
        $over90 = 0;
        $within120 = 0;
        $band121To150 = 0;
        $over150 = 0;
        $over120 = 0;

        $labVisitCount = 0;
        $xrayVisitCount = 0;
        $labOrderCount = 0;
        $labWaitReceiveSamples = [];
        $labProcessReportSamples = [];
        $labTotalSamples = [];

        $cohortStats = [];
        $dqScreenCount = 0;
        $dqDoctorCount = 0;
        $dqExitCount = 0;
        $dqFullCount = 0;
        $periodStats = [];
        $dailyStats = [];
        $weeklyStats = [];

        $deptStats = [];
        $nodeStats = [];
        $nodeSubStats = [];
        $edgeStats = [];
        $waveVisits = [];
        $waveEvents = [];
        $densityCells = [];

        // Pre-filter visits overlapping the 12:00-13:00 lunch break (after ignoring retroactive billing/rx/audit logs when enabled).
        if ($excludeLunchBreak || $onlyLunchBreak) {
            $nonLunchVisits = [];
            foreach ($filteredVisits as $vn => $v) {
                $lunchStartTs = $this->parseTimestamp("{$v['vstdate']} 12:00:00");
                $lunchEndTs = $this->parseTimestamp("{$v['vstdate']} 13:00:00");
                if ($lunchStartTs === null || $lunchEndTs === null) {
                    $nonLunchVisits[$vn] = $v;
                    continue;
                }
                $evList = $eventsByVn[$vn] ?? [];
                usort($evList, static function (array $a, array $b): int {
                    return strcmp((string) ($a['service_begin_datetime'] ?? ''), (string) ($b['service_begin_datetime'] ?? ''));
                });
                $rxDisp = null;
                $firstDoc = null;
                $firstFin = null;
                $firstRxE = null;
                foreach ($evList as $ec) {
                    $tc = strtoupper(trim((string) ($ec['ovst_service_time_type_code'] ?? $ec['type_code'] ?? '')));
                    $dc = $this->padDepcode((string) ($ec['depcode'] ?? ''));
                    $t = $this->computeEventTiming((string) $ec['service_begin_datetime'], $ec['service_end_datetime'] ?? null, isset($ec['service_time_second']) ? (int) $ec['service_time_second'] : null);
                    $ee = $t['effective_end_ts'];
                    if ($ee === null) {
                        continue;
                    }
                    if ($tc === 'OPD-RX-DISPENSE' && ($rxDisp === null || $ee > $rxDisp)) {
                        $rxDisp = $ee;
                    }
                    if (($tc === 'OPD-DOCTOR' || $dc === '009') && ($firstDoc === null || $ee < $firstDoc)) {
                        $firstDoc = $ee;
                    }
                    if (($tc === 'OPD-FINANCE' || in_array($dc, ['007', '039'], true)) && ($firstFin === null || $ee < $firstFin)) {
                        $firstFin = $ee;
                    }
                    if ($tc === 'OPD-RX-ENTRY' && ($firstRxE === null || $ee < $firstRxE)) {
                        $firstRxE = $ee;
                    }
                }
                $realEndTs = $v['open_ts'];
                $rPrev = null;
                foreach ($evList as $ec) {
                    $dc = $this->padDepcode((string) ($ec['depcode'] ?? ''));
                    $tc = strtoupper(trim((string) ($ec['ovst_service_time_type_code'] ?? $ec['type_code'] ?? '')));
                    if ($excludeOneStop && ($dc === '' || !in_array($dc, $opdAllowedDepcodes, true) || in_array($tc, $excludedOneStopTypeCodes, true))) {
                        continue;
                    }
                    $t = $this->computeEventTiming((string) $ec['service_begin_datetime'], $ec['service_end_datetime'] ?? null, isset($ec['service_time_second']) ? (int) $ec['service_time_second'] : null);
                    if ($t['begin_ts'] === null) {
                        continue;
                    }
                    $thisPrev = $rPrev;
                    if ($t['effective_end_ts'] !== null) {
                        $rPrev = $t['effective_end_ts'];
                    }
                    if ($excludeRetroactive) {
                        $isBatch = ($tc === 'OPD-FINANCE' || in_array($dc, ['007', '039'], true)) && $rxDisp !== null && ($t['begin_ts'] - $rxDisp) > 1800;
                        $isRetro = in_array($tc, ['OPD-RX-DISPENSE', 'OPD-RX-CHECK'], true) && (($firstFin !== null && ($t['begin_ts'] - $firstFin) > 3600) || ($firstRxE !== null && ($t['begin_ts'] - $firstRxE) > 9000));
                        $isLate = $thisPrev !== null && ($t['begin_ts'] - $thisPrev) > 7200 && (($firstDoc !== null && $t['begin_ts'] > $firstDoc) || ($firstFin !== null && $t['begin_ts'] > $firstFin) || ($rxDisp !== null && $t['begin_ts'] > $rxDisp));
                        $isPreCross = $t['begin_ts'] < ($v['open_ts'] - 300) || (date('Y-m-d', $t['begin_ts']) > date('Y-m-d', $v['open_ts']) && ($t['begin_ts'] - $v['open_ts']) > 14400);
                        if ($isBatch || $isRetro || $isLate || $isPreCross) {
                            continue;
                        }
                    }
                    if ($t['effective_end_ts'] !== null && $t['effective_end_ts'] > $realEndTs) {
                        $realEndTs = $t['effective_end_ts'];
                    }
                }
                $isLunchOverlap = $v['open_ts'] < $lunchEndTs && ($v['open_ts'] >= $lunchStartTs || $realEndTs > $lunchStartTs);
                if ($onlyLunchBreak) {
                    if ($isLunchOverlap) {
                        $nonLunchVisits[$vn] = $v;
                    }
                    continue;
                }
                if ($isLunchOverlap) {
                    $excludedLunchBreakVisits++;
                    continue;
                }
                $nonLunchVisits[$vn] = $v;
            }
            $filteredVisits = $nonLunchVisits;
        }

        foreach ($filteredVisits as $vn => $v) {
            $patientKeys[$v['patient_key']] = true;
            $waveVisits[$v['open_slot']] = ($waveVisits[$v['open_slot']] ?? 0) + 1;
            if ($v['has_xray']) {
                $xrayVisitCount++;
            }

            // Process lab orders for this vn.
            $firstOrderTs = null;
            $firstReceiveTs = null;
            $lastReportTs = null;
            $vnLabWaitRec = [];
            $vnLabProcRep = [];
            $vnLabTotal = [];

            if ($v['has_lab']) {
                $labVisitCount++;
                foreach ($labByVn[$vn] as $lo) {
                    $labOrderCount++;
                    $oTs = $this->composeDateTime($lo['order_date'] ?? null, $lo['order_time'] ?? null);
                    $rTs = $this->composeDateTime($lo['receive_date'] ?? null, $lo['receive_time'] ?? null);
                    $pTs = $this->composeDateTime($lo['report_date'] ?? null, $lo['report_time'] ?? null);
                    if ($oTs !== null && ($firstOrderTs === null || $oTs < $firstOrderTs)) {
                        $firstOrderTs = $oTs;
                    }
                    if ($rTs !== null && ($firstReceiveTs === null || $rTs < $firstReceiveTs)) {
                        $firstReceiveTs = $rTs;
                    }
                    if ($pTs !== null && ($lastReportTs === null || $pTs > $lastReportTs)) {
                        $lastReportTs = $pTs;
                    }
                    if ($oTs !== null && $rTs !== null) {
                        $m = ($rTs - $oTs) / 60.0;
                        if ($includeOutliers || ($m >= 0 && $m <= $maxMin)) {
                            $vnLabWaitRec[] = $m;
                        }
                    }
                    if ($rTs !== null && $pTs !== null) {
                        $m = ($pTs - $rTs) / 60.0;
                        if ($includeOutliers || ($m >= 0 && $m <= $maxMin)) {
                            $vnLabProcRep[] = $m;
                        }
                    }
                    if ($oTs !== null && $pTs !== null) {
                        $m = ($pTs - $oTs) / 60.0;
                        if ($includeOutliers || ($m >= 0 && $m <= $maxMin)) {
                            $vnLabTotal[] = $m;
                        }
                    }
                }
            }

            $vnLabWaitRecAvg = !empty($vnLabWaitRec) ? array_sum($vnLabWaitRec) / count($vnLabWaitRec) : null;
            $vnLabProcRepAvg = !empty($vnLabProcRep) ? array_sum($vnLabProcRep) / count($vnLabProcRep) : null;
            $vnLabTotalVal = null;
            if ($firstOrderTs !== null && $lastReportTs !== null) {
                $m = ($lastReportTs - $firstOrderTs) / 60.0;
                if ($includeOutliers || ($m >= 0 && $m <= $maxMin)) {
                    $vnLabTotalVal = $m;
                }
            }
            if ($vnLabTotalVal === null && !empty($vnLabTotal)) {
                $vnLabTotalVal = array_sum($vnLabTotal) / count($vnLabTotal);
            }

            if ($vnLabWaitRecAvg !== null) {
                $labWaitReceiveSamples[] = $vnLabWaitRecAvg;
                $stageSamples['lab_wait_receive'][] = $vnLabWaitRecAvg;
            }
            if ($vnLabProcRepAvg !== null) {
                $labProcessReportSamples[] = $vnLabProcRepAvg;
                $stageSamples['lab_process_report'][] = $vnLabProcRepAvg;
            }
            if ($vnLabTotalVal !== null) {
                $labTotalSamples[] = $vnLabTotalVal;
                $stageSamples['lab_total'][] = $vnLabTotalVal;
            }

            // Process service events for this vn.
            $rawEvs = $eventsByVn[$vn] ?? [];
            usort($rawEvs, static function (array $a, array $b): int {
                $c = strcmp((string) ($a['service_begin_datetime'] ?? ''), (string) ($b['service_begin_datetime'] ?? ''));
                if ($c !== 0) {
                    return $c;
                }

                return ((int) ($a['ovst_service_time_id'] ?? 0)) <=> ((int) ($b['ovst_service_time_id'] ?? 0));
            });

            $cleanedEvents = [];
            $prevEndTs = $v['open_ts'];
            $hasOutlierSegment = false;
            $lastEventEndTs = null;

            $rxDispenseEndTs = null;
            $firstDoctorEndTs = null;
            $firstFinanceEndTs = null;
            $firstRxEntryEndTs = null;
            foreach ($rawEvs as $seCheck) {
                $tcCheck = strtoupper(trim((string) ($seCheck['ovst_service_time_type_code'] ?? $seCheck['type_code'] ?? '')));
                $dcCheck = $this->padDepcode((string) ($seCheck['depcode'] ?? ''));
                $tCheck = $this->computeEventTiming(
                    (string) $seCheck['service_begin_datetime'],
                    $seCheck['service_end_datetime'] ?? null,
                    isset($seCheck['service_time_second']) ? (int) $seCheck['service_time_second'] : null
                );
                $effEnd = $tCheck['effective_end_ts'];
                if ($effEnd === null) {
                    continue;
                }
                if ($tcCheck === 'OPD-RX-DISPENSE' && ($rxDispenseEndTs === null || $effEnd > $rxDispenseEndTs)) {
                    $rxDispenseEndTs = $effEnd;
                }
                if (($tcCheck === 'OPD-DOCTOR' || $dcCheck === '009') && ($firstDoctorEndTs === null || $effEnd < $firstDoctorEndTs)) {
                    $firstDoctorEndTs = $effEnd;
                }
                if (($tcCheck === 'OPD-FINANCE' || in_array($dcCheck, ['007', '039'], true)) && ($firstFinanceEndTs === null || $effEnd < $firstFinanceEndTs)) {
                    $firstFinanceEndTs = $effEnd;
                }
                if ($tcCheck === 'OPD-RX-ENTRY' && ($firstRxEntryEndTs === null || $effEnd < $firstRxEntryEndTs)) {
                    $firstRxEntryEndTs = $effEnd;
                }
            }

            $rawPrevEndTs = null;
            foreach ($rawEvs as $idx => $se) {
                $depcode = $this->padDepcode((string) ($se['depcode'] ?? ''));
                $typeCode = strtoupper(trim((string) ($se['ovst_service_time_type_code'] ?? $se['type_code'] ?? '')));
                if (
                    $excludeOneStop && (
                        $depcode === ''
                        || !in_array($depcode, $opdAllowedDepcodes, true)
                        || in_array($typeCode, $excludedOneStopTypeCodes, true)
                    )
                ) {
                    continue;
                }
                $timing = $this->computeEventTiming(
                    (string) $se['service_begin_datetime'],
                    $se['service_end_datetime'] ?? null,
                    isset($se['service_time_second']) ? (int) $se['service_time_second'] : null
                );
                if ($timing['begin_ts'] === null) {
                    continue;
                }
                $thisRawPrev = $rawPrevEndTs;
                if ($timing['effective_end_ts'] !== null) {
                    $rawPrevEndTs = $timing['effective_end_ts'];
                }
                if ($excludeRetroactive) {
                    $isBatch = ($typeCode === 'OPD-FINANCE' || in_array($depcode, ['007', '039'], true))
                        && $rxDispenseEndTs !== null
                        && ($timing['begin_ts'] - $rxDispenseEndTs) > 1800;
                    $isRetroRx = in_array($typeCode, ['OPD-RX-DISPENSE', 'OPD-RX-CHECK'], true)
                        && (
                            ($firstFinanceEndTs !== null && ($timing['begin_ts'] - $firstFinanceEndTs) > 3600)
                            || ($firstRxEntryEndTs !== null && ($timing['begin_ts'] - $firstRxEntryEndTs) > 9000)
                        );
                    $isPostDocLate = $thisRawPrev !== null
                        && ($timing['begin_ts'] - $thisRawPrev) > 7200
                        && (
                            ($firstDoctorEndTs !== null && $timing['begin_ts'] > $firstDoctorEndTs)
                            || ($firstFinanceEndTs !== null && $timing['begin_ts'] > $firstFinanceEndTs)
                            || ($rxDispenseEndTs !== null && $timing['begin_ts'] > $rxDispenseEndTs)
                        );
                    $isAudit = $timing['begin_ts'] < ($v['open_ts'] - 300)
                        || (
                            date('Y-m-d', $timing['begin_ts']) > date('Y-m-d', $v['open_ts'])
                            && ($timing['begin_ts'] - $v['open_ts']) > 14400
                        )
                        || $isRetroRx
                        || $isPostDocLate;

                    if ($isBatch || $isAudit) {
                        if ($isBatch) {
                            $excludedBatchBillingEvents++;
                        }
                        if ($isAudit) {
                            $excludedAuditEvents++;
                        }
                        $excludedRetroactiveEvents++;
                        continue;
                    }
                }

                $rawWait = ($timing['begin_ts'] - $prevEndTs) / 60.0;
                $rawSvc = $timing['service_min'];
                $isSegOutlier = !$includeOutliers && (
                    $rawWait < 0 || $rawWait > $maxMin || $rawSvc < 0 || $rawSvc > $maxMin
                );
                if ($isSegOutlier) {
                    $excludedOutlierSegments++;
                    $hasOutlierSegment = true;
                }

                $waitMin = ($includeOutliers || ($rawWait >= 0 && $rawWait <= $maxMin)) ? $rawWait : null;
                $svcMin = ($includeOutliers || ($rawSvc >= 0 && $rawSvc <= $maxMin)) ? $rawSvc : null;

                $nodeId = $this->resolveNodeId($depcode, $typeCode);
                $slot = $this->formatSlotFromTs($timing['begin_ts'], $bucketMinutes);
                $departmentName = $deptNames[$depcode] ?? (string) ($se['department'] ?? ($depcode !== '' ? "แผนก {$depcode}" : 'ไม่ระบุแผนก'));

                if ($depcode !== '') {
                    $activeDepcodes[$depcode] = true;
                }

                $cleanedEvents[] = [
                    'depcode' => $depcode,
                    'department' => $departmentName,
                    'type_code' => $typeCode,
                    'node_id' => $nodeId,
                    'begin_ts' => $timing['begin_ts'],
                    'effective_end_ts' => $timing['effective_end_ts'],
                    'wait_before_min' => $waitMin,
                    'service_min' => $svcMin,
                    'slot' => $slot,
                ];

                $prevEndTs = $timing['effective_end_ts'];
                if ($lastEventEndTs === null || $timing['effective_end_ts'] > $lastEventEndTs) {
                    $lastEventEndTs = $timing['effective_end_ts'];
                }

                if (!isset($waveEvents[$slot])) {
                    $waveEvents[$slot] = ['count' => 0, 'waits' => []];
                }
                $waveEvents[$slot]['count']++;
                if ($waitMin !== null) {
                    $waveEvents[$slot]['waits'][] = $waitMin;
                }

                if ($depcode !== '') {
                    $cellKey = "{$depcode}|{$slot}";
                    if (!isset($densityCells[$cellKey])) {
                        $densityCells[$cellKey] = [
                            'depcode' => $depcode,
                            'department' => $departmentName,
                            'slot' => $slot,
                            'count' => 0,
                            'waits' => [],
                            'services' => [],
                        ];
                    }
                    $densityCells[$cellKey]['count']++;
                    if ($waitMin !== null) {
                        $densityCells[$cellKey]['waits'][] = $waitMin;
                    }
                    if ($svcMin !== null) {
                        $densityCells[$cellKey]['services'][] = $svcMin;
                    }
                }
            }

            // Compute per-visit metrics for stages & breakdown.
            $endCandidate = $lastEventEndTs;
            if ($lastReportTs !== null && ($endCandidate === null || $lastReportTs > $endCandidate)) {
                $endCandidate = $lastReportTs;
            }
            $totalVisitMin = null;
            $isTotalOutlier = false;
            if ($endCandidate !== null) {
                $rawTotal = ($endCandidate - $v['open_ts']) / 60.0;
                if ($includeOutliers || ($rawTotal >= $minValidTotalMin && $rawTotal <= $maxMin)) {
                    $totalVisitMin = $rawTotal;
                } else {
                    $isTotalOutlier = true;
                }
            }
            if (!$includeOutliers && ($hasOutlierSegment || $isTotalOutlier)) {
                $excludedOutlierVisits++;
            }
            if ($totalVisitMin !== null) {
                $totalVisitVals[] = $totalVisitMin;
                $stageSamples['total_visit'][] = $totalVisitMin;
                if ($totalVisitMin <= 60.0) {
                    $within60++;
                } elseif ($totalVisitMin <= 90.0) {
                    $band61To90++;
                } elseif ($totalVisitMin <= 120.0) {
                    $band91To120++;
                } elseif ($totalVisitMin <= 150.0) {
                    $band121To150++;
                } else {
                    $over150++;
                }
                if ($totalVisitMin <= 90.0) {
                    $within90++;
                } else {
                    $over90++;
                }
                if ($totalVisitMin <= 120.0) {
                    $within120++;
                } else {
                    $over120++;
                }
            }

            $newVisitSum = null;
            $firstScreenBegin = null;
            $serviceScreenSum = null;
            $firstDoctorBegin = null;
            $serviceDoctorSum = null;
            $postDoctorSum = null;
            $waitFinanceMin = null;
            $serviceFinanceSum = null;
            $waitRxSum = null;
            $serviceRxSum = null;
            $touchedDeps = [];
            $touchedNodes = [];

            foreach ($cleanedEvents as $ce) {
                $dc = $ce['depcode'];
                $tc = $ce['type_code'];
                $nid = $ce['node_id'];

                if ($dc !== '') {
                    $touchedDeps[$dc] = $ce['department'];
                }
                $touchedNodes[$nid] = $ce['department'];

                if ($tc === 'OPD-NEW-VISIT' && $ce['service_min'] !== null) {
                    $newVisitSum = ($newVisitSum ?? 0.0) + $ce['service_min'];
                }
                if ($tc === 'OPD-SCREEN' || $dc === '031') {
                    if ($firstScreenBegin === null || $ce['begin_ts'] < $firstScreenBegin) {
                        $firstScreenBegin = $ce['begin_ts'];
                    }
                    if ($ce['service_min'] !== null) {
                        $serviceScreenSum = ($serviceScreenSum ?? 0.0) + $ce['service_min'];
                    }
                }
                if ($tc === 'OPD-DOCTOR' || $dc === '009') {
                    if ($firstDoctorBegin === null || $ce['begin_ts'] < $firstDoctorBegin) {
                        $firstDoctorBegin = $ce['begin_ts'];
                    }
                    if ($ce['service_min'] !== null) {
                        $serviceDoctorSum = ($serviceDoctorSum ?? 0.0) + $ce['service_min'];
                    }
                }
                if (in_array($dc, ['008', '046'], true)) {
                    $postDoctorSum = ($postDoctorSum ?? 0.0) + ($ce['wait_before_min'] ?? 0.0) + ($ce['service_min'] ?? 0.0);
                }
                if ($tc === 'OPD-FINANCE' || in_array($dc, ['007', '039'], true)) {
                    if ($ce['wait_before_min'] !== null && ($waitFinanceMin === null || $ce['wait_before_min'] < $waitFinanceMin)) {
                        $waitFinanceMin = $ce['wait_before_min'];
                    }
                    if ($ce['service_min'] !== null) {
                        $serviceFinanceSum = ($serviceFinanceSum ?? 0.0) + $ce['service_min'];
                    }
                }
                if (in_array($tc, ['OPD-RX-ENTRY', 'OPD-RX-CHECK', 'OPD-RX-DISPENSE'], true) || in_array($dc, ['010', '034'], true)) {
                    if ($ce['wait_before_min'] !== null) {
                        $waitRxSum = ($waitRxSum ?? 0.0) + $ce['wait_before_min'];
                    }
                    if ($ce['service_min'] !== null) {
                        $serviceRxSum = ($serviceRxSum ?? 0.0) + $ce['service_min'];
                    }
                }

                // Accumulate department event metrics.
                if ($dc !== '') {
                    if (!isset($deptStats[$dc])) {
                        $deptStats[$dc] = [
                            'depcode' => $dc,
                            'department' => $ce['department'],
                            'type_codes' => [],
                            'vns' => [],
                            'event_count' => 0,
                            'waits' => [],
                            'services' => [],
                            'totals' => [],
                            'slots' => [],
                            'sb' => [
                                'wait_open_to_screen' => [],
                                'service_screen' => [],
                                'wait_to_doctor' => [],
                                'lab_turnaround' => [],
                                'service_doctor' => [],
                                'post_doctor' => [],
                                'wait_and_finance' => [],
                                'wait_and_rx' => [],
                            ],
                        ];
                    }
                    $deptStats[$dc]['event_count']++;
                    $deptStats[$dc]['vns'][$vn] = true;
                    if ($tc !== '') {
                        $deptStats[$dc]['type_codes'][$tc] = true;
                    }
                    if ($ce['wait_before_min'] !== null) {
                        $deptStats[$dc]['waits'][] = $ce['wait_before_min'];
                    }
                    if ($ce['service_min'] !== null) {
                        $deptStats[$dc]['services'][] = $ce['service_min'];
                    }
                    $deptStats[$dc]['slots'][$ce['slot']] = ($deptStats[$dc]['slots'][$ce['slot']] ?? 0) + 1;
                }

                // Accumulate node metrics & sub_items.
                if (!isset($nodeStats[$nid])) {
                    $nodeStats[$nid] = [
                        'node_id' => $nid,
                        'department_name' => $ce['department'],
                        'depcodes' => [],
                        'vns' => [],
                        'services' => [],
                        'waits' => [],
                        'totals' => [],
                        'slots' => [],
                    ];
                }
                if ($dc !== '') {
                    $nodeStats[$nid]['depcodes'][$dc] = true;
                }
                $nodeStats[$nid]['vns'][$vn] = true;
                if ($ce['service_min'] !== null) {
                    $nodeStats[$nid]['services'][] = $ce['service_min'];
                }
                if ($ce['wait_before_min'] !== null) {
                    $nodeStats[$nid]['waits'][] = $ce['wait_before_min'];
                }
                $nodeStats[$nid]['slots'][$ce['slot']] = ($nodeStats[$nid]['slots'][$ce['slot']] ?? 0) + 1;

                $subKey = "{$nid}|{$dc}|{$tc}";
                if (!isset($nodeSubStats[$subKey])) {
                    $nodeSubStats[$subKey] = [
                        'node_id' => $nid,
                        'depcode' => $dc,
                        'name' => $ce['department'],
                        'type_code' => $tc,
                        'vns' => [],
                        'services' => [],
                        'waits' => [],
                    ];
                }
                $nodeSubStats[$subKey]['vns'][$vn] = true;
                if ($ce['service_min'] !== null) {
                    $nodeSubStats[$subKey]['services'][] = $ce['service_min'];
                }
                if ($ce['wait_before_min'] !== null) {
                    $nodeSubStats[$subKey]['waits'][] = $ce['wait_before_min'];
                }
            }

            $openToScreen = null;
            if ($firstScreenBegin !== null) {
                $m = ($firstScreenBegin - $v['open_ts']) / 60.0;
                if ($includeOutliers || ($m >= 0 && $m <= $maxMin)) {
                    $openToScreen = $m;
                }
            }

            $lastScreenBeforeDoc = null;
            if ($firstDoctorBegin !== null) {
                foreach ($cleanedEvents as $ce) {
                    if (($ce['type_code'] === 'OPD-SCREEN' || $ce['depcode'] === '031') && $ce['effective_end_ts'] <= $firstDoctorBegin) {
                        if ($lastScreenBeforeDoc === null || $ce['effective_end_ts'] > $lastScreenBeforeDoc) {
                            $lastScreenBeforeDoc = $ce['effective_end_ts'];
                        }
                    }
                }
            }

            $waitToDoctor = null;
            $waitToDoctorAfterLab = null;
            if ($firstDoctorBegin !== null) {
                if ($lastReportTs !== null && $firstDoctorBegin >= $lastReportTs) {
                    $m = ($firstDoctorBegin - $lastReportTs) / 60.0;
                    if ($includeOutliers || ($m >= 0 && $m <= $maxMin)) {
                        $waitToDoctorAfterLab = $m;
                    }
                } else {
                    $refTs = $lastScreenBeforeDoc ?? $v['open_ts'];
                    $m = ($firstDoctorBegin - $refTs) / 60.0;
                    if ($includeOutliers || ($m >= 0 && $m <= $maxMin)) {
                        $waitToDoctor = $m;
                    }
                }
            }

            if ($newVisitSum !== null) {
                $stageSamples['new_visit'][] = $newVisitSum;
            }
            if ($openToScreen !== null) {
                $stageSamples['open_to_screen'][] = $openToScreen;
            }
            if ($serviceScreenSum !== null) {
                $stageSamples['service_screen'][] = $serviceScreenSum;
            }
            if ($waitToDoctor !== null) {
                $stageSamples['wait_to_doctor'][] = $waitToDoctor;
            }
            if ($waitToDoctorAfterLab !== null) {
                $stageSamples['wait_to_doctor_after_lab'][] = $waitToDoctorAfterLab;
            }
            if ($serviceDoctorSum !== null) {
                $stageSamples['service_doctor'][] = $serviceDoctorSum;
            }
            if ($postDoctorSum !== null) {
                $stageSamples['post_doctor'][] = $postDoctorSum;
            }
            if ($waitFinanceMin !== null) {
                $stageSamples['wait_to_finance'][] = $waitFinanceMin;
            }
            if ($serviceFinanceSum !== null) {
                $stageSamples['service_finance'][] = $serviceFinanceSum;
            }
            if ($waitRxSum !== null) {
                $stageSamples['wait_rx_total'][] = $waitRxSum;
            }
            if ($serviceRxSum !== null) {
                $stageSamples['service_rx'][] = $serviceRxSum;
            }

            foreach (array_keys($touchedDeps) as $dc) {
                if ($totalVisitMin !== null) {
                    $deptStats[$dc]['totals'][] = $totalVisitMin;
                }
                if ($openToScreen !== null) {
                    $deptStats[$dc]['sb']['wait_open_to_screen'][] = $openToScreen;
                }
                if ($serviceScreenSum !== null) {
                    $deptStats[$dc]['sb']['service_screen'][] = $serviceScreenSum;
                }
                $wtDoc = $waitToDoctor ?? $waitToDoctorAfterLab;
                if ($wtDoc !== null) {
                    $deptStats[$dc]['sb']['wait_to_doctor'][] = $wtDoc;
                }
                if ($vnLabTotalVal !== null) {
                    $deptStats[$dc]['sb']['lab_turnaround'][] = $vnLabTotalVal;
                }
                if ($serviceDoctorSum !== null) {
                    $deptStats[$dc]['sb']['service_doctor'][] = $serviceDoctorSum;
                }
                if ($postDoctorSum !== null) {
                    $deptStats[$dc]['sb']['post_doctor'][] = $postDoctorSum;
                }
                if ($waitFinanceMin !== null || $serviceFinanceSum !== null) {
                    $deptStats[$dc]['sb']['wait_and_finance'][] = ($waitFinanceMin ?? 0.0) + ($serviceFinanceSum ?? 0.0);
                }
                if ($waitRxSum !== null || $serviceRxSum !== null) {
                    $deptStats[$dc]['sb']['wait_and_rx'][] = ($waitRxSum ?? 0.0) + ($serviceRxSum ?? 0.0);
                }
            }

            foreach (array_keys($touchedNodes) as $nid) {
                if ($totalVisitMin !== null) {
                    $nodeStats[$nid]['totals'][] = $totalVisitMin;
                }
            }

            // Data Quality completeness flags
            $hasScreenFlag = $firstScreenBegin !== null;
            $hasDoctorFlag = $firstDoctorBegin !== null;
            $hasExitFlag = false;
            foreach ($cleanedEvents as $ce) {
                $dc = $ce['depcode'];
                $tc = $ce['type_code'];
                if (
                    in_array($tc, ['OPD-RX-ENTRY', 'OPD-RX-CHECK', 'OPD-RX-DISPENSE'], true)
                    || in_array($dc, ['010', '034', '007', '039', '008', '046'], true)
                    || $tc === 'OPD-FINANCE'
                ) {
                    $hasExitFlag = true;
                    break;
                }
            }
            if ($hasScreenFlag) {
                $dqScreenCount++;
            }
            if ($hasDoctorFlag) {
                $dqDoctorCount++;
            }
            if ($hasExitFlag) {
                $dqExitCount++;
            }
            if ($hasScreenFlag && $hasDoctorFlag && $hasExitFlag) {
                $dqFullCount++;
            }

            // Cohort 4-group accumulation
            if (!$v['is_appointed'] && !$v['has_lab_or_xray']) {
                $cohortKey = 'walk_in_no_ancillary';
            } elseif (!$v['is_appointed'] && $v['has_lab_or_xray']) {
                $cohortKey = 'walk_in_with_ancillary';
            } elseif ($v['is_appointed'] && !$v['has_lab_or_xray']) {
                $cohortKey = 'appointed_no_ancillary';
            } else {
                $cohortKey = 'appointed_with_ancillary';
            }
            if (!isset($cohortStats[$cohortKey])) {
                $cohortStats[$cohortKey] = [
                    'visit_count' => 0,
                    'totals' => [],
                    'within_120' => 0,
                    'wait_screen' => [],
                    'wait_doctor' => [],
                    'lab' => [],
                    'pharmacy' => [],
                ];
            }
            $cohortStats[$cohortKey]['visit_count']++;
            if ($totalVisitMin !== null) {
                $cohortStats[$cohortKey]['totals'][] = $totalVisitMin;
                if ($totalVisitMin <= 120.0) {
                    $cohortStats[$cohortKey]['within_120']++;
                }
            }
            if ($openToScreen !== null) {
                $cohortStats[$cohortKey]['wait_screen'][] = $openToScreen;
            }
            $wtDocCohort = $waitToDoctor ?? $waitToDoctorAfterLab;
            if ($wtDocCohort !== null) {
                $cohortStats[$cohortKey]['wait_doctor'][] = $wtDocCohort;
            }
            if ($vnLabTotalVal !== null) {
                $cohortStats[$cohortKey]['lab'][] = $vnLabTotalVal;
            }
            if ($waitRxSum !== null || $serviceRxSum !== null) {
                $cohortStats[$cohortKey]['pharmacy'][] = ($waitRxSum ?? 0.0) + ($serviceRxSum ?? 0.0);
            }

            // Time-Period 5-bucket accumulation
            $oTime = $v['open_time'];
            if ($oTime < '08:00:00') {
                $pKey = 'early_morning';
            } elseif ($oTime < '11:00:00') {
                $pKey = 'morning_peak';
            } elseif ($oTime < '13:00:00') {
                $pKey = 'late_morning';
            } elseif ($oTime < '16:00:00') {
                $pKey = 'afternoon';
            } else {
                $pKey = 'after_hours';
            }
            if (!isset($periodStats[$pKey])) {
                $periodStats[$pKey] = ['visit_count' => 0, 'totals' => [], 'within_120' => 0];
            }
            $periodStats[$pKey]['visit_count']++;
            if ($totalVisitMin !== null) {
                $periodStats[$pKey]['totals'][] = $totalVisitMin;
                if ($totalVisitMin <= 120.0) {
                    $periodStats[$pKey]['within_120']++;
                }
            }

            // Daily & Weekly trends accumulation
            $dKey = $v['vstdate'];
            if (!isset($dailyStats[$dKey])) {
                $dailyStats[$dKey] = ['visit_count' => 0, 'totals' => [], 'within_120' => 0];
            }
            $dailyStats[$dKey]['visit_count']++;
            if ($totalVisitMin !== null) {
                $dailyStats[$dKey]['totals'][] = $totalVisitMin;
                if ($totalVisitMin <= 120.0) {
                    $dailyStats[$dKey]['within_120']++;
                }
            }

            $dtObj = new DateTimeImmutable($dKey, new DateTimeZone($this->timezone));
            $ywKey = $dtObj->format('o-\WW');
            $monDate = $dtObj->modify('monday this week')->format('Y-m-d');
            $sunDate = $dtObj->modify('sunday this week')->format('Y-m-d');
            if (!isset($weeklyStats[$ywKey])) {
                $weeklyStats[$ywKey] = [
                    'week_start' => $monDate,
                    'week_end' => $sunDate,
                    'visit_count' => 0,
                    'totals' => [],
                    'within_120' => 0,
                ];
            }
            $weeklyStats[$ywKey]['visit_count']++;
            if ($totalVisitMin !== null) {
                $weeklyStats[$ywKey]['totals'][] = $totalVisitMin;
                if ($totalVisitMin <= 120.0) {
                    $weeklyStats[$ywKey]['within_120']++;
                }
            }

            // Build Mind-Map transitions (with lab insert & consecutive same-node collapse).
            $journey = [];
            foreach ($cleanedEvents as $idx => $ce) {
                $journey[] = [
                    'node_id' => $ce['node_id'],
                    'begin_ts' => $ce['begin_ts'],
                    'end_ts' => $ce['effective_end_ts'],
                    'sort_order' => 1,
                    'sort_id' => $idx + 1,
                ];
            }
            if ($firstOrderTs !== null) {
                $journey[] = [
                    'node_id' => 'lab',
                    'begin_ts' => $firstOrderTs,
                    'end_ts' => $lastReportTs ?? $firstReceiveTs ?? $firstOrderTs,
                    'sort_order' => 0,
                    'sort_id' => 0,
                ];
            }

            usort($journey, static function (array $a, array $b): int {
                if ($a['begin_ts'] !== $b['begin_ts']) {
                    return $a['begin_ts'] <=> $b['begin_ts'];
                }
                if ($a['sort_order'] !== $b['sort_order']) {
                    return $a['sort_order'] <=> $b['sort_order'];
                }

                return $a['sort_id'] <=> $b['sort_id'];
            });

            $runs = [];
            foreach ($journey as $step) {
                $lastIdx = count($runs) - 1;
                if ($lastIdx >= 0 && $runs[$lastIdx]['node_id'] === $step['node_id']) {
                    if ($step['end_ts'] > $runs[$lastIdx]['end_ts']) {
                        $runs[$lastIdx]['end_ts'] = $step['end_ts'];
                    }
                } else {
                    $runs[] = [
                        'node_id' => $step['node_id'],
                        'begin_ts' => $step['begin_ts'],
                        'end_ts' => $step['end_ts'],
                    ];
                }
            }

            foreach ($runs as $rIdx => $run) {
                $from = $rIdx === 0 ? 'open_visit' : $runs[$rIdx - 1]['node_id'];
                $to = $run['node_id'];
                if ($from === $to) {
                    continue;
                }
                $prevRef = $rIdx === 0 ? $v['open_ts'] : $runs[$rIdx - 1]['end_ts'];
                $rawEdgeWait = ($run['begin_ts'] - $prevRef) / 60.0;
                $edgeKey = "{$from}|{$to}";
                if (!isset($edgeStats[$edgeKey])) {
                    $edgeStats[$edgeKey] = [
                        'from' => $from,
                        'to' => $to,
                        'count' => 0,
                        'waits' => [],
                    ];
                }
                $edgeStats[$edgeKey]['count']++;
                if ($includeOutliers || ($rawEdgeWait >= 0 && $rawEdgeWait <= $maxMin)) {
                    $edgeStats[$edgeKey]['waits'][] = $rawEdgeWait;
                }
            }
        }

        // Convert accumulated stats into sections for buildReportFromQueryResults.
        $totalSummaryStats = $this->summarizeNumbers($totalVisitVals);
        $analyzedVisitsCount = count($totalVisitVals);
        $excludedShortOrOutlierVisits = count($filteredVisits) - $analyzedVisitsCount;
        $summarySection = [
            'visit_count' => count($filteredVisits),
            'patient_count' => count($patientKeys),
            'department_count' => count($activeDepcodes),
            'lab_visit_count' => $labVisitCount,
            'xray_visit_count' => $xrayVisitCount,
            'avg_total_min' => $totalSummaryStats['avg'],
            'median_total_min' => $totalSummaryStats['median'],
            'p90_total_min' => $totalSummaryStats['p90'],
            'min_total_min' => $totalSummaryStats['min'],
            'max_total_min' => $totalSummaryStats['max'],
            'total_samples' => $analyzedVisitsCount,
            'valid_timed_visits' => $analyzedVisitsCount,
            'within_60_count' => $within60,
            'band_61_90_count' => $band61To90,
            'band_91_120_count' => $band91To120,
            'within_90_count' => $within90,
            'over_90_count' => $over90,
            'within_120_count' => $within120,
            'band_121_150_count' => $band121To150,
            'over_150_count' => $over150,
            'over_120_count' => $over120,
            'excluded_outlier_segments' => $excludedOutlierSegments,
            'excluded_outlier_visits' => $excludedOutlierVisits,
            'excluded_annual_blood_visits' => $excludedAnnualBloodVisits,
            'excluded_one_stop_visits' => $excludedOneStopVisits,
            'excluded_abnormal_visits' => $excludedAbnormalVisits,
            'excluded_batch_billing_events' => $excludedBatchBillingEvents,
            'excluded_audit_events' => $excludedAuditEvents,
            'excluded_lunch_break_visits' => $excludedLunchBreakVisits,
            'reconciliation' => [
                'raw_total_visits' => $rawTotalVisits,
                'excluded_one_stop' => $excludedOneStopVisits,
                'excluded_annual_blood' => $excludedAnnualBloodVisits,
                'excluded_admit' => $excludedAdmitVisits,
                'excluded_er' => $excludedErVisits,
                'excluded_cancelled' => $excludedCancelledVisits,
                'excluded_left_without_seen' => $excludedLeftWithoutSeenVisits,
                'excluded_abnormal_total' => $excludedAbnormalVisits,
                'excluded_lunch_break' => $excludedLunchBreakVisits,
                'excluded_short_or_outlier_visits' => $excludedShortOrOutlierVisits,
                'analyzed_visits' => $analyzedVisitsCount,
                'excluded_retroactive_events' => $excludedRetroactiveEvents,
            ],
        ];

        $cohortSection = [];
        foreach ($cohortStats as $gk => $cs) {
            $tStats = $this->summarizeNumbers($cs['totals']);
            $cohortSection[] = [
                'group_key' => $gk,
                'visit_count' => $cs['visit_count'],
                'valid_visits' => count($cs['totals']),
                'within_120_count' => $cs['within_120'],
                'avg_total_min' => $tStats['avg'],
                'median_total_min' => $tStats['median'],
                'avg_wait_screen_min' => $this->summarizeNumbers($cs['wait_screen'])['avg'],
                'avg_wait_doctor_min' => $this->summarizeNumbers($cs['wait_doctor'])['avg'],
                'avg_lab_min' => $this->summarizeNumbers($cs['lab'])['avg'],
                'avg_pharmacy_min' => $this->summarizeNumbers($cs['pharmacy'])['avg'],
            ];
        }

        $dataQualitySection = [
            'total_visits' => count($filteredVisits),
            'screen_count' => $dqScreenCount,
            'doctor_count' => $dqDoctorCount,
            'exit_count' => $dqExitCount,
            'full_count' => $dqFullCount,
        ];

        $timePeriodsSection = [];
        foreach ($periodStats as $pk => $ps) {
            $tStats = $this->summarizeNumbers($ps['totals']);
            $timePeriodsSection[] = [
                'key' => $pk,
                'visit_count' => $ps['visit_count'],
                'valid_visits' => count($ps['totals']),
                'within_120_count' => $ps['within_120'],
                'avg_total_min' => $tStats['avg'],
                'median_total_min' => $tStats['median'],
            ];
        }

        $trendDailySection = [];
        foreach ($dailyStats as $dk => $ds) {
            $trendDailySection[] = [
                'date' => $dk,
                'visit_count' => $ds['visit_count'],
                'valid_visits' => count($ds['totals']),
                'within_120_count' => $ds['within_120'],
                'avg_total_min' => $this->summarizeNumbers($ds['totals'])['avg'],
            ];
        }

        $trendWeeklySection = [];
        foreach ($weeklyStats as $yw => $ws) {
            $trendWeeklySection[] = [
                'year_week' => $yw,
                'week_start' => $ws['week_start'],
                'week_end' => $ws['week_end'],
                'visit_count' => $ws['visit_count'],
                'valid_visits' => count($ws['totals']),
                'within_120_count' => $ws['within_120'],
                'avg_total_min' => $this->summarizeNumbers($ws['totals'])['avg'],
            ];
        }

        $stageSection = [];
        foreach ($stageSamples as $k => $vals) {
            $st = $this->summarizeNumbers($vals);
            $stageSection[] = [
                'key' => $k,
                'visit_count' => count($vals),
                'avg_min' => $st['avg'],
                'median_min' => $st['median'],
                'p90_min' => $st['p90'],
                'min_min' => $st['min'],
                'max_min' => $st['max'],
            ];
        }

        $labWR = $this->summarizeNumbers($labWaitReceiveSamples);
        $labPR = $this->summarizeNumbers($labProcessReportSamples);
        $labTT = $this->summarizeNumbers($labTotalSamples);
        $labSection = [
            'visit_count' => $labVisitCount,
            'order_count' => $labOrderCount,
            'wait_receive' => [
                'avg_min' => $labWR['avg'],
                'median_min' => $labWR['median'],
                'p90_min' => $labWR['p90'],
                'count' => count($labWaitReceiveSamples),
            ],
            'process_report' => [
                'avg_min' => $labPR['avg'],
                'median_min' => $labPR['median'],
                'p90_min' => $labPR['p90'],
                'count' => count($labProcessReportSamples),
            ],
            'total_turnaround' => [
                'avg_min' => $labTT['avg'],
                'median_min' => $labTT['median'],
                'p90_min' => $labTT['p90'],
                'count' => count($labTotalSamples),
            ],
        ];

        $departmentsSection = [];
        foreach ($deptStats as $dc => $ds) {
            $w = $this->summarizeNumbers($ds['waits']);
            $s = $this->summarizeNumbers($ds['services']);
            $t = $this->summarizeNumbers($ds['totals']);
            $peakSlot = '-';
            $peakCount = 0;
            ksort($ds['slots']);
            foreach ($ds['slots'] as $sl => $cnt) {
                if ($cnt > $peakCount) {
                    $peakCount = $cnt;
                    $peakSlot = $sl;
                }
            }
            $typeCodes = array_keys($ds['type_codes']);
            sort($typeCodes);
            $deptWithin120 = 0;
            $deptOver120 = 0;
            foreach ($ds['totals'] as $tv) {
                if ($tv <= 120.0) {
                    $deptWithin120++;
                } else {
                    $deptOver120++;
                }
            }
            $departmentsSection[] = [
                'depcode' => $dc,
                'department' => $ds['department'],
                'type_codes' => $typeCodes,
                'visit_count' => count($ds['vns']),
                'event_count' => $ds['event_count'],
                'avg_wait_in_min' => $w['avg'],
                'median_wait_in_min' => $w['median'],
                'p90_wait_in_min' => $w['p90'],
                'avg_service_min' => $s['avg'],
                'median_service_min' => $s['median'],
                'p90_service_min' => $s['p90'],
                'avg_total_visit_min' => $t['avg'],
                'median_total_visit_min' => $t['median'],
                'p90_total_visit_min' => $t['p90'],
                'total_visit_samples' => count($ds['totals']),
                'within_120_count' => $deptWithin120,
                'over_120_count' => $deptOver120,
                'peak_slot' => $peakSlot,
                'peak_count' => $peakCount,
                'stage_breakdown' => [
                    'wait_open_to_screen' => $this->summarizeNumbers($ds['sb']['wait_open_to_screen'])['avg'],
                    'service_screen' => $this->summarizeNumbers($ds['sb']['service_screen'])['avg'],
                    'wait_to_doctor' => $this->summarizeNumbers($ds['sb']['wait_to_doctor'])['avg'],
                    'lab_turnaround' => $this->summarizeNumbers($ds['sb']['lab_turnaround'])['avg'],
                    'service_doctor' => $this->summarizeNumbers($ds['sb']['service_doctor'])['avg'],
                    'post_doctor' => $this->summarizeNumbers($ds['sb']['post_doctor'])['avg'],
                    'wait_and_finance' => $this->summarizeNumbers($ds['sb']['wait_and_finance'])['avg'],
                    'wait_and_rx' => $this->summarizeNumbers($ds['sb']['wait_and_rx'])['avg'],
                ],
            ];
        }

        $nodesSection = [];
        foreach ($nodeStats as $nid => $ns) {
            $s = $this->summarizeNumbers($ns['services']);
            $w = $this->summarizeNumbers($ns['waits']);
            $t = $this->summarizeNumbers($ns['totals']);
            $peakSlot = '-';
            $peakCount = 0;
            ksort($ns['slots']);
            foreach ($ns['slots'] as $sl => $cnt) {
                if ($cnt > $peakCount) {
                    $peakCount = $cnt;
                    $peakSlot = $sl;
                }
            }
            $depcodes = array_keys($ns['depcodes']);
            sort($depcodes);
            $nodesSection[] = [
                'node_id' => $nid,
                'depcodes' => $depcodes,
                'department_name' => $ns['department_name'],
                'visit_count' => count($ns['vns']),
                'avg_service_min' => $s['avg'],
                'median_service_min' => $s['median'],
                'p90_service_min' => $s['p90'],
                'avg_wait_in_min' => $w['avg'],
                'median_wait_in_min' => $w['median'],
                'p90_wait_in_min' => $w['p90'],
                'avg_total_visit_min' => $t['avg'],
                'peak_slot' => $peakSlot,
            ];
        }

        $nodeSubSection = [];
        foreach ($nodeSubStats as $nss) {
            $s = $this->summarizeNumbers($nss['services']);
            $w = $this->summarizeNumbers($nss['waits']);
            $nodeSubSection[] = [
                'node_id' => $nss['node_id'],
                'depcode' => $nss['depcode'],
                'name' => $nss['name'],
                'type_code' => $nss['type_code'],
                'visit_count' => count($nss['vns']),
                'avg_service_min' => $s['avg'],
                'median_service_min' => $s['median'],
                'p90_service_min' => $s['p90'],
                'avg_wait_in_min' => $w['avg'],
            ];
        }

        $edgesSection = [];
        foreach ($edgeStats as $es) {
            $w = $this->summarizeNumbers($es['waits']);
            $edgesSection[] = [
                'from' => $es['from'],
                'to' => $es['to'],
                'transition_count' => $es['count'],
                'avg_wait_min' => $w['avg'],
                'median_wait_min' => $w['median'],
                'p90_wait_min' => $w['p90'],
            ];
        }

        $allWaveSlots = array_unique(array_merge(array_keys($waveVisits), array_keys($waveEvents)));
        sort($allWaveSlots);
        $waveSection = [];
        foreach ($allWaveSlots as $sl) {
            $waits = $waveEvents[$sl]['waits'] ?? [];
            $waveSection[] = [
                'slot' => $sl,
                'visit_count' => (int) ($waveVisits[$sl] ?? 0),
                'event_count' => (int) ($waveEvents[$sl]['count'] ?? 0),
                'avg_wait_min' => $this->summarizeNumbers($waits)['avg'],
            ];
        }

        $cellsSection = [];
        foreach ($densityCells as $dc) {
            $cellsSection[] = [
                'depcode' => $dc['depcode'],
                'department' => $dc['department'],
                'slot' => $dc['slot'],
                'count' => $dc['count'],
                'avg_wait_min' => $this->summarizeNumbers($dc['waits'])['avg'],
                'avg_service_min' => $this->summarizeNumbers($dc['services'])['avg'],
            ];
        }

        $filterDeptsSection = [];
        foreach ($deptNames as $dc => $name) {
            if (!$excludeOneStop || in_array($dc, $opdAllowedDepcodes, true)) {
                $filterDeptsSection[] = ['depcode' => $dc, 'department' => $name];
            }
        }

        return $this->buildReportFromQueryResults([
            'summary' => $summarySection,
            'cohort_groups' => $cohortSection,
            'data_quality' => $dataQualitySection,
            'time_periods' => $timePeriodsSection,
            'trend_daily' => $trendDailySection,
            'trend_weekly' => $trendWeeklySection,
            'stages' => $stageSection,
            'lab_detail' => $labSection,
            'departments' => $departmentsSection,
            'nodes' => $nodesSection,
            'node_sub_items' => $nodeSubSection,
            'edges' => $edgesSection,
            'density_wave' => $waveSection,
            'density_cells' => $cellsSection,
            'filter_departments' => $filterDeptsSection,
        ], $filters, $updatedAt);
    }

    public function formatThaiDate(string $isoDate): string
    {
        if (!preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $isoDate, $m)) {
            return $isoDate !== '' ? $isoDate : '-';
        }
        $beYear = (int) $m[1] + 543;

        return "{$m[3]}/{$m[2]}/{$beYear}";
    }

    private function unpackQuerySections(array $input): array
    {
        if (isset($input['summary']) || isset($input['stages']) || isset($input['departments'])) {
            return $input;
        }

        $sections = [
            'summary' => [],
            'cohort_groups' => [],
            'data_quality' => [],
            'time_periods' => [],
            'trend_daily' => [],
            'trend_weekly' => [],
            'stages' => [],
            'lab_detail' => [],
            'departments' => [],
            'nodes' => [],
            'node_sub_items' => [],
            'edges' => [],
            'density_wave' => [],
            'density_cells' => [],
            'filter_departments' => [],
        ];

        foreach ($input as $row) {
            $rec = is_object($row) ? (array) $row : (is_array($row) ? $row : []);
            $section = (string) ($rec['section'] ?? '');
            if ($section === '') {
                continue;
            }
            $payload = $rec['payload'] ?? [];
            if (is_string($payload)) {
                $decoded = json_decode($payload, true);
                $payload = is_array($decoded) ? $decoded : [];
            } elseif (is_object($payload)) {
                $payload = (array) $payload;
            }

            switch ($section) {
                case 'summary':
                    $sections['summary'] = $payload;
                    break;
                case 'cohort_group':
                    $sections['cohort_groups'][] = $payload;
                    break;
                case 'data_quality':
                    $sections['data_quality'] = $payload;
                    break;
                case 'time_period':
                    $sections['time_periods'][] = $payload;
                    break;
                case 'trend_daily':
                    $sections['trend_daily'][] = $payload;
                    break;
                case 'trend_weekly':
                    $sections['trend_weekly'][] = $payload;
                    break;
                case 'stage':
                    $sections['stages'][] = $payload;
                    break;
                case 'lab_detail':
                    $sections['lab_detail'] = $payload;
                    break;
                case 'department':
                    $sections['departments'][] = $payload;
                    break;
                case 'node':
                    $sections['nodes'][] = $payload;
                    break;
                case 'node_sub_item':
                    $sections['node_sub_items'][] = $payload;
                    break;
                case 'edge':
                    $sections['edges'][] = $payload;
                    break;
                case 'density_wave':
                    $sections['density_wave'][] = $payload;
                    break;
                case 'density_cell':
                    $sections['density_cells'][] = $payload;
                    break;
                case 'filter_department':
                    $sections['filter_departments'][] = $payload;
                    break;
            }
        }

        return $sections;
    }

    private function readSqlFile(string $filename): string
    {
        $path = dirname(__DIR__, 2) . '/resources/sql/' . $filename;
        if (!is_file($path)) {
            throw new \RuntimeException("Missing SQL file: {$filename}");
        }
        $sql = file_get_contents($path);
        if ($sql === false || trim($sql) === '') {
            throw new \RuntimeException("Empty SQL file: {$filename}");
        }

        return $sql;
    }

    private function safeDate($date, string $fallback): string
    {
        if (!is_string($date) || trim($date) === '') {
            return $fallback;
        }
        try {
            $dt = new DateTimeImmutable(trim($date), new DateTimeZone($this->timezone));

            return $dt->format('Y-m-d');
        } catch (\Throwable $e) {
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
        $str = strtolower(trim((string) $val));

        return in_array($str, ['1', 'true', 'yes', 'on', 't'], true);
    }

    private function nullableFloat($val): ?float
    {
        if ($val === null || $val === '') {
            return null;
        }

        return round((float) $val, 2);
    }

    private function padDepcode(string $depcode): string
    {
        $trimmed = trim($depcode);
        if ($trimmed === '') {
            return '';
        }

        return str_pad($trimmed, 3, '0', STR_PAD_LEFT);
    }

    private function parseTimestamp(?string $datetime): ?int
    {
        if ($datetime === null || trim($datetime) === '') {
            return null;
        }
        try {
            $dt = new DateTimeImmutable(trim($datetime), new DateTimeZone($this->timezone));

            return $dt->getTimestamp();
        } catch (\Throwable $e) {
            return null;
        }
    }

    private function formatTimestamp(int $ts): string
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

    private function formatSlotFromTs(int $ts, int $bucketMinutes): string
    {
        $dt = (new DateTimeImmutable('@' . $ts))->setTimezone(new DateTimeZone($this->timezone));
        $hh = $dt->format('H');
        $mm = (int) $dt->format('i');
        $slotMin = ($bucketMinutes === 30 && $mm >= 30) ? '30' : '00';

        return "{$hh}:{$slotMin}";
    }

    private function formatSlotRangeLabel(string $slot, int $bucketMinutes): string
    {
        if (!preg_match('/^(\d{2}):(\d{2})$/', $slot, $m)) {
            return $slot;
        }
        $startMins = ((int) $m[1] * 60) + (int) $m[2];
        $endMins = ($startMins + $bucketMinutes) % (24 * 60);
        $eh = str_pad((string) intdiv($endMins, 60), 2, '0', STR_PAD_LEFT);
        $em = str_pad((string) ($endMins % 60), 2, '0', STR_PAD_LEFT);

        return "{$slot}–{$eh}:{$em}";
    }

    private function extractTimeString(string $raw): ?string
    {
        if (preg_match('/([0-9]{1,2}:[0-9]{2}:[0-9]{2})/', $raw, $m)) {
            $parts = explode(':', $m[1]);

            return str_pad($parts[0], 2, '0', STR_PAD_LEFT) . ':' . $parts[1] . ':' . $parts[2];
        }

        return null;
    }

    private function composeDateTime(?string $date, ?string $time): ?int
    {
        if ($date === null || $time === null) {
            return null;
        }
        $t = $this->extractTimeString($time);
        if ($t === null || trim($date) === '') {
            return null;
        }

        return $this->parseTimestamp(trim($date) . ' ' . $t);
    }

    private function isWeekend(string $isoDate): bool
    {
        try {
            $dt = new DateTimeImmutable($isoDate, new DateTimeZone($this->timezone));

            return (int) $dt->format('N') >= 6;
        } catch (\Throwable $e) {
            return false;
        }
    }

    private function summarizeNumbers(array $values): array
    {
        if (empty($values)) {
            return [
                'avg' => 0.0,
                'median' => 0.0,
                'p90' => 0.0,
                'min' => 0.0,
                'max' => 0.0,
            ];
        }

        $floats = array_map('floatval', $values);
        sort($floats);
        $n = count($floats);

        return [
            'avg' => round(array_sum($floats) / $n, 2),
            'median' => round($this->percentileCont($floats, 0.5), 2),
            'p90' => round($this->percentileCont($floats, 0.9), 2),
            'min' => round($floats[0], 2),
            'max' => round($floats[$n - 1], 2),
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
        $weight = $pos - $low;

        return $sorted[$low] + (($sorted[$high] - $sorted[$low]) * $weight);
    }
}
