<?php

declare(strict_types=1);

/**
 * Standalone PHP Unit & Contract Verification Test Suite for /queue-flow
 * Run: php developer/tests/test-queue-flow.php
 */

$root = dirname(__DIR__, 2);

require_once $root . '/app/Services/QueueFlowService.php';
require_once $root . '/app/Services/QueueFlowWorkbook.php';

use App\Services\QueueFlowService;
use App\Services\QueueFlowWorkbook;

$assertions = 0;

function check(bool $condition, string $message): void
{
    global $assertions;
    $assertions++;
    if (!$condition) {
        throw new RuntimeException("FAIL: {$message}");
    }
}

function checkApprox(float $actual, float $expected, float $epsilon, string $message): void
{
    check(
        abs($actual - $expected) <= $epsilon,
        sprintf('%s (expected %.4f ± %.4f, got %.4f)', $message, $expected, $epsilon, $actual)
    );
}

function stripSqlStringsAndComments(string $sql): string
{
    $sql = preg_replace('/--[^\r\n]*/', '', $sql) ?? $sql;
    $sql = preg_replace('/\/\*[\s\S]*?\*\//', '', $sql) ?? $sql;
    $sql = preg_replace("/'(?:''|[^'])*'/", "''", $sql) ?? $sql;

    return $sql;
}

function hasBalancedParentheses(string $sql): bool
{
    $clean = stripSqlStringsAndComments($sql);
    $depth = 0;
    $len = strlen($clean);
    for ($i = 0; $i < $len; $i++) {
        $ch = $clean[$i];
        if ($ch === '(') {
            $depth++;
        } elseif ($ch === ')') {
            $depth--;
            if ($depth < 0) {
                return false;
            }
        }
    }

    return $depth === 0;
}

function extractSqlNamedParams(string $sql): array
{
    $clean = stripSqlStringsAndComments($sql);
    // Match :param but NOT PostgreSQL ::cast
    preg_match_all('/(?<!:):([a-zA-Z_][a-zA-Z0-9_]*)/', $clean, $m);
    $params = array_values(array_unique($m[1] ?? []));
    sort($params);

    return $params;
}

/* ============================================================================
 * 1. Config Verification
 * ============================================================================ */
$configPath = $root . '/config/queue_flow.php';
check(is_file($configPath), 'config/queue_flow.php exists');
$config = require $configPath;
check(is_array($config), 'config/queue_flow.php returns array');
check(($config['connection'] ?? '') === 'pgsql', 'Default DB connection is pgsql');
check(($config['timezone'] ?? '') === 'Asia/Bangkok', 'Timezone is Asia/Bangkok');
check((int) ($config['default_range_days'] ?? 0) === 7, 'default_range_days is 7');
check((int) ($config['max_segment_minutes'] ?? 0) === 720, 'max_segment_minutes is 720');

$sla = $config['sla'] ?? [];
foreach (['wait_between_points' => [15, 30], 'lab_turnaround' => [45, 60], 'total_visit' => [90, 120]] as $group => [$ok, $warn]) {
    check(isset($sla[$group]['ok'], $sla[$group]['warn']), "SLA group {$group} defined");
    check((int) $sla[$group]['ok'] === $ok && (int) $sla[$group]['warn'] === $warn, "SLA {$group} thresholds are {$ok}/{$warn}");
    check($sla[$group]['ok'] < $sla[$group]['warn'], "SLA {$group} ok < warn");
}

$expectedTypeCodes = [
    'OPD-NEW-VISIT', 'OPD-SCREEN', 'OPD-DOCTOR', 'OPD-DENTAL', 'OPD-ER',
    'OPD-PCU', 'OPD-RX-ENTRY', 'OPD-RX-CHECK', 'OPD-RX-DISPENSE', 'OPD-FINANCE',
];
foreach ($expectedTypeCodes as $tc) {
    check(!empty($config['type_labels'][$tc]), "Thai label exists for {$tc}");
}
check(($config['default_group'] ?? '') === 'one_stop', 'Unknown departments default to one_stop');
check(in_array('030', $config['department_groups']['one_stop'] ?? [], true), '030 in one_stop');
check(in_array('011', $config['department_groups']['one_stop'] ?? [], true), '011 in one_stop');
check(in_array('016', $config['department_groups']['one_stop'] ?? [], true), '016 in one_stop');
check(in_array('005', $config['department_groups']['one_stop'] ?? [], true), '005 in one_stop');
check(in_array('038', $config['department_groups']['one_stop'] ?? [], true), '038 in one_stop');

/* ============================================================================
 * 2. SQL Files Static Contract, Named Params, & PDPA Audit
 * ============================================================================ */
$analyticsSqlPath = $root . '/resources/sql/queue-flow-analytics.sql';
$visitsSqlPath = $root . '/resources/sql/queue-flow-visits.sql';
check(is_file($analyticsSqlPath), 'resources/sql/queue-flow-analytics.sql exists');
check(is_file($visitsSqlPath), 'resources/sql/queue-flow-visits.sql exists');

$analyticsSql = (string) file_get_contents($analyticsSqlPath);
$visitsSql = (string) file_get_contents($visitsSqlPath);
check(trim($analyticsSql) !== '', 'queue-flow-analytics.sql is non-empty');
check(trim($visitsSql) !== '', 'queue-flow-visits.sql is non-empty');
check(hasBalancedParentheses($analyticsSql), 'queue-flow-analytics.sql has balanced parentheses');
check(hasBalancedParentheses($visitsSql), 'queue-flow-visits.sql has balanced parentheses');
check(preg_match('/[^\x00-\x7F\x{0E00}-\x{0E7F}]/u', $analyticsSql) === 0, 'queue-flow-analytics.sql is WIN874-safe (ASCII/Thai only)');
check(preg_match('/[^\x00-\x7F\x{0E00}-\x{0E7F}]/u', $visitsSql) === 0, 'queue-flow-visits.sql is WIN874-safe (ASCII/Thai only)');

$expectedAnalyticsParams = [
    'bucket_minutes', 'day_type', 'depcode', 'end_date', 'exclude_annual_blood', 'include_outliers',
    'lab_filter', 'max_segment_minutes', 'start_date', 'time_window', 'visit_group',
];
check(
    extractSqlNamedParams($analyticsSql) === $expectedAnalyticsParams,
    'queue-flow-analytics.sql named parameters match QueueFlowService bindings'
);

$expectedVisitsParams = [
    'day_type', 'depcode', 'end_date', 'exclude_annual_blood', 'include_outliers', 'lab_filter',
    'limit', 'max_segment_minutes', 'min_wait', 'node_id', 'offset',
    'search', 'sort', 'start_date', 'time_window', 'visit_group',
];
check(
    extractSqlNamedParams($visitsSql) === $expectedVisitsParams,
    'queue-flow-visits.sql named parameters match QueueFlowService bindings'
);

// PDPA check: zero PII columns in SQL output SELECTs or JSONB keys
check(!preg_match('/\b(fname|lname|cid|pname|ptname)\b/i', $analyticsSql), 'Analytics SQL has zero name/CID references');
check(!preg_match('/\b(fname|lname|cid|pname|ptname)\b/i', $visitsSql), 'Visits SQL has zero name/CID references');
check(!preg_match("/'hn'\s*,/i", $analyticsSql), 'Analytics SQL never exports hn in jsonb_build_object');
// Check final SELECT block of visits SQL has no hn column
$visitsFinalSelectPos = strrpos($visitsSql, 'SELECT');
$visitsFinalSelect = $visitsFinalSelectPos !== false ? substr($visitsSql, $visitsFinalSelectPos) : '';
check(!preg_match('/\bhn\b/i', $visitsFinalSelect), 'Visits SQL final SELECT never outputs hn');

// Leap-day Thai BE check (avoid Postgres + interval '543 years' clamping 29 Feb to 28 Feb)
$serviceSource = (string) file_get_contents($root . '/app/Services/QueueFlowService.php');
check(!str_contains($visitsSql, "interval '543 years'"), 'Visits SQL avoids leap-day interval 543 years bug');
check(!str_contains($serviceSource, "interval '543 years'"), 'QueueFlowService avoids leap-day interval 543 years bug');

/* ============================================================================
 * 3. QueueFlowService Unit Tests (Timing, SLA, Groups, Node Mapping)
 * ============================================================================ */
$service = new QueueFlowService($config);

// 3a. Critical accuracy rule: re-opened screen capping via service_time_second
$reopened = $service->computeEventTiming(
    '2026-12-09 08:10:00',
    '2026-12-09 14:10:00', // Staff re-opened screen 6 hours later
    300                     // Actual active work = 5 min
);
checkApprox($reopened['service_min'], 5.0, 0.001, 'Re-opened screen uses service_time_second (5.0 min)');
check(
    $reopened['effective_end_datetime'] === '2026-12-09 08:15:00',
    'Re-opened screen effective_end_ts capped to begin + service_time_second (08:15:00)'
);

// When service_time_second = 0, fallback to end - begin
$fallback = $service->computeEventTiming('2026-12-09 08:20:00', '2026-12-09 08:27:30', 0);
checkApprox($fallback['service_min'], 7.5, 0.001, 'Zero service_time_second falls back to end - begin (7.5 min)');
check($fallback['effective_end_datetime'] === '2026-12-09 08:27:30', 'Fallback effective_end matches service_end_datetime');

// When service_end < service_begin and service_time_second = null -> 0 min, effective_end = begin
$badOrder = $service->computeEventTiming('2026-12-09 09:00:00', '2026-12-09 08:50:00', null);
checkApprox($badOrder['service_min'], 0.0, 0.001, 'Inverted timestamps with null seconds yield 0.0 min');
check($badOrder['effective_end_datetime'] === '2026-12-09 09:00:00', 'Inverted timestamps clamp effective_end to begin');

// 3b. SLA classification thresholds
check($service->classifySeverity(15.0, 'wait_between_points') === 'ok', 'wait 15.0 => ok');
check($service->classifySeverity(15.01, 'wait_between_points') === 'warn', 'wait 15.01 => warn');
check($service->classifySeverity(30.0, 'wait_between_points') === 'warn', 'wait 30.0 => warn');
check($service->classifySeverity(30.01, 'wait_between_points') === 'critical', 'wait 30.01 => critical');

check($service->classifySeverity(45.0, 'lab_turnaround') === 'ok', 'lab 45.0 => ok');
check($service->classifySeverity(45.5, 'lab_turnaround') === 'warn', 'lab 45.5 => warn');
check($service->classifySeverity(60.0, 'lab_turnaround') === 'warn', 'lab 60.0 => warn');
check($service->classifySeverity(61.0, 'lab_turnaround') === 'critical', 'lab 61.0 => critical');

check($service->classifySeverity(90.0, 'total_visit') === 'ok', 'total 90.0 => ok');
check($service->classifySeverity(105.0, 'total_visit') === 'warn', 'total 105.0 => warn');
check($service->classifySeverity(120.0, 'total_visit') === 'warn', 'total 120.0 => warn');
check($service->classifySeverity(120.5, 'total_visit') === 'critical', 'total 120.5 => critical');

// 3c. Department groups & Node ID resolution (including unknown depcode)
check($service->resolveDepartmentGroup('030') === 'one_stop', '030 => one_stop');
check($service->resolveDepartmentGroup('011') === 'one_stop', '011 => one_stop');
check($service->resolveDepartmentGroup('016') === 'one_stop', '016 => one_stop');
check($service->resolveDepartmentGroup('005') === 'one_stop', '005 => one_stop');
check($service->resolveDepartmentGroup('038') === 'one_stop', '038 => one_stop');
check($service->resolveDepartmentGroup('099') === 'one_stop', 'Unknown depcode 099 defaults to one_stop');
check($service->resolveDepartmentGroup('010') === 'pharmacy', '010 => pharmacy');
check($service->resolveDepartmentGroup('007') === 'finance', '007 => finance');
check($service->resolveDepartmentGroup('031') === 'main_opd', '031 => main_opd');

check($service->resolveNodeId('030', 'OPD-ER') === 'er_030', '030 => er_030');
check($service->resolveNodeId('011', 'OPD-DENTAL') === 'dental_011', '011 => dental_011');
check($service->resolveNodeId('016', 'OPD-DOCTOR') === 'physio_016', '016 => physio_016');
check($service->resolveNodeId('005', 'OPD-DOCTOR') === 'thai_med_005', '005 => thai_med_005');
check($service->resolveNodeId('038', 'OPD-SCREEN') === 'dep_038', '038 => dep_038');
check($service->resolveNodeId('099', 'OPD-PCU') === 'dep_099', '099 => dep_099');
check($service->resolveNodeId('008', 'OPD-SCREEN') === 'post_doctor', '008 => post_doctor');
check($service->resolveNodeId('010', 'OPD-RX-DISPENSE') === 'pharmacy', '010 => pharmacy');

// 3d. Filter normalization
$norm = $service->normalizeFilters([
    'start_date' => '2026-12-10',
    'end_date' => '2026-12-01', // reversed -> should swap
    'time_window' => 'office',
    'depcode' => '31',          // 2-digit -> should pad to 031
    'bucket_minutes' => '30',
    'include_outliers' => '1',
]);
check($norm['start_date'] === '2026-12-01' && $norm['end_date'] === '2026-12-10', 'Reversed dates swapped');
check($norm['time_window'] === 'office', 'time_window=office preserved');
check($norm['depcode'] === '031', 'depcode 31 padded to 031');
check($norm['bucket_minutes'] === 30, 'bucket_minutes=30 preserved');
check($norm['include_outliers'] === true, 'include_outliers=1 parsed true');

/* ============================================================================
 * 4. Full Pipeline Verification with Realistic HOSxP XE v4 Mock Fixtures
 * ============================================================================ */
$deptCatalog = [
    '006' => 'ห้องบัตร',
    '031' => 'จุดซักประวัติ OPD',
    '009' => 'ห้องตรวจแพทย์ทั่วไป',
    '008' => 'จุดบริการหลังพบแพทย์',
    '007' => 'ห้องการเงิน',
    '010' => 'ห้องจ่ายยา',
    '030' => 'ห้องอุบัติเหตุ-ฉุกเฉิน (ER)',
    '011' => 'งานทันตกรรม',
    '016' => 'กายภาพบำบัด',
    '005' => 'แพทย์แผนไทย',
    '038' => 'คลินิกโรคเรื้อรัง (NCD)',
    '099' => 'คลินิกเฉพาะทางพิเศษ',
];

$mockVisits = [
    // V1: Full OPD spine + Lab 3-phase + re-opened screen + Post-doc + Finance + Pharmacy 3-step (total 115m)
    ['vn' => '691209080001', 'hn' => 'SYN-HN-001', 'vstdate' => '2026-12-09', 'vsttime' => '08:00:00', 'main_dep' => '009', 'is_appointed' => true, 'is_holiday' => false],
    // V2: ER One-Stop (030) in 08:30 slot (total 35m)
    ['vn' => '691209083502', 'hn' => 'SYN-HN-002', 'vstdate' => '2026-12-09', 'vsttime' => '08:35:00', 'main_dep' => '030', 'is_appointed' => false, 'is_holiday' => false],
    // V3: Dental One-Stop (011) + Finance (total 50m)
    ['vn' => '691209090003', 'hn' => 'SYN-HN-003', 'vstdate' => '2026-12-09', 'vsttime' => '09:00:00', 'main_dep' => '011', 'is_appointed' => false, 'is_holiday' => false],
    // V4: Physio (016) + Thai Med (005) (total 75m)
    ['vn' => '691209093004', 'hn' => 'SYN-HN-004', 'vstdate' => '2026-12-09', 'vsttime' => '09:30:00', 'main_dep' => '016', 'is_appointed' => true, 'is_holiday' => false],
    // V5: NCD (038) + Unknown Dynamic Clinic (099) (total 40m)
    ['vn' => '691209100005', 'hn' => 'SYN-HN-005', 'vstdate' => '2026-12-09', 'vsttime' => '10:00:00', 'main_dep' => '038', 'is_appointed' => true, 'is_holiday' => false],
    // V6: Stuck screen / Outlier (>720 min wait = 780 min)
    ['vn' => '691209081506', 'hn' => 'SYN-HN-001', 'vstdate' => '2026-12-09', 'vsttime' => '08:15:00', 'main_dep' => '009', 'is_appointed' => false, 'is_holiday' => false],
];

$mockEvents = [
    // V1 journey
    ['ovst_service_time_id' => 1, 'vn' => '691209080001', 'depcode' => '006', 'ovst_service_time_type_code' => 'OPD-NEW-VISIT', 'service_begin_datetime' => '2026-12-09 08:02:00', 'service_end_datetime' => '2026-12-09 08:05:00', 'service_time_second' => 180],
    // Re-opened screen: end_datetime is 15:00:00 (+6h50m!), but service_time_second=300 (5m -> effective_end 08:15:00)
    ['ovst_service_time_id' => 2, 'vn' => '691209080001', 'depcode' => '031', 'ovst_service_time_type_code' => 'OPD-SCREEN', 'service_begin_datetime' => '2026-12-09 08:10:00', 'service_end_datetime' => '2026-12-09 15:00:00', 'service_time_second' => 300],
    // Doctor after lab report (lab report 09:05 -> doc begin 09:20 => 15m wait_to_doctor_after_lab)
    ['ovst_service_time_id' => 3, 'vn' => '691209080001', 'depcode' => '009', 'ovst_service_time_type_code' => 'OPD-DOCTOR', 'service_begin_datetime' => '2026-12-09 09:20:00', 'service_end_datetime' => '2026-12-09 09:30:00', 'service_time_second' => 600],
    // Post-doctor (008)
    ['ovst_service_time_id' => 4, 'vn' => '691209080001', 'depcode' => '008', 'ovst_service_time_type_code' => 'OPD-SCREEN', 'service_begin_datetime' => '2026-12-09 09:35:00', 'service_end_datetime' => '2026-12-09 09:38:00', 'service_time_second' => 180],
    // Finance (007)
    ['ovst_service_time_id' => 5, 'vn' => '691209080001', 'depcode' => '007', 'ovst_service_time_type_code' => 'OPD-FINANCE', 'service_begin_datetime' => '2026-12-09 09:42:00', 'service_end_datetime' => '2026-12-09 09:45:00', 'service_time_second' => 180],
    // Pharmacy 3 sub-steps (010)
    ['ovst_service_time_id' => 6, 'vn' => '691209080001', 'depcode' => '010', 'ovst_service_time_type_code' => 'OPD-RX-ENTRY', 'service_begin_datetime' => '2026-12-09 09:48:00', 'service_end_datetime' => '2026-12-09 09:50:00', 'service_time_second' => 120],
    ['ovst_service_time_id' => 7, 'vn' => '691209080001', 'depcode' => '010', 'ovst_service_time_type_code' => 'OPD-RX-CHECK', 'service_begin_datetime' => '2026-12-09 09:52:00', 'service_end_datetime' => '2026-12-09 09:54:00', 'service_time_second' => 120],
    ['ovst_service_time_id' => 8, 'vn' => '691209080001', 'depcode' => '010', 'ovst_service_time_type_code' => 'OPD-RX-DISPENSE', 'service_begin_datetime' => '2026-12-09 09:55:00', 'service_end_datetime' => '2026-12-09 09:58:00', 'service_time_second' => 180],

    // V2: ER One-Stop (030)
    ['ovst_service_time_id' => 9, 'vn' => '691209083502', 'depcode' => '030', 'ovst_service_time_type_code' => 'OPD-ER', 'service_begin_datetime' => '2026-12-09 08:40:00', 'service_end_datetime' => '2026-12-09 09:10:00', 'service_time_second' => 1800],

    // V3: Dental (011) -> Finance (007)
    ['ovst_service_time_id' => 10, 'vn' => '691209090003', 'depcode' => '011', 'ovst_service_time_type_code' => 'OPD-DENTAL', 'service_begin_datetime' => '2026-12-09 09:15:00', 'service_end_datetime' => '2026-12-09 09:40:00', 'service_time_second' => 1500],
    ['ovst_service_time_id' => 11, 'vn' => '691209090003', 'depcode' => '007', 'ovst_service_time_type_code' => 'OPD-FINANCE', 'service_begin_datetime' => '2026-12-09 09:48:00', 'service_end_datetime' => '2026-12-09 09:50:00', 'service_time_second' => 120],

    // V4: Physio (016) -> Thai Med (005)
    ['ovst_service_time_id' => 12, 'vn' => '691209093004', 'depcode' => '016', 'ovst_service_time_type_code' => 'OPD-DOCTOR', 'service_begin_datetime' => '2026-12-09 09:50:00', 'service_end_datetime' => '2026-12-09 10:15:00', 'service_time_second' => 1500],
    ['ovst_service_time_id' => 13, 'vn' => '691209093004', 'depcode' => '005', 'ovst_service_time_type_code' => 'OPD-DOCTOR', 'service_begin_datetime' => '2026-12-09 10:25:00', 'service_end_datetime' => '2026-12-09 10:45:00', 'service_time_second' => 1200],

    // V5: NCD (038) -> Unknown Clinic (099)
    ['ovst_service_time_id' => 14, 'vn' => '691209100005', 'depcode' => '038', 'ovst_service_time_type_code' => 'OPD-SCREEN', 'service_begin_datetime' => '2026-12-09 10:08:00', 'service_end_datetime' => '2026-12-09 10:18:00', 'service_time_second' => 600],
    ['ovst_service_time_id' => 15, 'vn' => '691209100005', 'depcode' => '099', 'ovst_service_time_type_code' => 'OPD-PCU', 'service_begin_datetime' => '2026-12-09 10:28:00', 'service_end_datetime' => '2026-12-09 10:40:00', 'service_time_second' => 720],

    // V6: Outlier visit — 780 min (>720 min) gap from open_ts (08:15) to doctor (21:15)
    ['ovst_service_time_id' => 16, 'vn' => '691209081506', 'depcode' => '009', 'ovst_service_time_type_code' => 'OPD-DOCTOR', 'service_begin_datetime' => '2026-12-09 21:15:00', 'service_end_datetime' => '2026-12-09 21:25:00', 'service_time_second' => 600],
];

$mockLabs = [
    // V1 Lab: Order 08:20 -> Receive 08:30 (10m) -> Report 09:05 (35m) => Total 45m
    [
        'vn' => '691209080001',
        'lab_order_number' => 1001,
        'order_date' => '2026-12-09', 'order_time' => '08:20:00',
        'receive_date' => '2026-12-09', 'receive_time' => '08:30:00',
        'report_date' => '2026-12-09', 'report_time' => '09:05:00',
    ],
];

// Run with default include_outliers = false, bucket_minutes = 60
$report60 = $service->analyzeRawData(
    $mockVisits,
    $mockEvents,
    $mockLabs,
    $deptCatalog,
    [
        'start_date' => '2026-12-09',
        'end_date' => '2026-12-09',
        'time_window' => 'all',
        'include_outliers' => false,
        'bucket_minutes' => 60,
    ],
    '09/12/2026 11:00:00'
);

// Verify top-level contract keys
foreach (['ok', 'filters', 'sla', 'summary', 'stages', 'lab_detail', 'mindmap', 'departments', 'bottlenecks', 'density', 'filter_options'] as $k) {
    check(array_key_exists($k, $report60), "Report contains top-level key: {$k}");
}
check($report60['ok'] === true, 'Report ok === true');

// Summary checks
$sum = $report60['summary'];
check($sum['visit_count'] === 6, '6 visits matched');
check($sum['patient_count'] === 5, '5 unique patients (V1 & V6 share HN)');
check($sum['lab_visit_count'] === 1, '1 lab visit');
check($sum['department_count'] === 12, 'All 12 active departments counted');
check($sum['excluded_outlier_segments'] === 1, '1 outlier segment (>720 min) excluded');
check($sum['excluded_outlier_visits'] === 1, '1 outlier visit excluded');
// V1=118m (08:00->09:58, NOT 15:00!), V2=35m, V3=50m, V4=75m, V5=40m (V6 excluded as 790m > 720m)
checkApprox((float) $sum['max_total_min'], 118.0, 0.01, 'Max total visit is 118.0m (re-opened screen capped & >720m excluded)');
checkApprox((float) $sum['min_total_min'], 35.0, 0.01, 'Min total visit is 35.0m');
// Within 60m: V2(35), V3(50), V5(40) = 3/5 = 60%; Within 90m: +V4(75) = 4/5 = 80%; Over 90m: V1(118) = 1/5 = 20%
checkApprox((float) $sum['target_total_min'], 120.0, 0.01, 'target_total_min = 120');
checkApprox((float) $sum['within_60_pct'], 60.0, 0.01, 'within_60_pct = 60%');
checkApprox((float) $sum['within_90_pct'], 80.0, 0.01, 'within_90_pct = 80%');
checkApprox((float) $sum['within_120_pct'], 100.0, 0.01, 'within_120_pct = 100%');
checkApprox((float) $sum['over_120_pct'], 0.0, 0.01, 'over_120_pct = 0%');
checkApprox((float) $sum['over_90_pct'], 20.0, 0.01, 'over_90_pct = 20%');
check($sum['peak_slot']['slot'] === '08:00', 'Peak 60-min slot is 08:00 (3 visits: V1, V2, V6)');
check($sum['peak_slot']['count'] === 3, 'Peak 60-min slot count is 3');

// 16 Stages check
check(count($report60['stages']) === 16, 'Exactly 16 stages returned');
$stagesByKey = [];
foreach ($report60['stages'] as $st) {
    $stagesByKey[$st['key']] = $st;
}
checkApprox((float) $stagesByKey['open_to_screen']['avg_min'], 9.0, 0.01, 'open_to_screen avg = (10 + 8)/2 = 9.0m');
checkApprox((float) $stagesByKey['lab_wait_receive']['avg_min'], 10.0, 0.01, 'lab_wait_receive = 10.0m');
checkApprox((float) $stagesByKey['lab_process_report']['avg_min'], 35.0, 0.01, 'lab_process_report = 35.0m');
checkApprox((float) $stagesByKey['lab_total']['avg_min'], 45.0, 0.01, 'lab_total = 45.0m');
checkApprox((float) $stagesByKey['wait_to_doctor_after_lab']['avg_min'], 15.0, 0.01, 'wait_to_doctor_after_lab = 15.0m');
check($stagesByKey['wait_to_doctor_after_lab']['visit_count'] === 1, 'wait_to_doctor_after_lab count = 1');

// Lab 3-phase detail check
$lab = $report60['lab_detail'];
check($lab['visit_count'] === 1 && $lab['order_count'] === 1, 'Lab detail visit_count=1, order_count=1');
checkApprox((float) $lab['wait_receive']['avg_min'], 10.0, 0.01, 'Lab detail wait_receive = 10m');
checkApprox((float) $lab['process_report']['avg_min'], 35.0, 0.01, 'Lab detail process_report = 35m');
checkApprox((float) $lab['total_turnaround']['avg_min'], 45.0, 0.01, 'Lab detail total_turnaround = 45m');
check($lab['total_turnaround']['severity'] === 'ok', 'Lab detail 45m severity === ok');

// Mind-Map Nodes & Edges check
$mmNodes = [];
foreach ($report60['mindmap']['nodes'] as $node) {
    $mmNodes[$node['id']] = $node;
}
foreach (['open_visit', 'new_visit', 'screen', 'lab', 'doctor', 'post_doctor', 'finance', 'pharmacy', 'er_030', 'dental_011', 'physio_016', 'thai_med_005', 'dep_038', 'dep_099'] as $nid) {
    check(isset($mmNodes[$nid]), "Mind-Map contains node: {$nid}");
}
check($mmNodes['open_visit']['peak_slot'] === '08:00', 'open_visit root node gets real hospital peak_slot (08:00, not -)');
check(count($mmNodes['pharmacy']['sub_items']) === 3, 'Pharmacy node has 3 sub_items (ENTRY/CHECK/DISPENSE)');
check(count($mmNodes['lab']['sub_items']) === 3, 'Lab node has 3 sub_items (3 phases)');
check(count($report60['mindmap']['edges']) >= 10, 'Mind-Map has rich real transitions');

$edgeIds = array_column($report60['mindmap']['edges'], 'id');
check(in_array('screen_to_lab', $edgeIds, true), 'Mind-Map includes screen -> lab transition');
check(in_array('lab_to_doctor', $edgeIds, true), 'Mind-Map includes lab -> doctor transition');
check(in_array('doctor_to_post_doctor', $edgeIds, true), 'Mind-Map includes doctor -> post_doctor transition');
check(in_array('open_visit_to_er_030', $edgeIds, true), 'Mind-Map includes open_visit -> er_030 One-Stop transition');
check(in_array('dep_038_to_dep_099', $edgeIds, true), 'Mind-Map includes dynamic dep_038 -> dep_099 transition');

// Outlier inclusion test (include_outliers = true)
$reportWithOutliers = $service->analyzeRawData(
    $mockVisits,
    $mockEvents,
    $mockLabs,
    $deptCatalog,
    [
        'start_date' => '2026-12-09',
        'end_date' => '2026-12-09',
        'include_outliers' => true,
        'bucket_minutes' => 60,
    ]
);
check($reportWithOutliers['summary']['excluded_outlier_segments'] === 0, 'With include_outliers=true, excluded segments = 0');
check($reportWithOutliers['summary']['excluded_outlier_visits'] === 0, 'With include_outliers=true, excluded visits = 0');
check((float) $reportWithOutliers['summary']['max_total_min'] === 790.0, 'With include_outliers=true, 790m visit included');

// 30-min Density Bucketing test + office time_window filter test
$report30 = $service->analyzeRawData(
    $mockVisits,
    $mockEvents,
    $mockLabs,
    $deptCatalog,
    [
        'start_date' => '2026-12-09',
        'end_date' => '2026-12-09',
        'time_window' => 'office',
        'include_outliers' => false,
        'bucket_minutes' => 30,
    ],
    '09/12/2026 11:00:00'
);
check($report30['density']['bucket_minutes'] === 30, '30-min density bucket_minutes === 30');
check(in_array('08:30', $report30['density']['slots'], true), '30-min density includes 08:30 slot');
check(in_array('09:30', $report30['density']['slots'], true), '30-min density includes 09:30 slot');
// Under time_window=office (08:30-16:30), V1 (08:00) & V6 (08:15) excluded -> 4 visits remain (V2, V3, V4, V5)
check($report30['summary']['visit_count'] === 4, 'time_window=office filters to 08:30-16:30 (4 visits)');

// Visit timeline builder test (with re-opened screen + lab)
$timeline = $service->buildVisitTimelinePayload(
    [
        'vn' => '691209080001',
        'oqueue' => '12',
        'vstdate' => '2026-12-09',
        'open_time' => '08:00:00',
        'main_department' => 'ห้องตรวจแพทย์ทั่วไป',
    ],
    [
        ['source' => 'ovst_service_time', 'depcode' => '031', 'department' => 'จุดซักประวัติ OPD', 'type_code' => 'OPD-SCREEN', 'service_begin_datetime' => '2026-12-09 08:10:00', 'service_end_datetime' => '2026-12-09 15:00:00', 'service_time_second' => 300],
        ['source' => 'ovst_service_time', 'depcode' => '009', 'department' => 'ห้องตรวจแพทย์ทั่วไป', 'type_code' => 'OPD-DOCTOR', 'service_begin_datetime' => '2026-12-09 09:20:00', 'service_end_datetime' => '2026-12-09 09:30:00', 'service_time_second' => 600],
    ],
    [
        ['order_datetime' => '2026-12-09 08:20:00', 'receive_datetime' => '2026-12-09 08:30:00', 'report_datetime' => '2026-12-09 09:05:00'],
    ]
);
check($timeline['ok'] === true, 'Timeline ok === true');
check($timeline['visit']['vstdate_th'] === '09/12/2569', 'Timeline formats Thai BE date 09/12/2569');
check($timeline['steps'][0]['end_time'] === '08:15:00', 'Timeline caps re-opened screen end_time to 08:15:00');
checkApprox((float) $timeline['steps'][0]['service_min'], 5.0, 0.01, 'Timeline step 1 service_min = 5.0');
checkApprox((float) $timeline['labs'][0]['total_min'], 45.0, 0.01, 'Timeline lab total_min = 45.0');

// Leap day formatThaiDate check
check($service->formatThaiDate('2024-02-29') === '29/02/2567', 'formatThaiDate preserves leap day 29/02/2567');

// PDPA JSON leakage test on serialized outputs
$serializedReport = (string) json_encode($report60, JSON_UNESCAPED_UNICODE);
$serializedTimeline = (string) json_encode($timeline, JSON_UNESCAPED_UNICODE);
check(!str_contains($serializedReport, 'SYN-HN-'), 'No synthetic HN leaks in analytics JSON');
check(!preg_match('/"(?:hn|fname|lname|cid|ptname)"/i', $serializedReport), 'No PII keys in analytics JSON');
check(!preg_match('/"(?:hn|fname|lname|cid|ptname)"/i', $serializedTimeline), 'No PII keys in timeline JSON');

// Empty dataset test
$emptyReport = $service->analyzeRawData([], [], [], [], ['start_date' => '2026-12-09', 'end_date' => '2026-12-09']);
check($emptyReport['ok'] === true && $emptyReport['summary']['visit_count'] === 0, 'Empty dataset returns ok=true, visit_count=0');
check(count($emptyReport['stages']) === 16, 'Empty dataset still returns all 16 stage definitions');

/* ============================================================================
 * 5. QueueFlowWorkbook::buildSheetData() Tests (Populated & Empty)
 * ============================================================================ */
$workbook = new QueueFlowWorkbook();

// 5a. Populated report with time_window='office'
$sheetsPop = $workbook->buildSheetData($report30);
check(array_keys($sheetsPop) === ['overview', 'departments', 'mindmap', 'density'], 'Workbook produces all 4 sheet keys');
check($sheetsPop['overview']['title'] === 'ภาพรวมและขั้นตอน', 'Sheet 1 Thai title exact');
check($sheetsPop['departments']['title'] === 'สรุปรายแผนกและOneStop', 'Sheet 2 Thai title exact');
check($sheetsPop['mindmap']['title'] === 'เส้นทางรอยต่อMindMap', 'Sheet 3 Thai title exact');
check($sheetsPop['density']['title'] === 'ความหนาแน่นรายช่วงเวลา', 'Sheet 4 Thai title exact');

$metaCombined = implode(' | ', $sheetsPop['overview']['metadata']);
check(str_contains($metaCombined, '09/12/2569'), 'Workbook metadata uses Thai BE date 09/12/2569');
check(str_contains($metaCombined, 'ในเวลาราชการ (08:30–16:30)'), 'Workbook metadata maps time_window=office to Thai office-hours label');
check(str_contains($metaCombined, 'ราย 30 นาที'), 'Workbook metadata reflects 30-min bucket');

check(count($sheetsPop['overview']['stages']['rows']) === 16, 'Overview sheet has 16 stage rows');
check(count($sheetsPop['overview']['lab_summary']['rows']) === 3, 'Overview sheet has 3 lab phase rows');
check(count($sheetsPop['departments']['rows']) > 0, 'Departments sheet populated');
check(count($sheetsPop['mindmap']['rows']) > 0, 'MindMap edges sheet populated');

// Verify MindMap sheet resolves node IDs to Thai labels (not raw IDs)
$mmRowLabels = array_column($sheetsPop['mindmap']['rows'], 'from_label');
check(in_array('เปิด Visit (ovst)', $mmRowLabels, true), 'MindMap sheet resolves open_visit to Thai label');
check(!in_array('open_visit', $mmRowLabels, true), 'MindMap sheet does not leave raw open_visit ID');

// Verify Density sheet has dual tables & hospital_wave first row
check($sheetsPop['density']['count_table']['rows'][0]['is_hospital_wave'] === true, 'Density count_table row 0 is hospital_wave');
check($sheetsPop['density']['wait_table']['rows'][0]['is_hospital_wave'] === true, 'Density wait_table row 0 is hospital_wave');
check(count($sheetsPop['density']['count_table']['rows']) > 1, 'Density count_table has department rows');
check(count($sheetsPop['density']['wait_table']['rows']) === count($sheetsPop['density']['count_table']['rows']), 'Density wait_table row count matches count_table');

// 5b. Empty report (from QueueFlowService AND totally empty array)
foreach (['service_empty' => $emptyReport, 'raw_empty' => []] as $caseName => $emptyInput) {
    $sheetsEmpty = $workbook->buildSheetData($emptyInput);
    check(count($sheetsEmpty) === 4, "Workbook ({$caseName}) builds all 4 sheets cleanly");
    check($sheetsEmpty['departments']['rows'] === [], "Workbook ({$caseName}) departments rows empty");
    check($sheetsEmpty['mindmap']['rows'] === [], "Workbook ({$caseName}) mindmap rows empty");
    check(count($sheetsEmpty['density']['count_table']['rows']) === 1, "Workbook ({$caseName}) density has hospital_wave row");

    // Verify empty top_bottleneck and peak_slot show '—' cleanly, not '-' / 'เฉลี่ย 0.00 นาที'
    $kpisByLabel = [];
    foreach ($sheetsEmpty['overview']['kpis'] as $kpi) {
        $kpisByLabel[$kpi['label']] = $kpi;
    }
    check(($kpisByLabel['คอขวดอันดับ 1']['value'] ?? '') === '—', "Workbook ({$caseName}) empty bottleneck shows —");
    check(($kpisByLabel['คอขวดอันดับ 1']['note'] ?? '') === '—', "Workbook ({$caseName}) empty bottleneck note shows —");
    check(($kpisByLabel['ช่วงเวลาหนาแน่นสูงสุด (Peak Slot)']['value'] ?? '') === '—', "Workbook ({$caseName}) empty peak_slot shows —");
    check(($kpisByLabel['ช่วงเวลาหนาแน่นสูงสุด (Peak Slot)']['note'] ?? '') === '—', "Workbook ({$caseName}) empty peak_slot note shows —");
}

/* ============================================================================
 * 6. Routes, Sidebar Wiring, Blade View & Frontend Assets Contract Verification
 * ============================================================================ */
$webRoutes = (string) file_get_contents($root . '/routes/web.php');
$qfRoutes = (string) file_get_contents($root . '/routes/queue_flow.php');
$layoutBlade = (string) file_get_contents($root . '/resources/views/layouts/app.blade.php');
$indexBlade = (string) file_get_contents($root . '/resources/views/queue-flow/index.blade.php');
$dashboardJs = (string) file_get_contents($root . '/public/js/queue-flow-dashboard.js');
$mindmapJs = (string) file_get_contents($root . '/public/js/queue-flow-mindmap.js');

check(str_contains($webRoutes, "require __DIR__.'/queue_flow.php';"), 'routes/web.php requires queue_flow.php');
foreach (['queue-flow.index', 'queue-flow.data', 'queue-flow.visits', 'queue-flow.visit-timeline', 'queue-flow.export'] as $routeName) {
    check(str_contains($qfRoutes, "->name('{$routeName}')"), "routes/queue_flow.php defines {$routeName}");
}
check(str_contains($layoutBlade, "route('queue-flow.index')"), 'layouts/app.blade.php links to queue-flow.index');
check(str_contains($indexBlade, "@extends('layouts.app')"), 'index.blade.php extends layouts.app');
foreach (['queue-flow.data', 'queue-flow.visits', 'queue-flow.export'] as $r) {
    check(str_contains($indexBlade, "route('{$r}')"), "index.blade.php references route('{$r}')");
}
foreach (['css/queue-flow.css', 'js/queue-flow-mindmap.js', 'js/queue-flow-dashboard.js'] as $asset) {
    check(str_contains($indexBlade, $asset), "index.blade.php references {$asset}");
    check(is_file($root . '/public/' . $asset), "Asset file public/{$asset} exists");
}
check(str_contains($dashboardJs, 'function escapeHtml'), 'queue-flow-dashboard.js defines escapeHtml');
check(str_contains($mindmapJs, 'function escapeHtml'), 'queue-flow-mindmap.js defines escapeHtml');
check(str_contains($dashboardJs, "refresh"), 'queue-flow-dashboard.js supports refresh cache bypass');

// 7. Annual PCU blood draw exclusion (ovst.spclty = '31' = "30 เจาะเลือด"; must NOT touch spclty '30' or depcode '030' ER)
$spcltyVisits = [
    ['vn' => 'AB01', 'hn' => 'H1', 'vstdate' => '2026-12-08', 'vsttime' => '08:00:00', 'main_dep' => '053', 'spclty' => '31'],
    ['vn' => 'AB02', 'hn' => 'H2', 'vstdate' => '2026-12-08', 'vsttime' => '08:10:00', 'main_dep' => '041', 'spclty' => '30'],
    ['vn' => 'AB03', 'hn' => 'H3', 'vstdate' => '2026-12-08', 'vsttime' => '08:20:00', 'main_dep' => '030', 'spclty' => '01'],
];
$spcltyEvents = [
    ['vn' => 'AB01', 'depcode' => '053', 'ovst_service_time_type_code' => 'OPD-SCREEN', 'service_begin_datetime' => '2026-12-08 08:05:00', 'service_end_datetime' => '2026-12-08 08:07:00', 'service_time_second' => 120],
    ['vn' => 'AB02', 'depcode' => '041', 'ovst_service_time_type_code' => 'OPD-SCREEN', 'service_begin_datetime' => '2026-12-08 08:15:00', 'service_end_datetime' => '2026-12-08 08:20:00', 'service_time_second' => 300],
    ['vn' => 'AB03', 'depcode' => '030', 'ovst_service_time_type_code' => 'OPD-ER', 'service_begin_datetime' => '2026-12-08 08:22:00', 'service_end_datetime' => '2026-12-08 08:30:00', 'service_time_second' => 480],
];
$repExcluded = $service->analyzeRawData($spcltyVisits, $spcltyEvents, [], [], [
    'start_date' => '2026-12-08', 'end_date' => '2026-12-08', 'exclude_annual_blood' => '1',
]);
check((int) $repExcluded['summary']['visit_count'] === 2, 'exclude_annual_blood=1 keeps spclty 30 & depcode 030 ER, excludes spclty 31');
check((int) $repExcluded['summary']['excluded_annual_blood_visits'] === 1, 'excluded_annual_blood_visits = 1');

$repIncluded = $service->analyzeRawData($spcltyVisits, $spcltyEvents, [], [], [
    'start_date' => '2026-12-08', 'end_date' => '2026-12-08', 'exclude_annual_blood' => '0',
]);
check((int) $repIncluded['summary']['visit_count'] === 3, 'exclude_annual_blood=0 includes spclty 31');
check((int) $repIncluded['summary']['excluded_annual_blood_visits'] === 0, 'excluded_annual_blood_visits = 0 when toggle off');

echo "PASS: All {$assertions} Queue-Flow unit, SQL contract, PDPA, Excel workbook, and frontend wiring assertions passed.\n";
