<?php

declare(strict_types=1);

/**
 * Standalone PHP Unit & Contract Verification Test Suite for /queue-flow (OPD-Only)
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
 * 1. Config Verification (OPD-Only)
 * ============================================================================ */
$configPath = $root . '/config/queue_flow.php';
check(is_file($configPath), 'config/queue_flow.php exists');
$config = require $configPath;
check(is_array($config), 'config/queue_flow.php returns array');
check(($config['connection'] ?? '') === 'pgsql', 'Default DB connection is pgsql');
check(($config['timezone'] ?? '') === 'Asia/Bangkok', 'Timezone is Asia/Bangkok');
check((int) ($config['default_range_days'] ?? 0) === 7, 'default_range_days is 7');
check((int) ($config['min_valid_total_minutes'] ?? 0) === 1, 'min_valid_total_minutes is 1');
check((int) ($config['max_segment_minutes'] ?? 0) === 480, 'max_segment_minutes is 480');
check(($config['opd_only'] ?? false) === true, 'opd_only is true');
check(($config['exclude_one_stop_default'] ?? false) === true, 'exclude_one_stop_default is true');
check(($config['exclude_annual_blood_default'] ?? false) === true, 'exclude_annual_blood_default is true');
check(($config['exclude_abnormal_default'] ?? false) === true, 'exclude_abnormal_default is true');
check(($config['exclude_lunch_break_default'] ?? false) === true, 'exclude_lunch_break_default is true');
check(($config['exclude_retroactive_default'] ?? false) === true, 'exclude_retroactive_default is true');
check(($config['include_outliers_default'] ?? true) === false, 'include_outliers_default is false');

$expectedOpdDepcodes = ['006', '031', '024', '026', '027', '038', '041', '042', '040', '043', '001', '017', '009', '008', '007', '039', '010', '034', '046'];
$actualOpdDepcodes = $config['opd_allowed_depcodes'] ?? [];
check($actualOpdDepcodes === $expectedOpdDepcodes, 'opd_allowed_depcodes matches exact 19 OPD depcodes (including 024,026,027,031,038,041,042)');

foreach (['031', '024', '026', '027', '038', '041', '042'] as $opdClinicDep) {
    check(in_array($opdClinicDep, $actualOpdDepcodes, true), "OPD clinic depcode {$opdClinicDep} IS in opd_allowed_depcodes");
}

$excludedOneStopDepcodes = ['005', '011', '016', '012', '047', '030', '029', '053'];
foreach ($excludedOneStopDepcodes as $osDep) {
    check(!in_array($osDep, $actualOpdDepcodes, true), "One-Stop depcode {$osDep} is NOT in opd_allowed_depcodes");
}

$expectedExcludedTypes = ['OPD-ER', 'OPD-DENTAL', 'OPD-PCU'];
check(($config['excluded_one_stop_type_codes'] ?? []) === $expectedExcludedTypes, 'excluded_one_stop_type_codes matches ER/DENTAL/PCU');

$sla = $config['sla'] ?? [];
foreach (['wait_between_points' => [15, 30], 'lab_turnaround' => [45, 60], 'total_visit' => [90, 150]] as $group => [$ok, $warn]) {
    check(isset($sla[$group]['ok'], $sla[$group]['warn']), "SLA group {$group} defined");
    check((int) $sla[$group]['ok'] === $ok && (int) $sla[$group]['warn'] === $warn, "SLA {$group} thresholds are {$ok}/{$warn}");
    check($sla[$group]['ok'] < $sla[$group]['warn'], "SLA {$group} ok < warn");
}
check((int) ($sla['total_visit']['target'] ?? 0) === 120, 'SLA total_visit target is 120');

$expectedTypeCodes = [
    'OPD-NEW-VISIT', 'OPD-SCREEN', 'OPD-DOCTOR', 'OPD-DENTAL', 'OPD-ER',
    'OPD-PCU', 'OPD-RX-ENTRY', 'OPD-RX-CHECK', 'OPD-RX-DISPENSE', 'OPD-FINANCE',
];
foreach ($expectedTypeCodes as $tc) {
    check(!empty($config['type_labels'][$tc]), "Thai label exists for {$tc}");
}
check(($config['default_group'] ?? '') === 'main_opd', 'default_group is main_opd');
check(!isset($config['department_groups']['one_stop']), 'department_groups has no one_stop group');
check(array_keys($config['department_groups'] ?? []) === ['main_opd', 'pharmacy', 'finance', 'ancillary'], 'department_groups has 4 OPD groups');

/* ============================================================================
 * 2. SQL Files Static Contract, Named Params, OPD-Only, & PDPA Audit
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

check(str_contains($analyticsSql, 'is_one_stop_visit'), 'queue-flow-analytics.sql computes is_one_stop_visit');
check(str_contains($analyticsSql, 'NOT v.excl_one_stop'), 'queue-flow-analytics.sql filters One-Stop visits via excl_one_stop');
check(str_contains($analyticsSql, 'excluded_one_stop_visits'), 'queue-flow-analytics.sql outputs excluded_one_stop_visits');
check(str_contains($analyticsSql, 'xray_head'), 'queue-flow-analytics.sql checks xray_head');
check(!str_contains($analyticsSql, 'one_stop_service'), 'queue-flow-analytics.sql removed one_stop_service stage');
check(str_contains($visitsSql, 'is_one_stop_visit'), 'queue-flow-visits.sql computes is_one_stop_visit');
check(str_contains($visitsSql, 'xray_head'), 'queue-flow-visits.sql checks xray_head');

$expectedAnalyticsParams = [
    'bucket_minutes', 'day_type', 'depcode', 'end_date', 'exclude_abnormal', 'exclude_annual_blood',
    'exclude_lunch_break', 'exclude_one_stop', 'exclude_retroactive', 'include_outliers', 'lab_filter',
    'max_segment_minutes', 'min_valid_total_minutes', 'only_lunch_break', 'start_date', 'time_window', 'visit_group',
];
check(
    extractSqlNamedParams($analyticsSql) === $expectedAnalyticsParams,
    'queue-flow-analytics.sql named parameters match QueueFlowService bindings (17 params)'
);

$expectedVisitsParams = [
    'day_type', 'depcode', 'end_date', 'exclude_abnormal', 'exclude_annual_blood', 'exclude_lunch_break',
    'exclude_one_stop', 'exclude_retroactive', 'include_outliers', 'lab_filter', 'limit',
    'max_segment_minutes', 'min_valid_total_minutes', 'min_wait', 'node_id', 'offset',
    'only_lunch_break', 'search', 'sort', 'start_date', 'time_window', 'visit_group',
];
check(
    extractSqlNamedParams($visitsSql) === $expectedVisitsParams,
    'queue-flow-visits.sql named parameters match QueueFlowService bindings (22 params)'
);

// PDPA check: zero PII columns in SQL output SELECTs or JSONB keys
check(!preg_match('/\b(fname|lname|cid|pname|ptname)\b/i', $analyticsSql), 'Analytics SQL has zero name/CID references');
check(!preg_match('/\b(fname|lname|cid|pname|ptname)\b/i', $visitsSql), 'Visits SQL has zero name/CID references');
check(!preg_match("/'hn'\s*,/i", $analyticsSql), 'Analytics SQL never exports hn in jsonb_build_object');
$visitsFinalSelectPos = strrpos($visitsSql, 'SELECT');
$visitsFinalSelect = $visitsFinalSelectPos !== false ? substr($visitsSql, $visitsFinalSelectPos) : '';
check(!preg_match('/\bhn\b/i', $visitsFinalSelect), 'Visits SQL final SELECT never outputs hn');

// Leap-day Thai BE check (avoid Postgres + interval '543 years' clamping 29 Feb to 28 Feb)
$serviceSource = (string) file_get_contents($root . '/app/Services/QueueFlowService.php');
check(!str_contains($visitsSql, "interval '543 years'"), 'Visits SQL avoids leap-day interval 543 years bug');
check(!str_contains($serviceSource, "interval '543 years'"), 'QueueFlowService avoids leap-day interval 543 years bug');
check(str_contains($serviceSource, 'queue_flow_v9:'), 'QueueFlowService cache key bumped to queue_flow_v9:');

/* ============================================================================
 * 3. QueueFlowService Unit Tests (Timing, SLA, OPD Groups, Node Mapping)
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
check($service->classifySeverity(150.0, 'total_visit') === 'warn', 'total 150.0 => warn');
check($service->classifySeverity(150.5, 'total_visit') === 'critical', 'total 150.5 => critical');

// 3c. OPD Department groups & Node ID resolution
check($service->resolveDepartmentGroup('006') === 'main_opd', '006 => main_opd');
check($service->resolveDepartmentGroup('031') === 'main_opd', '031 => main_opd');
check($service->resolveDepartmentGroup('009') === 'main_opd', '009 => main_opd');
check($service->resolveDepartmentGroup('008') === 'main_opd', '008 => main_opd');
check($service->resolveDepartmentGroup('046') === 'main_opd', '046 => main_opd');
check($service->resolveDepartmentGroup('010') === 'pharmacy', '010 => pharmacy');
check($service->resolveDepartmentGroup('034') === 'pharmacy', '034 => pharmacy');
check($service->resolveDepartmentGroup('007') === 'finance', '007 => finance');
check($service->resolveDepartmentGroup('039') === 'finance', '039 => finance');
check($service->resolveDepartmentGroup('001') === 'ancillary', '001 => ancillary');
check($service->resolveDepartmentGroup('017') === 'ancillary', '017 => ancillary');

check($service->resolveNodeId('006', 'OPD-NEW-VISIT') === 'open_visit', '006 OPD-NEW-VISIT => open_visit');
check($service->resolveNodeId('006', 'OPD-SCREEN') === 'open_visit', '006 OPD-SCREEN => open_visit');
check($service->resolveNodeId('031', 'OPD-SCREEN') === 'screen', '031 => screen');
check($service->resolveNodeId('040', 'OPD-SCREEN') === 'screen', '040 => screen');
check($service->resolveNodeId('001', 'OPD-SCREEN') === 'lab', '001 => lab');
check($service->resolveNodeId('017', 'OPD-SCREEN') === 'lab', '017 => lab');
check($service->resolveNodeId('009', 'OPD-DOCTOR') === 'doctor', '009 => doctor');
check($service->resolveNodeId('008', 'OPD-SCREEN') === 'post_doctor', '008 => post_doctor');
check($service->resolveNodeId('046', 'OPD-SCREEN') === 'post_doctor', '046 => post_doctor');
check($service->resolveNodeId('007', 'OPD-FINANCE') === 'finance', '007 => finance');
check($service->resolveNodeId('039', 'OPD-FINANCE') === 'finance', '039 => finance');
check($service->resolveNodeId('010', 'OPD-RX-DISPENSE') === 'pharmacy', '010 => pharmacy');
check($service->resolveNodeId('034', 'OPD-RX-DISPENSE') === 'pharmacy', '034 => pharmacy');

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
check($norm['opd_only'] === true, 'normalizeFilters sets opd_only=true');
check($norm['bucket_minutes'] === 30, 'bucket_minutes=30 preserved');
check($norm['include_outliers'] === true, 'include_outliers=1 parsed true');

/* ============================================================================
 * 4. Full OPD-Only Pipeline Verification (Pure OPD Kept, All One-Stop Excluded)
 * ============================================================================ */
$deptCatalog = [
    // Allowed OPD depcodes
    '006' => 'ห้องบัตร',
    '031' => 'จุดซักประวัติ OPD',
    '009' => 'ห้องตรวจแพทย์ทั่วไป',
    '008' => 'จุดบริการหลังพบแพทย์',
    '007' => 'ห้องการเงิน',
    '039' => 'งานประกันสุขภาพ',
    '010' => 'ห้องจ่ายยา',
    // Excluded One-Stop depcodes
    '005' => 'แพทย์แผนไทย',
    '011' => 'งานทันตกรรม',
    '016' => 'กายภาพบำบัด',
    '012' => 'งานส่งเสริมสุขภาพ',
    '047' => 'คลินิกจิตเวช',
    '030' => 'ห้องอุบัติเหตุ-ฉุกเฉิน (ER)',
    '029' => 'คลินิกฝากครรภ์ (ANC)',
    '053' => 'รพ.สต.',
];

$mockVisits = [
    // === PURE OPD VISITS (3 visits) ===
    // V1: Full OPD spine + Lab 3-phase + re-opened screen + Post-doc + Finance + Pharmacy 3-step (08:00 -> 09:58 = 118m)
    ['vn' => '691209080001', 'hn' => 'SYN-HN-001', 'vstdate' => '2026-12-09', 'vsttime' => '08:00:00', 'main_dep' => '009', 'is_appointed' => true, 'is_holiday' => false],
    // V2: Pure OPD Walk-in in office hours (09:00 -> 09:55 = 55m): 031 -> 009 -> 039 -> 010
    ['vn' => '691209090002', 'hn' => 'SYN-HN-002', 'vstdate' => '2026-12-09', 'vsttime' => '09:00:00', 'main_dep' => '031', 'is_appointed' => false, 'is_holiday' => false],
    // V3: Pure OPD Outlier visit (>720 min wait = 780 min; total 790 min)
    ['vn' => '691209081503', 'hn' => 'SYN-HN-001', 'vstdate' => '2026-12-09', 'vsttime' => '08:15:00', 'main_dep' => '009', 'is_appointed' => false, 'is_holiday' => false],

    // === ONE-STOP VISITS (ALL 9 MUST BE EXCLUDED!) ===
    // OS1: แพทย์แผนไทย (005)
    ['vn' => '691209083011', 'hn' => 'SYN-OS-005', 'vstdate' => '2026-12-09', 'vsttime' => '08:30:00', 'main_dep' => '005', 'is_appointed' => false, 'is_holiday' => false],
    // OS2: ทันตกรรม (011) + Finance (007)
    ['vn' => '691209084512', 'hn' => 'SYN-OS-011', 'vstdate' => '2026-12-09', 'vsttime' => '08:45:00', 'main_dep' => '011', 'is_appointed' => false, 'is_holiday' => false],
    // OS3: กายภาพบำบัด (016)
    ['vn' => '691209091013', 'hn' => 'SYN-OS-016', 'vstdate' => '2026-12-09', 'vsttime' => '09:10:00', 'main_dep' => '016', 'is_appointed' => true, 'is_holiday' => false],
    // OS4: ส่งเสริมฯ (012)
    ['vn' => '691209092014', 'hn' => 'SYN-OS-012', 'vstdate' => '2026-12-09', 'vsttime' => '09:20:00', 'main_dep' => '012', 'is_appointed' => false, 'is_holiday' => false],
    // OS5: จิตเวช (047)
    ['vn' => '691209093015', 'hn' => 'SYN-OS-047', 'vstdate' => '2026-12-09', 'vsttime' => '09:30:00', 'main_dep' => '047', 'is_appointed' => true, 'is_holiday' => false],
    // OS6: ER (030)
    ['vn' => '691209094016', 'hn' => 'SYN-OS-030', 'vstdate' => '2026-12-09', 'vsttime' => '09:40:00', 'main_dep' => '030', 'is_appointed' => false, 'is_holiday' => false],
    // OS7: ANC (029)
    ['vn' => '691209095017', 'hn' => 'SYN-OS-029', 'vstdate' => '2026-12-09', 'vsttime' => '09:50:00', 'main_dep' => '029', 'is_appointed' => true, 'is_holiday' => false],
    // OS8: รพ.สต. (053)
    ['vn' => '691209100018', 'hn' => 'SYN-OS-053', 'vstdate' => '2026-12-09', 'vsttime' => '10:00:00', 'main_dep' => '053', 'is_appointed' => true, 'is_holiday' => false],
    // OS9: OPD main_dep (031) BUT touches One-Stop type_code (OPD-PCU) in events -> must ALSO be excluded!
    ['vn' => '691209101519', 'hn' => 'SYN-OS-PCU', 'vstdate' => '2026-12-09', 'vsttime' => '10:15:00', 'main_dep' => '031', 'is_appointed' => false, 'is_holiday' => false],
];

$mockEvents = [
    // V1 pure OPD journey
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

    // V2 pure OPD office-hours journey (09:00 -> 09:55 = 55m)
    ['ovst_service_time_id' => 9, 'vn' => '691209090002', 'depcode' => '031', 'ovst_service_time_type_code' => 'OPD-SCREEN', 'service_begin_datetime' => '2026-12-09 09:08:00', 'service_end_datetime' => '2026-12-09 09:13:00', 'service_time_second' => 300],
    ['ovst_service_time_id' => 10, 'vn' => '691209090002', 'depcode' => '009', 'ovst_service_time_type_code' => 'OPD-DOCTOR', 'service_begin_datetime' => '2026-12-09 09:25:00', 'service_end_datetime' => '2026-12-09 09:35:00', 'service_time_second' => 600],
    ['ovst_service_time_id' => 11, 'vn' => '691209090002', 'depcode' => '039', 'ovst_service_time_type_code' => 'OPD-FINANCE', 'service_begin_datetime' => '2026-12-09 09:40:00', 'service_end_datetime' => '2026-12-09 09:43:00', 'service_time_second' => 180],
    ['ovst_service_time_id' => 12, 'vn' => '691209090002', 'depcode' => '010', 'ovst_service_time_type_code' => 'OPD-RX-DISPENSE', 'service_begin_datetime' => '2026-12-09 09:50:00', 'service_end_datetime' => '2026-12-09 09:55:00', 'service_time_second' => 300],

    // V3 pure OPD outlier visit — 780 min (>720 min) gap from open_ts (08:15) to doctor (21:15)
    ['ovst_service_time_id' => 13, 'vn' => '691209081503', 'depcode' => '009', 'ovst_service_time_type_code' => 'OPD-DOCTOR', 'service_begin_datetime' => '2026-12-09 21:15:00', 'service_end_datetime' => '2026-12-09 21:25:00', 'service_time_second' => 600],

    // One-Stop events (all must be excluded!)
    ['ovst_service_time_id' => 21, 'vn' => '691209083011', 'depcode' => '005', 'ovst_service_time_type_code' => 'OPD-DOCTOR', 'service_begin_datetime' => '2026-12-09 08:35:00', 'service_end_datetime' => '2026-12-09 09:05:00', 'service_time_second' => 1800],
    ['ovst_service_time_id' => 22, 'vn' => '691209084512', 'depcode' => '011', 'ovst_service_time_type_code' => 'OPD-DENTAL', 'service_begin_datetime' => '2026-12-09 08:50:00', 'service_end_datetime' => '2026-12-09 09:15:00', 'service_time_second' => 1500],
    ['ovst_service_time_id' => 23, 'vn' => '691209084512', 'depcode' => '007', 'ovst_service_time_type_code' => 'OPD-FINANCE', 'service_begin_datetime' => '2026-12-09 09:20:00', 'service_end_datetime' => '2026-12-09 09:22:00', 'service_time_second' => 120],
    ['ovst_service_time_id' => 24, 'vn' => '691209091013', 'depcode' => '016', 'ovst_service_time_type_code' => 'OPD-DOCTOR', 'service_begin_datetime' => '2026-12-09 09:15:00', 'service_end_datetime' => '2026-12-09 09:45:00', 'service_time_second' => 1800],
    ['ovst_service_time_id' => 25, 'vn' => '691209092014', 'depcode' => '012', 'ovst_service_time_type_code' => 'OPD-PCU', 'service_begin_datetime' => '2026-12-09 09:25:00', 'service_end_datetime' => '2026-12-09 09:40:00', 'service_time_second' => 900],
    ['ovst_service_time_id' => 26, 'vn' => '691209093015', 'depcode' => '047', 'ovst_service_time_type_code' => 'OPD-DOCTOR', 'service_begin_datetime' => '2026-12-09 09:35:00', 'service_end_datetime' => '2026-12-09 09:55:00', 'service_time_second' => 1200],
    ['ovst_service_time_id' => 27, 'vn' => '691209094016', 'depcode' => '030', 'ovst_service_time_type_code' => 'OPD-ER', 'service_begin_datetime' => '2026-12-09 09:42:00', 'service_end_datetime' => '2026-12-09 10:12:00', 'service_time_second' => 1800],
    ['ovst_service_time_id' => 28, 'vn' => '691209095017', 'depcode' => '029', 'ovst_service_time_type_code' => 'OPD-SCREEN', 'service_begin_datetime' => '2026-12-09 09:55:00', 'service_end_datetime' => '2026-12-09 10:15:00', 'service_time_second' => 1200],
    ['ovst_service_time_id' => 29, 'vn' => '691209100018', 'depcode' => '053', 'ovst_service_time_type_code' => 'OPD-SCREEN', 'service_begin_datetime' => '2026-12-09 10:05:00', 'service_end_datetime' => '2026-12-09 10:20:00', 'service_time_second' => 900],
    ['ovst_service_time_id' => 30, 'vn' => '691209101519', 'depcode' => '031', 'ovst_service_time_type_code' => 'OPD-PCU', 'service_begin_datetime' => '2026-12-09 10:20:00', 'service_end_datetime' => '2026-12-09 10:30:00', 'service_time_second' => 600],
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
        'exclude_lunch_break' => false,
    ],
    '09/12/2026 11:00:00'
);

// Verify top-level contract keys (including MOPH 2570 sections)
foreach (['ok', 'filters', 'sla', 'summary', 'cohort_matrix', 'data_quality', 'time_periods', 'trends', 'stages', 'lab_detail', 'mindmap', 'departments', 'bottlenecks', 'density', 'filter_options'] as $k) {
    check(array_key_exists($k, $report60), "Report contains top-level key: {$k}");
}
check($report60['ok'] === true, 'Report ok === true');
check(($report60['filters']['opd_only'] ?? false) === true, 'Report filters.opd_only === true');

// Summary checks: ONLY the 3 pure OPD visits retained; ALL 9 One-Stop visits excluded!
$sum = $report60['summary'];
check($sum['visit_count'] === 3, 'Only 3 pure OPD visits retained (all 9 One-Stop visits excluded)');
check($sum['excluded_one_stop_visits'] === 9, 'excluded_one_stop_visits === 9 (005,011,016,012,047,030,029,038 + OPD-PCU)');
check($sum['patient_count'] === 2, '2 unique OPD patients (V1 & V3 share SYN-HN-001)');
check($sum['lab_visit_count'] === 1, '1 lab visit');
check($sum['department_count'] === 7, 'Only 7 active OPD departments counted (006,031,009,008,007,039,010)');
check($sum['excluded_outlier_segments'] === 1, '1 outlier segment (>720 min) excluded');
check($sum['excluded_outlier_visits'] === 1, '1 outlier visit excluded');

// V1=118m (08:00->09:58, NOT 15:00!), V2=55m (V3 excluded as 790m > 720m)
checkApprox((float) $sum['max_total_min'], 118.0, 0.01, 'Max total visit is 118.0m (re-opened screen capped & >720m excluded)');
checkApprox((float) $sum['min_total_min'], 55.0, 0.01, 'Min total visit is 55.0m');
checkApprox((float) $sum['target_total_min'], 120.0, 0.01, 'target_total_min = 120');
// Within 60m: V2(55) = 1/2 = 50%; Within 90m: 1/2 = 50%; Within 120m: V1(118)+V2(55) = 2/2 = 100%
checkApprox((float) $sum['within_60_pct'], 50.0, 0.01, 'within_60_pct = 50%');
checkApprox((float) $sum['within_90_pct'], 50.0, 0.01, 'within_90_pct = 50%');
checkApprox((float) $sum['within_120_pct'], 100.0, 0.01, 'within_120_pct = 100%');
checkApprox((float) $sum['over_120_pct'], 0.0, 0.01, 'over_120_pct = 0%');
check($sum['peak_slot']['slot'] === '08:00', 'Peak 60-min slot is 08:00 (2 OPD visits: V1, V3)');
check($sum['peak_slot']['count'] === 2, 'Peak 60-min slot count is 2');

// Verify ZERO One-Stop depcodes appear in departments, density.rows, or filter_options.departments
$reportedDepcodes = array_column($report60['departments'], 'depcode');
$densityDepcodes = array_column($report60['density']['rows'], 'depcode');
$filterOptDepcodes = array_column($report60['filter_options']['departments'], 'depcode');
foreach ($excludedOneStopDepcodes as $osDep) {
    check(!in_array($osDep, $reportedDepcodes, true), "Departments excludes One-Stop depcode {$osDep}");
    check(!in_array($osDep, $densityDepcodes, true), "Density rows excludes One-Stop depcode {$osDep}");
    check(!in_array($osDep, $filterOptDepcodes, true), "Filter options excludes One-Stop depcode {$osDep}");
}
foreach (['006', '031', '009', '008', '007', '039', '010'] as $opdDep) {
    check(in_array($opdDep, $reportedDepcodes, true), "Departments retains pure OPD depcode {$opdDep}");
}

// 15 Pure OPD Stages check (NO one_stop_service!)
check(count($report60['stages']) === 15, 'Exactly 15 OPD stages returned');
$stagesByKey = [];
foreach ($report60['stages'] as $st) {
    $stagesByKey[$st['key']] = $st;
}
check(!isset($stagesByKey['one_stop_service']), 'one_stop_service stage is removed');
// open_to_screen: V1 = 10m (08:00->08:10), V2 = 8m (09:00->09:08) => avg = 9.0m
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

// Mind-Map Nodes & Edges check (Pure OPD only, ZERO lane === 'one_stop')
$mmNodes = [];
foreach ($report60['mindmap']['nodes'] as $node) {
    $mmNodes[$node['id']] = $node;
    check(($node['lane'] ?? '') !== 'one_stop', "Mind-Map node {$node['id']} is not in one_stop lane");
}
check(count($mmNodes) === 7, 'Mind-Map has exactly 7 pure OPD canonical nodes (006 merged into open_visit)');
foreach (['open_visit', 'screen', 'lab', 'doctor', 'post_doctor', 'finance', 'pharmacy'] as $nid) {
    check(isset($mmNodes[$nid]), "Mind-Map contains pure OPD node: {$nid}");
}
foreach (['er_030', 'dental_011', 'physio_016', 'thai_med_005', 'dep_012', 'dep_047', 'dep_029', 'dep_038'] as $osNid) {
    check(!isset($mmNodes[$osNid]), "Mind-Map excludes One-Stop node: {$osNid}");
}
check($mmNodes['open_visit']['peak_slot'] === '08:00', 'open_visit root node gets real hospital peak_slot (08:00, not -)');
check(count($mmNodes['pharmacy']['sub_items']) === 3, 'Pharmacy node has 3 sub_items (ENTRY/CHECK/DISPENSE)');
check(count($mmNodes['lab']['sub_items']) === 3, 'Lab node has 3 sub_items (3 phases)');

$edgeIds = array_column($report60['mindmap']['edges'], 'id');
check(in_array('screen_to_lab', $edgeIds, true), 'Mind-Map includes screen -> lab transition');
check(in_array('lab_to_doctor', $edgeIds, true), 'Mind-Map includes lab -> doctor transition');
check(in_array('doctor_to_post_doctor', $edgeIds, true), 'Mind-Map includes doctor -> post_doctor transition');
check(in_array('finance_to_pharmacy', $edgeIds, true), 'Mind-Map includes finance -> pharmacy transition');
check(!in_array('open_visit_to_er_030', $edgeIds, true), 'Mind-Map excludes One-Stop ER transition');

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
        'exclude_lunch_break' => false,
        'bucket_minutes' => 60,
    ]
);
check($reportWithOutliers['summary']['excluded_outlier_segments'] === 0, 'With include_outliers=true, excluded segments = 0');
check($reportWithOutliers['summary']['excluded_outlier_visits'] === 0, 'With include_outliers=true, excluded visits = 0');
check((float) $reportWithOutliers['summary']['max_total_min'] === 790.0, 'With include_outliers=true, 790m OPD visit included');
check($reportWithOutliers['summary']['excluded_one_stop_visits'] === 9, 'With include_outliers=true, One-Stop visits still excluded (9)');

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
// Under time_window=office (08:30-16:30), V1 (08:00) & V3 (08:15) excluded -> 1 pure OPD visit remains (V2 at 09:00), while all 9 office-hour One-Stop visits are excluded
check($report30['summary']['visit_count'] === 1, 'time_window=office filters to 08:30-16:30 pure OPD (1 visit: V2)');
check($report30['summary']['excluded_one_stop_visits'] === 9, 'time_window=office still counts 9 excluded One-Stop visits');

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
check(!str_contains($serializedReport, 'SYN-OS-'), 'No One-Stop HN leaks in analytics JSON');
check(!preg_match('/"(?:hn|fname|lname|cid|ptname)"/i', $serializedReport), 'No PII keys in analytics JSON');
check(!preg_match('/"(?:hn|fname|lname|cid|ptname)"/i', $serializedTimeline), 'No PII keys in timeline JSON');

// Empty dataset test
$emptyReport = $service->analyzeRawData([], [], [], [], ['start_date' => '2026-12-09', 'end_date' => '2026-12-09']);
check($emptyReport['ok'] === true && $emptyReport['summary']['visit_count'] === 0, 'Empty dataset returns ok=true, visit_count=0');
check(count($emptyReport['stages']) === 15, 'Empty dataset still returns all 15 OPD stage definitions');

/* ============================================================================
 * 5. QueueFlowWorkbook::buildSheetData() Tests (Populated & Empty, OPD-Only)
 * ============================================================================ */
$workbook = new QueueFlowWorkbook();

// 5a. Populated report with time_window='office'
$sheetsPop = $workbook->buildSheetData($report30);
check(array_keys($sheetsPop) === ['overview', 'departments', 'mindmap', 'density'], 'Workbook produces all 4 sheet keys');
check($sheetsPop['overview']['title'] === 'ภาพรวมและขั้นตอน', 'Sheet 1 Thai title exact');
check($sheetsPop['departments']['title'] === 'สรุปรายจุดบริการOPD', 'Sheet 2 Thai title exact (สรุปรายจุดบริการOPD)');
check(mb_strlen($sheetsPop['departments']['title']) <= 31, 'Sheet 2 title length <= 31 chars');
check($sheetsPop['mindmap']['title'] === 'เส้นทางรอยต่อMindMap', 'Sheet 3 Thai title exact');
check($sheetsPop['density']['title'] === 'ความหนาแน่นรายช่วงเวลา', 'Sheet 4 Thai title exact');

$metaCombined = implode(' | ', $sheetsPop['overview']['metadata']);
check(str_contains($metaCombined, 'เฉพาะผู้ป่วยนอก OPD (ไม่รวม One-Stop Service'), 'Workbook metadata states OPD-only excluding One-Stop Service');
check(str_contains($metaCombined, '09/12/2569'), 'Workbook metadata uses Thai BE date 09/12/2569');
check(str_contains($metaCombined, 'ในเวลาราชการ (08:30–16:30)'), 'Workbook metadata maps time_window=office to Thai office-hours label');
check(str_contains($metaCombined, 'ราย 30 น.'), 'Workbook metadata reflects 30-min bucket');
check(isset($sheetsPop['overview']['reconciliation']['rows']) && count($sheetsPop['overview']['reconciliation']['rows']) >= 6, 'Overview sheet includes Visit Reconciliation table');
check(isset($sheetsPop['overview']['cohort_matrix']['rows']) && count($sheetsPop['overview']['cohort_matrix']['rows']) === 4, 'Overview sheet includes 4-Group Cohort Matrix table');
check(isset($sheetsPop['overview']['time_periods']['rows']) && count($sheetsPop['overview']['time_periods']['rows']) === 5, 'Overview sheet includes 5 Time-Period Summary table');

// Verify excluded_one_stop_visits KPI row in Sheet 1
$popKpisByLabel = [];
foreach ($sheetsPop['overview']['kpis'] as $kpi) {
    $popKpisByLabel[$kpi['label']] = $kpi;
}
$oneStopKpiLabel = 'จุดบริการ One-Stop ที่ตัดออก (ER/ทันตกรรม/แผนไทย/กายภาพ/ฯลฯ)';
check(isset($popKpisByLabel[$oneStopKpiLabel]), 'Sheet 1 includes excluded_one_stop_visits KPI row');
check((int) ($popKpisByLabel[$oneStopKpiLabel]['value'] ?? -1) === 9, 'Sheet 1 excluded_one_stop_visits KPI equals 9');

check(count($sheetsPop['overview']['stages']['rows']) === 15, 'Overview sheet has 15 OPD stage rows');
check(count($sheetsPop['overview']['lab_summary']['rows']) === 3, 'Overview sheet has 3 lab phase rows');
check(count($sheetsPop['departments']['rows']) > 0, 'Departments sheet populated');
$excelDeptCodes = array_column($sheetsPop['departments']['rows'], 'depcode');
foreach ($excludedOneStopDepcodes as $osDep) {
    check(!in_array($osDep, $excelDeptCodes, true), "Excel Sheet 2 excludes One-Stop depcode {$osDep}");
}
check(count($sheetsPop['mindmap']['rows']) > 0, 'MindMap edges sheet populated');

// Verify MindMap sheet resolves node IDs to Thai labels (not raw IDs)
$mmRowLabels = array_column($sheetsPop['mindmap']['rows'], 'from_label');
check(in_array('เปิด Visit / ห้องเวชระเบียน', $mmRowLabels, true), 'MindMap sheet resolves open_visit to Thai label');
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
check(!str_contains($indexBlade, 'data-dept-group="one_stop"'), 'index.blade.php removed One-Stop department group tab');
foreach ([
    'qfPresetStandardOpd', 'qfPresetRawAll',
    'qfExcludeOneStop', 'qfExcludeAnnualBlood', 'qfExcludeAbnormal',
    'qfExcludeLunchBreak', 'qfExcludeRetroactive', 'qfIncludeOutliers',
    'qfReconciliationBar', 'qfCohortTableBody', 'qfDataQualityBox',
    'qfTimePeriodsBody', 'qfTrendChart',
] as $elId) {
    check(str_contains($indexBlade, 'id="' . $elId . '"'), "index.blade.php includes #{$elId}");
    check(str_contains($dashboardJs, $elId), "queue-flow-dashboard.js wires #{$elId}");
}
foreach ([
    'exclude_one_stop', 'exclude_annual_blood', 'exclude_abnormal',
    'exclude_lunch_break', 'exclude_retroactive', 'include_outliers',
    'reconciliation', 'band_121_150_pct', 'over_150_pct',
    'cohort_matrix', 'data_quality', 'time_periods', 'trends',
] as $contractKey) {
    check(str_contains($dashboardJs, $contractKey), "queue-flow-dashboard.js reads/sends {$contractKey}");
}
check(str_contains($mindmapJs, 'one_stop'), 'queue-flow-mindmap.js supports optional one_stop summary row when toggle is OFF');
foreach (['queue-flow.data', 'queue-flow.visits', 'queue-flow.export'] as $r) {
    check(str_contains($indexBlade, "route('{$r}')"), "index.blade.php references route('{$r}')");
}
foreach (['css/queue-flow.css', 'js/queue-flow-mindmap.js', 'js/queue-flow-dashboard.js'] as $asset) {
    check(str_contains($indexBlade, $asset), "index.blade.php references {$asset}");
    check(is_file($root . '/public/' . $asset), "Asset file public/{$asset} exists");
}
check(str_contains($dashboardJs, 'function escapeHtml'), 'queue-flow-dashboard.js defines escapeHtml');
check(str_contains($mindmapJs, 'function escapeHtml'), 'queue-flow-mindmap.js defines escapeHtml');
check(str_contains($dashboardJs, 'refresh'), 'queue-flow-dashboard.js supports refresh cache bypass');

/* ============================================================================
 * 7. Annual PCU Blood Draw Exclusion (ovst.spclty = '31') + OPD-Only Interaction
 * ============================================================================ */
$spcltyVisits = [
    // AB01: OPD depcode 031 with spclty '31' ("30 เจาะเลือด") -> excluded when exclude_annual_blood=1
    ['vn' => 'AB01', 'hn' => 'H1', 'vstdate' => '2026-12-08', 'vsttime' => '08:00:00', 'main_dep' => '031', 'spclty' => '31'],
    // AB02: Pure OPD depcode 009 with spclty '30' (NOT annual blood) -> always kept!
    ['vn' => 'AB02', 'hn' => 'H2', 'vstdate' => '2026-12-08', 'vsttime' => '08:10:00', 'main_dep' => '009', 'spclty' => '30'],
    // AB03: One-Stop ER (depcode 030, spclty '01') -> always excluded as One-Stop!
    ['vn' => 'AB03', 'hn' => 'H3', 'vstdate' => '2026-12-08', 'vsttime' => '08:20:00', 'main_dep' => '030', 'spclty' => '01'],
];
$spcltyEvents = [
    ['vn' => 'AB01', 'depcode' => '031', 'ovst_service_time_type_code' => 'OPD-SCREEN', 'service_begin_datetime' => '2026-12-08 08:05:00', 'service_end_datetime' => '2026-12-08 08:07:00', 'service_time_second' => 120],
    ['vn' => 'AB02', 'depcode' => '009', 'ovst_service_time_type_code' => 'OPD-DOCTOR', 'service_begin_datetime' => '2026-12-08 08:15:00', 'service_end_datetime' => '2026-12-08 08:20:00', 'service_time_second' => 300],
    ['vn' => 'AB03', 'depcode' => '030', 'ovst_service_time_type_code' => 'OPD-ER', 'service_begin_datetime' => '2026-12-08 08:22:00', 'service_end_datetime' => '2026-12-08 08:30:00', 'service_time_second' => 480],
];

$repExcluded = $service->analyzeRawData($spcltyVisits, $spcltyEvents, [], [], [
    'start_date' => '2026-12-08', 'end_date' => '2026-12-08', 'exclude_annual_blood' => '1',
]);
check((int) $repExcluded['summary']['visit_count'] === 1, 'exclude_annual_blood=1 keeps pure OPD spclty 30, excludes spclty 31 and ER 030');
check((int) $repExcluded['summary']['excluded_annual_blood_visits'] === 1, 'excluded_annual_blood_visits = 1');
check((int) $repExcluded['summary']['excluded_one_stop_visits'] === 1, 'excluded_one_stop_visits = 1 (ER 030)');

$repIncluded = $service->analyzeRawData($spcltyVisits, $spcltyEvents, [], [], [
    'start_date' => '2026-12-08', 'end_date' => '2026-12-08', 'exclude_annual_blood' => '0',
]);
check((int) $repIncluded['summary']['visit_count'] === 2, 'exclude_annual_blood=0 includes OPD spclty 31 + spclty 30 (ER 030 still excluded)');
check((int) $repIncluded['summary']['excluded_annual_blood_visits'] === 0, 'excluded_annual_blood_visits = 0 when toggle off');
check((int) $repIncluded['summary']['excluded_one_stop_visits'] === 1, 'excluded_one_stop_visits = 1 even when annual blood toggle is off');

/* ============================================================================
 * 8. OPD Anomaly & Data Hygiene Guards (Admit/ER/Cancel/Z532 & Post-Dispense Batch Billing)
 * ============================================================================ */
$hygieneVisits = [
    ['vn' => 'HY01', 'hn' => 'HH1', 'vstdate' => '2026-12-04', 'vsttime' => '09:00:00', 'main_dep' => '031', 'spclty' => '01'],
    ['vn' => 'HY02', 'hn' => 'HH2', 'vstdate' => '2026-12-04', 'vsttime' => '09:05:00', 'main_dep' => '031', 'an' => '690001234'],
    ['vn' => 'HY03', 'hn' => 'HH3', 'vstdate' => '2026-12-04', 'vsttime' => '09:10:00', 'main_dep' => '031', 'is_er' => true],
    ['vn' => 'HY04', 'hn' => 'HH4', 'vstdate' => '2026-12-04', 'vsttime' => '09:15:00', 'main_dep' => '031', 'is_cancelled' => true],
    ['vn' => 'HY05', 'hn' => 'HH5', 'vstdate' => '2026-12-04', 'vsttime' => '09:20:00', 'main_dep' => '031', 'is_left_without_seen' => true],
];
$hygieneEvents = [
    // HY01: Normal OPD finished rx dispense at 10:00 (60m total), then Finance batch-closed bill at 20:02 (+602m later!)
    ['vn' => 'HY01', 'depcode' => '031', 'ovst_service_time_type_code' => 'OPD-SCREEN', 'service_begin_datetime' => '2026-12-04 09:10:00', 'service_end_datetime' => '2026-12-04 09:13:00', 'service_time_second' => 180],
    ['vn' => 'HY01', 'depcode' => '009', 'ovst_service_time_type_code' => 'OPD-DOCTOR', 'service_begin_datetime' => '2026-12-04 09:30:00', 'service_end_datetime' => '2026-12-04 09:35:00', 'service_time_second' => 300],
    ['vn' => 'HY01', 'depcode' => '010', 'ovst_service_time_type_code' => 'OPD-RX-DISPENSE', 'service_begin_datetime' => '2026-12-04 09:58:00', 'service_end_datetime' => '2026-12-04 10:00:00', 'service_time_second' => 120],
    ['vn' => 'HY01', 'depcode' => '007', 'ovst_service_time_type_code' => 'OPD-FINANCE', 'service_begin_datetime' => '2026-12-04 20:02:00', 'service_end_datetime' => '2026-12-04 20:03:00', 'service_time_second' => 60],
    // Events on abnormal visits (should be excluded at visit level)
    ['vn' => 'HY02', 'depcode' => '031', 'ovst_service_time_type_code' => 'OPD-SCREEN', 'service_begin_datetime' => '2026-12-04 09:15:00', 'service_end_datetime' => '2026-12-04 09:18:00', 'service_time_second' => 180],
    ['vn' => 'HY03', 'depcode' => '031', 'ovst_service_time_type_code' => 'OPD-SCREEN', 'service_begin_datetime' => '2026-12-04 09:20:00', 'service_end_datetime' => '2026-12-04 09:23:00', 'service_time_second' => 180],
    ['vn' => 'HY04', 'depcode' => '031', 'ovst_service_time_type_code' => 'OPD-SCREEN', 'service_begin_datetime' => '2026-12-04 09:25:00', 'service_end_datetime' => '2026-12-04 09:28:00', 'service_time_second' => 180],
    ['vn' => 'HY05', 'depcode' => '031', 'ovst_service_time_type_code' => 'OPD-SCREEN', 'service_begin_datetime' => '2026-12-04 09:30:00', 'service_end_datetime' => '2026-12-04 09:33:00', 'service_time_second' => 180],
];
$hygieneRep = $service->analyzeRawData($hygieneVisits, $hygieneEvents, [], [], [
    'start_date' => '2026-12-04', 'end_date' => '2026-12-04',
]);
check((int) $hygieneRep['summary']['visit_count'] === 1, 'Hygiene guard keeps only genuine OPD visit HY01');
check((int) $hygieneRep['summary']['excluded_abnormal_visits'] === 4, 'Hygiene guard counts all 4 abnormal visits (Admit/ER/Cancel/Z532)');
check((int) $hygieneRep['summary']['excluded_batch_billing_events'] === 1, 'Hygiene guard excludes 1 post-dispense batch billing event');
checkApprox((float) $hygieneRep['summary']['avg_total_min'], 60.0, 0.01, 'HY01 total time stops at RX-DISPENSE (60 min), not 20:03 batch billing');

$tlPayload = $service->buildVisitTimelinePayload(
    ['vn' => 'HY01', 'oqueue' => '226', 'vstdate' => '2026-12-04', 'vstdate_th' => '04/12/2569', 'open_time' => '09:00:00', 'main_department' => '031 แผนกผู้ป่วยนอก'],
    array_slice($hygieneEvents, 0, 4),
    []
);
checkApprox((float) $tlPayload['visit']['total_min'], 60.0, 0.01, 'Visit Timeline total_min excludes post-dispense batch billing (60 min)');
check(($tlPayload['steps'][3]['is_batch_billing'] ?? false) === true, 'Visit Timeline flags late 20:02 finance step as is_batch_billing=true');
check($tlPayload['steps'][3]['wait_before_min'] === null, 'Visit Timeline does not show bogus wait_before_min on batch billing step');

// Model VN 691112071022: Finance done at 11:00:54, then pharmacist batch-confirmed RX-DISPENSE at 16:10:44 (+309.8m later!)
$retroRxEvents = [
    ['vn' => 'RX01', 'depcode' => '006', 'ovst_service_time_type_code' => 'OPD-NEW-VISIT', 'service_begin_datetime' => '2026-11-12 07:10:25', 'service_end_datetime' => '2026-11-12 07:10:38', 'service_time_second' => 13],
    ['vn' => 'RX01', 'depcode' => '031', 'ovst_service_time_type_code' => 'OPD-SCREEN', 'service_begin_datetime' => '2026-11-12 08:05:08', 'service_end_datetime' => '2026-11-12 08:09:16', 'service_time_second' => 248],
    ['vn' => 'RX01', 'depcode' => '009', 'ovst_service_time_type_code' => 'OPD-DOCTOR', 'service_begin_datetime' => '2026-11-12 10:21:32', 'service_end_datetime' => '2026-11-12 10:25:06', 'service_time_second' => 214],
    ['vn' => 'RX01', 'depcode' => '010', 'ovst_service_time_type_code' => 'OPD-RX-ENTRY', 'service_begin_datetime' => '2026-11-12 10:34:16', 'service_end_datetime' => '2026-11-12 10:35:14', 'service_time_second' => 58],
    ['vn' => 'RX01', 'depcode' => '007', 'ovst_service_time_type_code' => 'OPD-FINANCE', 'service_begin_datetime' => '2026-11-12 11:00:21', 'service_end_datetime' => '2026-11-12 11:00:54', 'service_time_second' => 33],
    ['vn' => 'RX01', 'depcode' => '010', 'ovst_service_time_type_code' => 'OPD-RX-DISPENSE', 'service_begin_datetime' => '2026-11-12 16:10:44', 'service_end_datetime' => '2026-11-12 16:10:51', 'service_time_second' => 7],
];
$retroRep = $service->analyzeRawData(
    [['vn' => 'RX01', 'hn' => 'HR1', 'vstdate' => '2026-11-12', 'vsttime' => '07:10:22', 'main_dep' => '031', 'spclty' => '01']],
    $retroRxEvents,
    [],
    [],
    ['start_date' => '2026-11-12', 'end_date' => '2026-11-12']
);
check((int) $retroRep['summary']['excluded_audit_events'] === 1, 'Retroactive 16:10 RX-DISPENSE after 11:00 Finance is excluded');
checkApprox((float) $retroRep['summary']['avg_total_min'], 230.53, 0.1, 'RX01 total stops at 11:00:54 (~230.5m), NOT 16:10:51 (540.5m)');

$retroTl = $service->buildVisitTimelinePayload(
    ['vn' => 'RX01', 'oqueue' => '25', 'vstdate' => '2026-11-12', 'vstdate_th' => '12/11/2569', 'open_time' => '07:10:22', 'main_department' => '031 แผนกผู้ป่วยนอก'],
    $retroRxEvents,
    []
);
check(($retroTl['steps'][5]['is_retroactive_rx'] ?? false) === true, 'Timeline flags 16:10 RX-DISPENSE as is_retroactive_rx=true');
checkApprox((float) $retroTl['visit']['total_min'], 230.53, 0.1, 'Timeline total_min stops at 11:00:54 (~230.5m)');

/* ============================================================================
 * 9. Lunch Break Overlap Exclusion (12:00-13:00)
 * ============================================================================ */
$lunchVisits = [
    // L01: Morning visit finishing BEFORE 12:00 (09:00 -> 11:30) -> KEPT
    ['vn' => 'L01', 'hn' => 'HL1', 'vstdate' => '2026-12-08', 'vsttime' => '09:00:00', 'main_dep' => '031', 'spclty' => '01'],
    // L02: Morning visit spilling OVER 12:00 (11:10 -> 13:20) -> EXCLUDED
    ['vn' => 'L02', 'hn' => 'HL2', 'vstdate' => '2026-12-08', 'vsttime' => '11:10:00', 'main_dep' => '031', 'spclty' => '01'],
    // L03: Arriving DURING 12:00-13:00 (12:15 -> 12:50) -> EXCLUDED
    ['vn' => 'L03', 'hn' => 'HL3', 'vstdate' => '2026-12-08', 'vsttime' => '12:15:00', 'main_dep' => '031', 'spclty' => '01'],
    // L04: Afternoon visit starting AT/AFTER 13:00 (13:05 -> 14:15) -> KEPT
    ['vn' => 'L04', 'hn' => 'HL4', 'vstdate' => '2026-12-08', 'vsttime' => '13:05:00', 'main_dep' => '031', 'spclty' => '01'],
];
$lunchEvents = [
    ['vn' => 'L01', 'depcode' => '031', 'ovst_service_time_type_code' => 'OPD-SCREEN', 'service_begin_datetime' => '2026-12-08 09:10:00', 'service_end_datetime' => '2026-12-08 09:13:00', 'service_time_second' => 180],
    ['vn' => 'L01', 'depcode' => '010', 'ovst_service_time_type_code' => 'OPD-RX-DISPENSE', 'service_begin_datetime' => '2026-12-08 11:28:00', 'service_end_datetime' => '2026-12-08 11:30:00', 'service_time_second' => 120],
    ['vn' => 'L02', 'depcode' => '031', 'ovst_service_time_type_code' => 'OPD-SCREEN', 'service_begin_datetime' => '2026-12-08 11:20:00', 'service_end_datetime' => '2026-12-08 11:23:00', 'service_time_second' => 180],
    ['vn' => 'L02', 'depcode' => '010', 'ovst_service_time_type_code' => 'OPD-RX-DISPENSE', 'service_begin_datetime' => '2026-12-08 13:18:00', 'service_end_datetime' => '2026-12-08 13:20:00', 'service_time_second' => 120],
    ['vn' => 'L03', 'depcode' => '031', 'ovst_service_time_type_code' => 'OPD-SCREEN', 'service_begin_datetime' => '2026-12-08 12:48:00', 'service_end_datetime' => '2026-12-08 12:50:00', 'service_time_second' => 120],
    ['vn' => 'L04', 'depcode' => '031', 'ovst_service_time_type_code' => 'OPD-SCREEN', 'service_begin_datetime' => '2026-12-08 13:15:00', 'service_end_datetime' => '2026-12-08 13:18:00', 'service_time_second' => 180],
    ['vn' => 'L04', 'depcode' => '010', 'ovst_service_time_type_code' => 'OPD-RX-DISPENSE', 'service_begin_datetime' => '2026-12-08 14:13:00', 'service_end_datetime' => '2026-12-08 14:15:00', 'service_time_second' => 120],
];
$lunchExclRep = $service->analyzeRawData($lunchVisits, $lunchEvents, [], [], [
    'start_date' => '2026-12-08', 'end_date' => '2026-12-08', 'exclude_lunch_break' => '1',
]);
check((int) $lunchExclRep['summary']['visit_count'] === 2, 'exclude_lunch_break=1 keeps L01 (morning) & L04 (afternoon), excludes L02 & L03');
check((int) $lunchExclRep['summary']['excluded_lunch_break_visits'] === 2, 'excluded_lunch_break_visits = 2');

$lunchInclRep = $service->analyzeRawData($lunchVisits, $lunchEvents, [], [], [
    'start_date' => '2026-12-08', 'end_date' => '2026-12-08', 'exclude_lunch_break' => '0',
]);
check((int) $lunchInclRep['summary']['visit_count'] === 4, 'exclude_lunch_break=0 includes all 4 visits');
check((int) $lunchInclRep['summary']['excluded_lunch_break_visits'] === 0, 'excluded_lunch_break_visits = 0 when toggle off');

/* ============================================================================
 * 10. All 6 Filter Toggles ON (Default) vs ALL 6 OFF (100% Raw ovst) &
 *     Exact Visit Reconciliation Funnel Math + 1-480 Min Valid Range
 * ============================================================================ */
$reconVisits = [
    // R01: Normal OPD Walk-in, no Lab/X-Ray, 50m (08:00 -> 08:50), full timestamps + 1 late batch billing event
    ['vn' => 'R01', 'hn' => 'RH1', 'vstdate' => '2026-12-07', 'vsttime' => '08:00:00', 'main_dep' => '031', 'spclty' => '01', 'is_appointed' => false],
    // R02: Normal OPD Appointed + X-Ray ONLY (no Lab!), 135m (07:30 -> 09:45, band 121-150)
    ['vn' => 'R02', 'hn' => 'RH2', 'vstdate' => '2026-12-07', 'vsttime' => '07:30:00', 'main_dep' => '009', 'spclty' => '01', 'is_appointed' => true, 'has_xray' => true],
    // R03: Normal OPD Walk-in + Lab, 165m (13:10 -> 15:55, band >150)
    ['vn' => 'R03', 'hn' => 'RH3', 'vstdate' => '2026-12-14', 'vsttime' => '13:10:00', 'main_dep' => '009', 'spclty' => '01', 'is_appointed' => false],
    // R04: Normal OPD Appointed, no Lab/X-Ray, 75m (16:15 -> 17:30, after_hours, band 61-90), missing doctor (for data_quality)
    ['vn' => 'R04', 'hn' => 'RH4', 'vstdate' => '2026-12-14', 'vsttime' => '16:15:00', 'main_dep' => '031', 'spclty' => '01', 'is_appointed' => true],
    // R05: Short outlier (<1 min: 0.5 min = 30s) -> excluded when include_outliers=0, included when include_outliers=1
    ['vn' => 'R05', 'hn' => 'RH5', 'vstdate' => '2026-12-07', 'vsttime' => '09:00:00', 'main_dep' => '031', 'spclty' => '01', 'is_appointed' => false],
    // R06: Long outlier (>480 min: 490 min = 8h10m, afternoon 13:05 -> 21:15 so no lunch overlap) -> excluded when include_outliers=0, included when include_outliers=1
    ['vn' => 'R06', 'hn' => 'RH6', 'vstdate' => '2026-12-07', 'vsttime' => '13:05:00', 'main_dep' => '031', 'spclty' => '01', 'is_appointed' => false],
    // R07: One-Stop Service (Thai Med 005)
    ['vn' => 'R07', 'hn' => 'RH7', 'vstdate' => '2026-12-07', 'vsttime' => '09:15:00', 'main_dep' => '005', 'spclty' => '01', 'is_appointed' => false],
    // R08: Annual Blood (spclty 31) on OPD depcode 031
    ['vn' => 'R08', 'hn' => 'RH8', 'vstdate' => '2026-12-07', 'vsttime' => '09:20:00', 'main_dep' => '031', 'spclty' => '31', 'is_appointed' => false],
    // R09: Admit (an)
    ['vn' => 'R09', 'hn' => 'RH9', 'vstdate' => '2026-12-07', 'vsttime' => '09:25:00', 'main_dep' => '031', 'spclty' => '01', 'an' => '690099999'],
    // R10: ER (is_er)
    ['vn' => 'R10', 'hn' => 'RH10', 'vstdate' => '2026-12-07', 'vsttime' => '09:30:00', 'main_dep' => '031', 'spclty' => '01', 'is_er' => true],
    // R11: Cancelled (is_cancelled)
    ['vn' => 'R11', 'hn' => 'RH11', 'vstdate' => '2026-12-07', 'vsttime' => '09:35:00', 'main_dep' => '031', 'spclty' => '01', 'is_cancelled' => true],
    // R12: Left Without Seen Z532 (is_left_without_seen)
    ['vn' => 'R12', 'hn' => 'RH12', 'vstdate' => '2026-12-07', 'vsttime' => '09:40:00', 'main_dep' => '031', 'spclty' => '01', 'is_left_without_seen' => true],
    // R13: Lunch break overlap (11:30 -> 13:10)
    ['vn' => 'R13', 'hn' => 'RH13', 'vstdate' => '2026-12-07', 'vsttime' => '11:30:00', 'main_dep' => '031', 'spclty' => '01', 'is_appointed' => false],
];
$reconEvents = [
    // R01: 08:00 -> 08:50 (50m) + 19:00 batch billing
    ['vn' => 'R01', 'depcode' => '031', 'ovst_service_time_type_code' => 'OPD-SCREEN', 'service_begin_datetime' => '2026-12-07 08:10:00', 'service_end_datetime' => '2026-12-07 08:15:00', 'service_time_second' => 300],
    ['vn' => 'R01', 'depcode' => '009', 'ovst_service_time_type_code' => 'OPD-DOCTOR', 'service_begin_datetime' => '2026-12-07 08:25:00', 'service_end_datetime' => '2026-12-07 08:35:00', 'service_time_second' => 600],
    ['vn' => 'R01', 'depcode' => '010', 'ovst_service_time_type_code' => 'OPD-RX-DISPENSE', 'service_begin_datetime' => '2026-12-07 08:45:00', 'service_end_datetime' => '2026-12-07 08:50:00', 'service_time_second' => 300],
    ['vn' => 'R01', 'depcode' => '007', 'ovst_service_time_type_code' => 'OPD-FINANCE', 'service_begin_datetime' => '2026-12-07 19:00:00', 'service_end_datetime' => '2026-12-07 19:02:00', 'service_time_second' => 120],
    // R02: 07:30 -> 09:45 (135m, band 121-150)
    ['vn' => 'R02', 'depcode' => '031', 'ovst_service_time_type_code' => 'OPD-SCREEN', 'service_begin_datetime' => '2026-12-07 07:50:00', 'service_end_datetime' => '2026-12-07 07:55:00', 'service_time_second' => 300],
    ['vn' => 'R02', 'depcode' => '009', 'ovst_service_time_type_code' => 'OPD-DOCTOR', 'service_begin_datetime' => '2026-12-07 09:00:00', 'service_end_datetime' => '2026-12-07 09:15:00', 'service_time_second' => 900],
    ['vn' => 'R02', 'depcode' => '010', 'ovst_service_time_type_code' => 'OPD-RX-DISPENSE', 'service_begin_datetime' => '2026-12-07 09:40:00', 'service_end_datetime' => '2026-12-07 09:45:00', 'service_time_second' => 300],
    // R03: 13:10 -> 15:55 (165m, band >150)
    ['vn' => 'R03', 'depcode' => '031', 'ovst_service_time_type_code' => 'OPD-SCREEN', 'service_begin_datetime' => '2026-12-14 13:20:00', 'service_end_datetime' => '2026-12-14 13:25:00', 'service_time_second' => 300],
    ['vn' => 'R03', 'depcode' => '009', 'ovst_service_time_type_code' => 'OPD-DOCTOR', 'service_begin_datetime' => '2026-12-14 15:10:00', 'service_end_datetime' => '2026-12-14 15:25:00', 'service_time_second' => 900],
    ['vn' => 'R03', 'depcode' => '010', 'ovst_service_time_type_code' => 'OPD-RX-DISPENSE', 'service_begin_datetime' => '2026-12-14 15:50:00', 'service_end_datetime' => '2026-12-14 15:55:00', 'service_time_second' => 300],
    // R04: 16:15 -> 17:30 (75m, band 61-90), no doctor event
    ['vn' => 'R04', 'depcode' => '031', 'ovst_service_time_type_code' => 'OPD-SCREEN', 'service_begin_datetime' => '2026-12-14 16:25:00', 'service_end_datetime' => '2026-12-14 16:30:00', 'service_time_second' => 300],
    ['vn' => 'R04', 'depcode' => '010', 'ovst_service_time_type_code' => 'OPD-RX-DISPENSE', 'service_begin_datetime' => '2026-12-14 17:25:00', 'service_end_datetime' => '2026-12-14 17:30:00', 'service_time_second' => 300],
    // R05: 09:00:00 -> 09:00:30 (0.5m < 1m)
    ['vn' => 'R05', 'depcode' => '031', 'ovst_service_time_type_code' => 'OPD-SCREEN', 'service_begin_datetime' => '2026-12-07 09:00:10', 'service_end_datetime' => '2026-12-07 09:00:30', 'service_time_second' => 20],
    // R06: 13:05:00 -> 21:15:00 (490m > 480m)
    ['vn' => 'R06', 'depcode' => '031', 'ovst_service_time_type_code' => 'OPD-SCREEN', 'service_begin_datetime' => '2026-12-07 21:10:00', 'service_end_datetime' => '2026-12-07 21:15:00', 'service_time_second' => 300],
    // R07..R13 events
    ['vn' => 'R07', 'depcode' => '005', 'ovst_service_time_type_code' => 'OPD-DOCTOR', 'service_begin_datetime' => '2026-12-07 09:20:00', 'service_end_datetime' => '2026-12-07 09:40:00', 'service_time_second' => 1200],
    ['vn' => 'R08', 'depcode' => '031', 'ovst_service_time_type_code' => 'OPD-SCREEN', 'service_begin_datetime' => '2026-12-07 09:25:00', 'service_end_datetime' => '2026-12-07 09:30:00', 'service_time_second' => 300],
    ['vn' => 'R09', 'depcode' => '031', 'ovst_service_time_type_code' => 'OPD-SCREEN', 'service_begin_datetime' => '2026-12-07 09:30:00', 'service_end_datetime' => '2026-12-07 09:35:00', 'service_time_second' => 300],
    ['vn' => 'R10', 'depcode' => '031', 'ovst_service_time_type_code' => 'OPD-SCREEN', 'service_begin_datetime' => '2026-12-07 09:35:00', 'service_end_datetime' => '2026-12-07 09:40:00', 'service_time_second' => 300],
    ['vn' => 'R11', 'depcode' => '031', 'ovst_service_time_type_code' => 'OPD-SCREEN', 'service_begin_datetime' => '2026-12-07 09:40:00', 'service_end_datetime' => '2026-12-07 09:45:00', 'service_time_second' => 300],
    ['vn' => 'R12', 'depcode' => '031', 'ovst_service_time_type_code' => 'OPD-SCREEN', 'service_begin_datetime' => '2026-12-07 09:45:00', 'service_end_datetime' => '2026-12-07 09:50:00', 'service_time_second' => 300],
    ['vn' => 'R13', 'depcode' => '031', 'ovst_service_time_type_code' => 'OPD-SCREEN', 'service_begin_datetime' => '2026-12-07 11:40:00', 'service_end_datetime' => '2026-12-07 11:45:00', 'service_time_second' => 300],
    ['vn' => 'R13', 'depcode' => '010', 'ovst_service_time_type_code' => 'OPD-RX-DISPENSE', 'service_begin_datetime' => '2026-12-07 13:05:00', 'service_end_datetime' => '2026-12-07 13:10:00', 'service_time_second' => 300],
];
$reconLabs = [
    ['vn' => 'R03', 'lab_order_number' => 2001, 'order_date' => '2026-12-14', 'order_time' => '13:30:00', 'receive_date' => '2026-12-14', 'receive_time' => '13:45:00', 'report_date' => '2026-12-14', 'report_time' => '14:30:00'],
];

// 10a. ALL 6 switches ON (default standard OPD)
$repAllOn = $service->analyzeRawData($reconVisits, $reconEvents, $reconLabs, $deptCatalog, [
    'start_date' => '2026-12-07',
    'end_date' => '2026-12-14',
]);
$recOn = $repAllOn['summary']['reconciliation'];
check($recOn['raw_total_visits'] === 13, 'Reconciliation (all ON): raw_total_visits === 13');
check($recOn['excluded_one_stop'] === 1, 'Reconciliation (all ON): excluded_one_stop === 1 (R07)');
check($recOn['excluded_annual_blood'] === 1, 'Reconciliation (all ON): excluded_annual_blood === 1 (R08)');
check($recOn['excluded_admit'] === 1, 'Reconciliation (all ON): excluded_admit === 1 (R09)');
check($recOn['excluded_er'] === 1, 'Reconciliation (all ON): excluded_er === 1 (R10)');
check($recOn['excluded_cancelled'] === 1, 'Reconciliation (all ON): excluded_cancelled === 1 (R11)');
check($recOn['excluded_left_without_seen'] === 1, 'Reconciliation (all ON): excluded_left_without_seen === 1 (R12)');
check($recOn['excluded_abnormal_total'] === 4, 'Reconciliation (all ON): excluded_abnormal_total === 4');
check($recOn['excluded_lunch_break'] === 1, 'Reconciliation (all ON): excluded_lunch_break === 1 (R13)');
check($recOn['excluded_short_or_outlier_visits'] === 2, 'Reconciliation (all ON): excluded_short_or_outlier_visits === 2 (R05 <1m, R06 >480m)');
check($recOn['analyzed_visits'] === 4, 'Reconciliation (all ON): analyzed_visits === 4 (R01..R04)');
check($recOn['excluded_retroactive_events'] === 1, 'Reconciliation (all ON): excluded_retroactive_events === 1 (R01 19:00 finance)');
check(
    ($recOn['raw_total_visits']
        - $recOn['excluded_one_stop']
        - $recOn['excluded_annual_blood']
        - $recOn['excluded_abnormal_total']
        - $recOn['excluded_lunch_break']
        - $recOn['excluded_short_or_outlier_visits']) === $recOn['analyzed_visits'],
    'Exact reconciliation equation holds when all 6 switches ON (13 - 1 - 1 - 4 - 1 - 2 === 4)'
);

// 10b. ALL 6 switches OFF (100% raw ovst!)
$repAllOff = $service->analyzeRawData($reconVisits, $reconEvents, $reconLabs, $deptCatalog, [
    'start_date' => '2026-12-07',
    'end_date' => '2026-12-14',
    'exclude_one_stop' => '0',
    'exclude_annual_blood' => '0',
    'exclude_abnormal' => '0',
    'exclude_lunch_break' => '0',
    'exclude_retroactive' => '0',
    'include_outliers' => '1',
]);
$recOff = $repAllOff['summary']['reconciliation'];
check($repAllOff['summary']['visit_count'] === 13, 'ALL 6 switches OFF: visit_count === 13 (100% raw ovst)');
check($repAllOff['summary']['visit_count'] === $recOff['raw_total_visits'], 'ALL 6 switches OFF: visit_count === raw_total_visits');
check($recOff['excluded_one_stop'] === 0, 'ALL 6 switches OFF: excluded_one_stop === 0');
check($recOff['excluded_annual_blood'] === 0, 'ALL 6 switches OFF: excluded_annual_blood === 0');
check($recOff['excluded_abnormal_total'] === 0, 'ALL 6 switches OFF: excluded_abnormal_total === 0');
check($recOff['excluded_lunch_break'] === 0, 'ALL 6 switches OFF: excluded_lunch_break === 0');
check($recOff['excluded_short_or_outlier_visits'] === 0, 'ALL 6 switches OFF: excluded_short_or_outlier_visits === 0');
check($recOff['excluded_retroactive_events'] === 0, 'ALL 6 switches OFF: excluded_retroactive_events === 0');
check($recOff['analyzed_visits'] === 13, 'ALL 6 switches OFF: analyzed_visits === 13 (100% of raw visits)');
// When exclude_one_stop=0, One-Stop node (005) appears in mindmap with lane='one_stop'
$hasOneStopLane = false;
foreach ($repAllOff['mindmap']['nodes'] as $mmNode) {
    if (($mmNode['lane'] ?? '') === 'one_stop') {
        $hasOneStopLane = true;
    }
}
check($hasOneStopLane, 'When exclude_one_stop=0, mindmap includes lane=one_stop node for dep 005');

// 10c. 1-480 min valid range toggle check (include_outliers=0 vs 1 while keeping other 5 filters ON)
$repOutliersOn = $service->analyzeRawData($reconVisits, $reconEvents, $reconLabs, $deptCatalog, [
    'start_date' => '2026-12-07',
    'end_date' => '2026-12-14',
    'include_outliers' => '1',
]);
check($repOutliersOn['summary']['reconciliation']['excluded_short_or_outlier_visits'] === 0, 'include_outliers=1 keeps R05 (<1m) and R06 (>480m)');
check($repOutliersOn['summary']['reconciliation']['analyzed_visits'] === 6, 'include_outliers=1 analyzed_visits increases from 4 to 6');
checkApprox((float) $repOutliersOn['summary']['min_total_min'], 0.5, 0.01, 'include_outliers=1 includes 0.5m (<1m) visit');
checkApprox((float) $repOutliersOn['summary']['max_total_min'], 490.0, 0.01, 'include_outliers=1 includes 490m (>480m) visit');

/* ============================================================================
 * 11. MOPH 2570 Executive Sections: 5-Band Traffic-Light, 4-Group Cohort Matrix
 *     (with xray_head), Data Quality (>=80%), 5 Time Periods, Daily & Weekly Trends
 * ============================================================================ */
// 5-band Traffic-Light on $repAllOn (4 analyzed visits: R01=50m, R04=75m, R02=135m, R03=165m)
$sOn = $repAllOn['summary'];
check($sOn['valid_timed_visits'] === 4, '5-band: valid_timed_visits === 4');
checkApprox((float) $sOn['within_60_pct'], 25.0, 0.01, '5-band: <=60m is 25% (R01=50m)');
checkApprox((float) $sOn['band_61_90_pct'], 25.0, 0.01, '5-band: 61-90m is 25% (R04=75m)');
checkApprox((float) $sOn['within_90_pct'], 50.0, 0.01, '5-band: <=90m is 50%');
checkApprox((float) $sOn['band_91_120_pct'], 0.0, 0.01, '5-band: 91-120m is 0%');
checkApprox((float) $sOn['within_120_pct'], 50.0, 0.01, '5-band: <=120m is 50%');
checkApprox((float) $sOn['band_121_150_pct'], 25.0, 0.01, '5-band: 121-150m is 25% (R02=135m)');
check($sOn['band_121_150_count'] === 1, '5-band: band_121_150_count === 1');
checkApprox((float) $sOn['over_150_pct'], 25.0, 0.01, '5-band: >150m is 25% (R03=165m)');
check($sOn['over_150_count'] === 1, '5-band: over_150_count === 1');
checkApprox((float) $sOn['over_120_pct'], 50.0, 0.01, '5-band: >120m is 50%');

// 4-Group Cohort Matrix (including xray_head routing R02 to appointed_with_ancillary!)
check(count($repAllOn['cohort_matrix']) === 4, 'cohort_matrix has exactly 4 groups');
$cohortByKey = [];
foreach ($repAllOn['cohort_matrix'] as $cg) {
    $cohortByKey[$cg['group_key']] = $cg;
}
check($cohortByKey['walk_in_no_ancillary']['valid_visits'] === 1, 'Cohort walk_in_no_ancillary has R01 (1 valid visit)');
check($cohortByKey['walk_in_with_ancillary']['valid_visits'] === 1, 'Cohort walk_in_with_ancillary has R03 (Lab, 1 valid visit)');
check($cohortByKey['appointed_no_ancillary']['valid_visits'] === 1, 'Cohort appointed_no_ancillary has R04 (1 valid visit)');
check($cohortByKey['appointed_with_ancillary']['valid_visits'] === 1, 'Cohort appointed_with_ancillary has R02 (X-Ray only via xray_head, 1 valid visit)');
checkApprox((float) $cohortByKey['walk_in_no_ancillary']['pass_120_pct'], 100.0, 0.01, 'Cohort walk_in_no_ancillary pass_120_pct = 100%');
checkApprox((float) $cohortByKey['appointed_with_ancillary']['pass_120_pct'], 0.0, 0.01, 'Cohort appointed_with_ancillary pass_120_pct = 0% (135m)');

// Data Quality (>=80% standard): in $repAllOn effective_visits = 6 (R01..R06); only R01,R02,R03 have all 3 (screen+doctor+exit) => 3/6 = 50% (<80%)
$dqFail = $repAllOn['data_quality'];
check($dqFail['total_visits'] === 6, 'data_quality total_visits === 6');
checkApprox((float) $dqFail['pct_screen'], 100.0, 0.01, 'data_quality pct_screen === 100%');
checkApprox((float) $dqFail['full_completeness_pct'], 50.0, 0.01, 'data_quality full_completeness_pct === 50% (3/6)');
check($dqFail['passes_80_pct'] === false, 'data_quality passes_80_pct === false when 50% < 80%');

// Data Quality passing >=80% on $report60? Wait: test a clean 100% dataset (R01 + R02 + R03)
$repDqPass = $service->analyzeRawData(
    array_slice($reconVisits, 0, 3),
    array_slice($reconEvents, 0, 10),
    $reconLabs,
    $deptCatalog,
    ['start_date' => '2026-12-07', 'end_date' => '2026-12-14']
);
checkApprox((float) $repDqPass['data_quality']['full_completeness_pct'], 100.0, 0.01, 'data_quality full_completeness_pct === 100% when all visits have screen+doctor+exit');
check($repDqPass['data_quality']['passes_80_pct'] === true, 'data_quality passes_80_pct === true when >= 80%');

// 5 Time-Period Summary
check(count($repAllOn['time_periods']) === 5, 'time_periods returns all 5 standard periods');
$tpByKey = [];
foreach ($repAllOn['time_periods'] as $tp) {
    $tpByKey[$tp['key']] = $tp;
}
foreach (['early_morning', 'morning_peak', 'late_morning', 'afternoon', 'after_hours'] as $tpKey) {
    check(isset($tpByKey[$tpKey]), "time_periods contains {$tpKey}");
}
check($tpByKey['early_morning']['valid_visits'] === 1, 'time_periods early_morning (<08:00) has R02');
check($tpByKey['morning_peak']['valid_visits'] === 1, 'time_periods morning_peak (08:00-10:59) has R01');
check($tpByKey['afternoon']['valid_visits'] === 1, 'time_periods afternoon (13:00-15:59) has R03');
check($tpByKey['after_hours']['valid_visits'] === 1, 'time_periods after_hours (>=16:00) has R04');

// Daily & Weekly Trends (2 dates in 2 ISO weeks: 2026-12-07 & 2026-12-14)
check(count($repAllOn['trends']['daily']) === 2, 'trends.daily has 2 dates (2026-12-07 & 2026-12-14)');
check($repAllOn['trends']['daily'][0]['date'] === '2026-12-07', 'trends.daily sorted ascending (first 2026-12-07)');
check($repAllOn['trends']['daily'][0]['date_th'] === '07/12/2569', 'trends.daily formats Thai BE date_th');
check(count($repAllOn['trends']['weekly']) === 2, 'trends.weekly has 2 ISO weeks');
check(!empty($repAllOn['trends']['weekly'][0]['year_week']) && !empty($repAllOn['trends']['weekly'][0]['week_label']), 'trends.weekly includes year_week and week_label');

echo "PASS: All {$assertions} Queue-Flow MOPH 2570 KPI, 6-Toggle Reconciliation, SQL contract, PDPA, Excel workbook, and frontend wiring assertions passed.\n";
