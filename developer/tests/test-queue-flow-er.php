<?php

declare(strict_types=1);

/**
 * Standalone PHP Unit & Cross-Layer Contract Test Suite for ER Aun-Jai 2570 (/queue-flow?tab=er)
 * Run: php developer/tests/test-queue-flow-er.php
 */

$root = dirname(__DIR__, 2);

require_once $root . '/app/Services/QueueFlowErService.php';
require_once $root . '/app/Services/QueueFlowErWorkbook.php';

use App\Services\QueueFlowErService;
use App\Services\QueueFlowErWorkbook;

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

function scanForPiiKeys(mixed $data, string $path = '$'): array
{
    $forbiddenKeys = ['hn', 'cid', 'fname', 'lname', 'birthday', 'update_staff', 'vn'];
    $hits = [];
    if (is_array($data)) {
        foreach ($data as $k => $v) {
            if (is_string($k) && in_array(strtolower($k), $forbiddenKeys, true)) {
                $hits[] = "{$path}.{$k}";
            }
            $hits = array_merge($hits, scanForPiiKeys($v, "{$path}.{$k}"));
        }
    }

    return $hits;
}

function scanForRawTokensInJson(string $json, array $forbiddenValues): array
{
    $hits = [];
    foreach ($forbiddenValues as $val) {
        if ($val !== '' && strpos($json, $val) !== false) {
            $hits[] = $val;
        }
    }

    return $hits;
}

function findRowByKey(array $rows, string|int $keyValue, string $keyField = 'key'): ?array
{
    foreach ($rows as $row) {
        if (is_array($row) && (($row[$keyField] ?? null) === $keyValue)) {
            return $row;
        }
    }

    return null;
}

function findRowByLabelContains(array $rows, string $needle, string $labelField = 'label'): ?array
{
    foreach ($rows as $row) {
        if (is_array($row) && isset($row[$labelField]) && mb_strpos((string) $row[$labelField], $needle) !== false) {
            return $row;
        }
    }

    return null;
}

function collectStrings(mixed $data, array &$out = []): array
{
    if (is_string($data)) {
        $out[] = $data;
    } elseif (is_array($data)) {
        foreach ($data as $v) {
            collectStrings($v, $out);
        }
    }

    return $out;
}

/* ============================================================================
 * 1. Config Structure & ESI 1-5 Targets
 * ============================================================================ */
$configPath = $root . '/config/queue_flow.php';
check(is_file($configPath), 'config/queue_flow.php exists');
$config = require $configPath;
check(isset($config['er']) && is_array($config['er']), 'config has er section');
check(($config['opd_only'] ?? false) === true, 'OPD config opd_only remains untouched');

$er = $config['er'];
check((int) ($er['triage_target_minutes'] ?? 0) === 4, 'triage_target_minutes is 4');
check((int) ($er['formula_20_70_30']['door_to_doctor'] ?? 0) === 20, '20-70-30 door_to_doctor is 20');
check((int) ($er['formula_20_70_30']['treatment'] ?? 0) === 70, '20-70-30 treatment is 70');
check((int) ($er['formula_20_70_30']['disposition'] ?? 0) === 30, '20-70-30 disposition is 30');
check((int) ($er['formula_20_70_30']['total_los'] ?? 0) === 120, '20-70-30 total_los is 120');
check((int) ($er['observe_target_minutes'] ?? 0) === 240, 'observe_target_minutes is 240');

$esi = $er['esi_targets'] ?? [];
check(count($esi) === 5, 'esi_targets has 5 levels');
check((int) $esi[1]['wait_min'] === 0 && (int) $esi[1]['legacy_wait_min'] === 4, 'ESI 1 target is 0m primary / 4m legacy');
check((int) $esi[2]['wait_min'] === 10 && (int) $esi[2]['legacy_wait_min'] === 10, 'ESI 2 target is 10m / 10m legacy');
check((int) $esi[3]['wait_min'] === 20 && (int) $esi[3]['legacy_wait_min'] === 30, 'ESI 3 target is 20m primary / 30m legacy');
check((int) $esi[4]['wait_min'] === 60 && (int) $esi[4]['legacy_wait_min'] === 60, 'ESI 4 target is 60m / 60m legacy');
check((int) $esi[5]['wait_min'] === 120 && (int) $esi[5]['legacy_wait_min'] === 120, 'ESI 5 target is 120m / 120m legacy');

check((int) ($er['fast_track_targets']['stroke_ct'] ?? 0) === 25, 'fast_track stroke_ct is 25');
check((int) ($er['fast_track_targets']['stroke_needle'] ?? 0) === 60, 'fast_track stroke_needle is 60');
check((int) ($er['fast_track_targets']['stemi_ekg'] ?? 0) === 10, 'fast_track stemi_ekg is 10');
check((int) ($er['fast_track_targets']['stemi_balloon'] ?? 0) === 90, 'fast_track stemi_balloon is 90');
check((int) ($er['fast_track_targets']['sepsis_abx'] ?? 0) === 60, 'fast_track sepsis_abx is 60');
check(count($er['sources'] ?? []) >= 4, 'policy sources list has at least 4 entries');
foreach ($er['sources'] as $src) {
    check(str_starts_with((string) ($src['url'] ?? ''), 'https://'), 'source URL uses HTTPS: ' . ($src['id'] ?? ''));
}

/* ============================================================================
 * 2. WIN874 ASCII-only SQL & Controller/Route Security Verification
 * ============================================================================ */
$sqlPath = $root . '/resources/sql/queue-flow-er-analytics.sql';
check(is_file($sqlPath), 'ER SQL template exists');
$sqlText = (string) file_get_contents($sqlPath);
check(preg_match('/[^\x00-\x7F]/u', $sqlText) === 0, 'queue-flow-er-analytics.sql is strictly ASCII-only (WIN874-safe)');
check(stripos($sqlText, 'OPD-ER') !== false, 'SQL template references OPD-ER fallback code');
$sqlNoComments = (string) preg_replace('/--[^\r\n]*/', '', $sqlText);
check(stripos($sqlNoComments, 'o.hn') === false && stripos($sqlNoComments, 'cid') === false && stripos($sqlNoComments, 'fname') === false && stripos($sqlNoComments, 'lname') === false && stripos($sqlNoComments, 'birthday') === false && stripos($sqlNoComments, 'update_staff') === false, 'SQL template emits no raw PII columns');

$serviceSrc = (string) file_get_contents($root . '/app/Services/QueueFlowErService.php');
check(preg_match('/public function fetchRawRows.*?return \[/s', $serviceSrc, $fm) === 1, 'Located fetchRawRows() in QueueFlowErService.php');
check(preg_match('/[^\x00-\x7F]/u', $fm[0]) === 0, 'SQL strings inside fetchRawRows() are strictly ASCII-only (WIN874-safe)');

$ctrlSrc = (string) file_get_contents($root . '/app/Http/Controllers/QueueFlowErController.php');
check(preg_match('/return response\(\)->json\(\[[^;]*getMessage\(/s', $ctrlSrc) === 0, 'Controller JSON error responses do not leak $e->getMessage()');
check(strpos($ctrlSrc, 'nosniff') !== false && strpos($ctrlSrc, 'deleteFileAfterSend(true)') !== false, 'Export sets nosniff and deleteFileAfterSend');

$routesSrc = (string) file_get_contents($root . '/routes/queue_flow.php');
check(strpos($routesSrc, '/queue-flow/er/data') !== false, 'ER data route registered');
check(strpos($routesSrc, '/queue-flow/er/visits/{visitToken}') !== false, 'ER visit timeline route registered');
check(strpos($routesSrc, '[a-f0-9]{64}') !== false, 'ER visit token regex constrained to 64 hex chars');
check(strpos($routesSrc, 'throttle:mis-export') !== false, 'ER export route throttled');

/* ============================================================================
 * 3. Fixture Rows & Service Pure Computation Tests
 * ============================================================================ */
$service = new QueueFlowErService($config);
$now = new DateTimeImmutable('2026-12-22 14:00:00', new DateTimeZone('Asia/Bangkok'));

$rawRows = [
    // Visit 1: Morning, ESI 1 (Red), fast triage via time_to_triage_second (120s = 2m), Admit, full timestamps, Stroke CT/Needle + STEMI EKG/Balloon + Sepsis Abx
    [
        'vn' => '691222080001',
        'patient_bucket' => 1,
        'oqueue' => '001',
        'vstdate' => '2026-12-22',
        'vsttime' => '08:00:00',
        'enter_er_time' => '2026-12-22 08:00:00',
        'triage_datetime' => '2026-12-22 08:03:00', // overridden by time_to_triage_second=120 -> 2m
        'time_to_triage_second' => 120,
        'doctor_tx_time' => '2026-12-22 08:00:00', // 0m wait (passes ESI 1 = 0m)
        'disposition_decision_datetime' => '2026-12-22 08:50:00', // 50m treatment
        'finish_time' => '2026-12-22 09:10:00',
        'leave_datetime' => '2026-12-22 09:10:00', // 20m disposition, 70m total LOS (<= 120m)
        'er_emergency_type' => '1',
        'er_emergency_type_name' => 'Resuscitation',
        'observe_flag' => '0',
        'er_leave_status_id' => '2',
        'er_leave_status_name' => 'Admit IPD',
        'admit_flag' => 1,
        'refer_flag' => 0,
        'brain_imaging_start_datetime' => '2026-12-22 08:18:00', // 18m <= 25m
        'stroke_needle_datetime' => '2026-12-22 08:52:00', // 52m < 60m
        'ecg_performed_datetime' => '2026-12-22 08:07:00', // 7m <= 10m
        'stemi_balloon_datetime' => '2026-12-22 09:35:00', // 95m (>= 90m -> FAIL)
        'sepsis_recognition_datetime' => '2026-12-22 08:10:00',
        'antibiotics_datetime' => '2026-12-22 08:45:00', // door 45m <= 60m, rec 35m <= 60m
        'lab_order_dt' => '2026-12-22 08:05:00',
        'lab_report_dt' => '2026-12-22 09:15:00', // 70m (> 60m -> triggers lab insight)
        'xray_order_dt' => '2026-12-22 08:06:00',
        'xray_report_dt' => '2026-12-22 08:30:00', // 24m
    ],
    // Visit 2: Afternoon, ESI 3 (Yellow), wait 25m (FAIL new <=20m, PASS legacy <=30m), triage via triage_datetime (6m > 4m FAIL), fallback doctor & leave via ovst_service_time, Refer
    [
        'vn' => '691222170002',
        'patient_bucket' => 2,
        'oqueue' => '002',
        'vstdate' => '2026-12-22',
        'vsttime' => '17:00:00',
        'enter_er_time' => '2026-12-22 17:00:00',
        'triage_datetime' => '2026-12-22 17:06:00', // 6m > 4m
        'time_to_triage_second' => null,
        'doctor_tx_time' => null,
        'disposition_decision_datetime' => null,
        'finish_time' => null,
        'leave_datetime' => null,
        'ost_er_begin_dt' => '2026-12-22 17:25:00', // fallback doctor: 25m
        'ost_er_end_dt' => '2026-12-22 18:50:00', // fallback leave: 110m total LOS (<= 120m)
        'er_emergency_type' => '3',
        'er_emergency_type_name' => 'Urgent',
        'observe_flag' => '0',
        'er_leave_status_id' => '3',
        'er_leave_status_name' => 'Refer out',
        'admit_flag' => 0,
        'refer_flag' => 1,
    ],
    // Visit 3: Night, ESI 2 (Pink), Observe=1, LOS 260m (> 240m FAIL Observe & > 120m), Home discharge
    [
        'vn' => '691222010003',
        'patient_bucket' => 3,
        'oqueue' => '003',
        'vstdate' => '2026-12-22',
        'vsttime' => '01:00:00',
        'enter_er_time' => '2026-12-22 01:00:00',
        'triage_datetime' => '2026-12-22 01:04:00', // 4m (exact pass <= 4m)
        'time_to_triage_second' => null,
        'doctor_tx_time' => '2026-12-22 01:15:00', // 15m (FAIL ESI 2 = 10m, PASS 20m)
        'disposition_decision_datetime' => '2026-12-22 04:40:00', // 205m treatment
        'finish_time' => '2026-12-22 05:20:00',
        'leave_datetime' => '2026-12-22 05:20:00', // 40m disposition, 260m total LOS
        'er_emergency_type' => '2',
        'er_emergency_type_name' => 'Emergency',
        'observe_flag' => '1',
        'er_leave_status_id' => '1',
        'er_leave_status_name' => 'กลับบ้าน',
        'admit_flag' => 0,
        'refer_flag' => 0,
    ],
    // Visit 4: Morning, ESI 4 (Green), missing triage/doctor/leave timestamps (must NOT fake zeros), same patient_bucket=1 as Visit 1
    [
        'vn' => '691222090004',
        'patient_bucket' => 1,
        'oqueue' => '004',
        'vstdate' => '2026-12-22',
        'vsttime' => '09:30:00',
        'enter_er_time' => '2026-12-22 09:30:00',
        'triage_datetime' => null,
        'time_to_triage_second' => null,
        'doctor_tx_time' => null,
        'disposition_decision_datetime' => null,
        'finish_time' => null,
        'leave_datetime' => null,
        'er_emergency_type' => '4',
        'er_emergency_type_name' => 'Semi Urgent',
        'observe_flag' => '0',
        'er_leave_status_id' => '1',
        'er_leave_status_name' => 'กลับบ้าน',
        'admit_flag' => 0,
        'refer_flag' => 0,
    ],
    // Visit 5: Morning, ESI 5 (White), Observe=1, finish_time fallback for decision only (no leave_datetime -> disposition_min must be null, no fake 0)
    [
        'vn' => '691222100005',
        'patient_bucket' => 5,
        'oqueue' => '005',
        'vstdate' => '2026-12-22',
        'vsttime' => '10:00:00',
        'enter_er_time' => '2026-12-22 10:00:00',
        'triage_datetime' => null,
        'time_to_triage_second' => null,
        'doctor_tx_time' => '2026-12-22 10:30:00', // 30m <= 120m
        'disposition_decision_datetime' => null,
        'finish_time' => '2026-12-22 11:00:00', // finish_time fallback for decision & leave (60m) -> disposition_min must be null (no fake 0)
        'leave_datetime' => null,
        'er_emergency_type' => '5',
        'er_emergency_type_name' => 'Non Urgent',
        'observe_flag' => '1',
        'er_leave_status_id' => '9',
        'er_leave_status_name' => 'ปฏิเสธการรักษา', // 'other'
        'admit_flag' => 0,
        'refer_flag' => 0,
    ],
    // Visit 6: Morning, ESI 5 (White), Observe=1 with NO leave/finish timestamp (must NOT inflate Observe recorded_count)
    [
        'vn' => '691222110006',
        'patient_bucket' => 6,
        'oqueue' => '006',
        'vstdate' => '2026-12-22',
        'vsttime' => '11:00:00',
        'enter_er_time' => '2026-12-22 11:00:00',
        'triage_datetime' => null,
        'time_to_triage_second' => null,
        'doctor_tx_time' => null,
        'disposition_decision_datetime' => null,
        'finish_time' => null,
        'leave_datetime' => null,
        'er_emergency_type' => '5',
        'er_emergency_type_name' => 'Non Urgent',
        'observe_flag' => '1',
        'er_leave_status_id' => '9',
        'er_leave_status_name' => 'รอจำหน่าย', // 'other'
        'admit_flag' => 0,
        'refer_flag' => 0,
    ],
];

$schemaInfo = [
    'source' => 'synthetic',
    'available_optional_fields' => [
        'triage_datetime' => true,
        'disposition_decision_datetime' => true,
        'ovst_service_time_fallback' => true,
        'stroke_ct' => true,
        'stroke_needle' => true,
        'stemi_ekg' => true,
        'stemi_balloon' => true,
        'sepsis_abx' => true,
    ],
];

// --- 3A. Report with use_fallback = true ---
$reportFb = $service->buildReport($rawRows, [
    'start_date' => '2026-12-22',
    'end_date' => '2026-12-22',
    'use_fallback' => true,
], $schemaInfo, $now);

check($reportFb['ok'] === true, 'buildReport returns ok=true');
check($reportFb['kpi']['total_visits'] === 6, 'total_visits is 6');
check($reportFb['kpi']['unique_patients'] === 5, 'unique_patients is 5 (bucket 1 deduplicated)');

// Triage <= 4m: V1=2m (pass), V2=6m (over), V3=4m (pass), V4..V6=null
$triage = $reportFb['kpi']['triage_4m'];
check($triage['count'] === 3, 'triage count is 3 (missing excluded)');
check($triage['missing_count'] === 3, 'triage missing_count is 3');
check($triage['pass_count'] === 2, 'triage pass_count is 2 (2m & 4m)');
check($triage['over_count'] === 1, 'triage over_count is 1 (6m)');
checkApprox((float) $triage['avg_min'], 4.0, 0.1, 'triage avg_min is 4.0');
checkApprox((float) $triage['pass_pct'], 66.7, 0.2, 'triage pass_pct is 66.7%');

// Verify time_to_triage_second takes precedence over triage_datetime
$normV1 = $service->normalizeVisitRow($rawRows[0], true);
checkApprox((float) $normV1['triage_min'], 2.0, 0.01, 'V1 uses time_to_triage_second (2m) over triage_datetime (3m)');
check($normV1['triage_source'] === 'er_regist.time_to_triage_second', 'V1 triage_source tag exact');
$normV2 = $service->normalizeVisitRow($rawRows[1], true);
checkApprox((float) $normV2['triage_min'], 6.0, 0.01, 'V2 uses triage_datetime (6m)');
check($normV2['triage_source'] === 'er_regist.triage_datetime', 'V2 triage_source tag exact');
check($normV2['doctor_source'] === 'ovst_service_time' && $normV2['leave_source'] === 'ovst_service_time', 'V2 fallback source tags set');

// Verify no fake 0 disposition when only finish_time exists
$normV5 = $service->normalizeVisitRow($rawRows[4], true);
check($normV5['disposition_min'] === null, 'V5 disposition_min is null (no fake 0 from finish_time)');

// 20-70-30 & LOS with fallback=true
$door = $reportFb['kpi']['door_to_doctor'];
check($door['count'] === 4 && $door['fallback_count'] === 1, 'door_to_doctor count=4, fallback_count=1');
check($reportFb['kpi']['data_completeness']['fallback_visits'] === 1, 'fallback_visits is 1');
$los = $reportFb['kpi']['total_los'];
check($los['count'] === 4 && $los['pass_count'] === 3 && $los['over_count'] === 1, 'LOS with fallback: count=4 (70,110,60 pass; 260 over)');
checkApprox((float) $normV5['total_los_min'], 60.0, 0.01, 'V5 uses finish_time (60m) as leave fallback');

// Observe: V3 (260m > 240m), V5 (60m <= 240m), V6 (missing leave -> must NOT count as recorded)
$obs = $reportFb['kpi']['observe'];
check($obs['total_count'] === 3 && $obs['count'] === 2 && $obs['missing_count'] === 1, 'Observe total=3, count=2, missing=1');
check($obs['pass_count'] === 1 && $obs['over_count'] === 1, 'Observe pass=1 (60m), over=1 (260m)');

// Dispositions: home=2 (V3,V4), admit=1 (V1), refer=1 (V2), other=2 (V5,V6)
$disps = $reportFb['kpi']['dispositions'];
check($disps['home_count'] === 2 && $disps['admit_count'] === 1 && $disps['refer_count'] === 1 && $disps['other_count'] === 2, 'Dispositions split home=2 admit=1 refer=1 other=2');

// --- 3B. Report with use_fallback = false ---
$reportNoFb = $service->buildReport($rawRows, [
    'start_date' => '2026-12-22',
    'end_date' => '2026-12-22',
    'use_fallback' => false,
], $schemaInfo, $now);
check($reportNoFb['kpi']['door_to_doctor']['count'] === 3, 'Without fallback, V2 doctor wait is missing (count=3)');
check($reportNoFb['kpi']['door_to_doctor']['fallback_count'] === 0, 'Without fallback, fallback_count=0');
check($reportNoFb['kpi']['data_completeness']['fallback_visits'] === 0, 'Without fallback, fallback_visits=0');
check($reportNoFb['kpi']['total_los']['count'] === 3, 'Without fallback, V2 LOS is missing (count=3)');

// --- 3C. ESI 3 primary (20m) vs legacy (30m) ---
$esi3 = findRowByKey($reportFb['esi_breakdown'], 3, 'esi_level');
check($esi3 !== null, 'ESI 3 row present');
check($esi3['wait_target_min'] === 20 && $esi3['legacy_wait_target_min'] === 30, 'ESI 3 targets 20m primary / 30m legacy');
checkApprox((float) $esi3['wait_pass_pct'], 0.0, 0.1, 'ESI 3 wait 25m FAILS primary 20m (0%)');
checkApprox((float) $esi3['legacy_wait_pass_pct'], 100.0, 0.1, 'ESI 3 wait 25m PASSES legacy 30m (100%)');

// --- 3D. Fast Track populated & empty ---
check($reportFb['fast_track']['any_recorded'] === true, 'Fast track any_recorded=true');
$ftStrokeCt = findRowByKey($reportFb['fast_track']['metrics'], 'stroke_ct');
$ftStrokeNeedle = findRowByKey($reportFb['fast_track']['metrics'], 'stroke_needle');
$ftStemiEkg = findRowByKey($reportFb['fast_track']['metrics'], 'stemi_ekg');
$ftStemiBalloon = findRowByKey($reportFb['fast_track']['metrics'], 'stemi_balloon');
$ftSepsisDoor = findRowByKey($reportFb['fast_track']['metrics'], 'sepsis_door_abx');
$ftSepsisRec = findRowByKey($reportFb['fast_track']['metrics'], 'sepsis_rec_abx');
check($ftStrokeCt['recorded_count'] === 1 && $ftStrokeCt['pass_count'] === 1, 'Stroke CT 18m <= 25m passes');
check($ftStrokeNeedle['recorded_count'] === 1 && $ftStrokeNeedle['pass_count'] === 1, 'Stroke Needle 52m < 60m passes');
check($ftStemiEkg['recorded_count'] === 1 && $ftStemiEkg['pass_count'] === 1, 'STEMI EKG 7m <= 10m passes');
check($ftStemiBalloon['recorded_count'] === 1 && $ftStemiBalloon['pass_count'] === 0, 'STEMI Balloon 95m >= 90m fails');
check($ftSepsisDoor['recorded_count'] === 1 && $ftSepsisDoor['pass_count'] === 1, 'Sepsis Door-to-Abx 45m <= 60m passes');
check($ftSepsisRec['recorded_count'] === 1 && $ftSepsisRec['pass_count'] === 1, 'Sepsis Rec-to-Abx 35m <= 60m passes');

$emptyReport = $service->buildReport([], ['start_date' => '2026-12-22', 'end_date' => '2026-12-22'], $schemaInfo, $now);
check($emptyReport['fast_track']['any_recorded'] === false, 'Empty report fast_track any_recorded=false');
check($emptyReport['kpi']['triage_4m']['avg_min'] === null && $emptyReport['kpi']['triage_4m']['pass_pct'] === null, 'Empty report emits null (no fake zeros) for triage');
check($emptyReport['kpi']['total_los']['avg_min'] === null && $emptyReport['kpi']['total_los']['pass_pct'] === null, 'Empty report emits null (no fake zeros) for LOS');

// --- 3E. Shift classification, Disposition filter & esi_scope ---
check($service->classifyShift(8) === 'morning' && $service->classifyShift(15) === 'morning', 'Hours 8 & 15 => morning');
check($service->classifyShift(16) === 'afternoon' && $service->classifyShift(23) === 'afternoon', 'Hours 16 & 23 => afternoon');
check($service->classifyShift(0) === 'night' && $service->classifyShift(7) === 'night', 'Hours 0 & 7 => night');

$shifts = $reportFb['shifts'];
check(count($shifts) === 3, 'shifts has 3 entries');
check(findRowByKey($shifts, 'morning')['visit_count'] === 4, 'morning has 4 visits (V1,V4,V5,V6)');
check(findRowByKey($shifts, 'afternoon')['visit_count'] === 1, 'afternoon has 1 visit (V2)');
check(findRowByKey($shifts, 'night')['visit_count'] === 1, 'night has 1 visit (V3)');

foreach ([
    ['esi_scope' => 'urgent_1_3', 'expected' => 3],
    ['esi_scope' => 'observe', 'expected' => 3],
    ['esi_scope' => '1', 'expected' => 1],
    ['esi_scope' => '3', 'expected' => 1],
    ['esi_scope' => '5', 'expected' => 2],
    ['shift' => 'afternoon', 'expected' => 1],
    ['disposition' => 'admit', 'expected' => 1],
    ['disposition' => 'refer', 'expected' => 1],
    ['disposition' => 'home', 'expected' => 2],
    ['disposition' => 'other', 'expected' => 2],
] as $case) {
    $expected = $case['expected'];
    unset($case['expected']);
    $r = $service->buildReport($rawRows, array_merge(['start_date' => '2026-12-22', 'end_date' => '2026-12-22'], $case), $schemaInfo, $now);
    check($r['kpi']['total_visits'] === $expected, 'Filter ' . json_encode($case) . " yields {$expected} visits");
}

// --- 3F. Mind-map & Rule-based Insights ---
check(count($reportFb['mindmap']['nodes']) === 11, 'mindmap has 11 nodes');
check(count($reportFb['mindmap']['edges']) === 10, 'mindmap has 10 edges');
$insightKeys = array_column($reportFb['rule_insights'], 'key');
check(in_array('slow_triage', $insightKeys, true), 'rule_insights flags slow_triage (66.7% < 85%)');
check(in_array('lab_bottleneck', $insightKeys, true), 'rule_insights flags lab_bottleneck (70m > 60m)');
check(in_array('peak_hour', $insightKeys, true), 'rule_insights reports peak_hour');

// --- 3G. PDPA Zero-PII, HMAC Visit Tokens, Pagination, Timeline ---
$page = $service->buildVisitsPage($rawRows, [
    'start_date' => '2026-12-22',
    'end_date' => '2026-12-22',
], ['page' => 1, 'per_page' => 10, 'sort' => 'total_desc'], $now);

check($page['ok'] === true && count($page['rows']) === 6, 'Visits page returns 6 rows');
check($page['rows'][0]['queue_no'] === '003', 'Visits sorted by total_los DESC puts V3 (260m) first');
check(preg_match('/^[a-f0-9]{64}$/', $page['rows'][0]['visit_token']) === 1, 'visit_token is 64-hex HMAC-SHA256');
check(str_starts_with($page['rows'][0]['visit_ref'], '••••'), 'visit_ref is masked with ••••');

$timeline = $service->buildVisitTimeline($normV1);
check($timeline['ok'] === true && count($timeline['steps']) === 5, 'Timeline returns 5 steps');
check(count($timeline['fast_track']) === 6, 'Timeline returns 6 fast_track metrics');

$rawVns = array_column($rawRows, 'vn');
$reportJson = (string) json_encode($reportFb, JSON_UNESCAPED_UNICODE);
$visitsJson = (string) json_encode($page, JSON_UNESCAPED_UNICODE);
$timelineJson = (string) json_encode($timeline, JSON_UNESCAPED_UNICODE);
check(scanForPiiKeys($reportFb) === [], 'Report JSON has zero forbidden PII keys');
check(scanForPiiKeys($page) === [], 'Visits JSON has zero forbidden PII keys');
check(scanForPiiKeys($timeline) === [], 'Timeline JSON has zero forbidden PII keys');
check(scanForRawTokensInJson($reportJson, $rawVns) === [], 'Report JSON leaks zero raw VNs');
check(scanForRawTokensInJson($visitsJson, $rawVns) === [], 'Visits JSON leaks zero raw VNs');
check(scanForRawTokensInJson($timelineJson, $rawVns) === [], 'Timeline JSON leaks zero raw VNs');

/* ============================================================================
 * 4. Cross-Layer Workbook Verification (QueueFlowErWorkbook::buildSheetData)
 * ============================================================================ */
$workbook = new QueueFlowErWorkbook();
$sheets = $workbook->buildSheetData($reportFb);
check(array_keys($sheets) === ['overview', 'esi', 'fast_track', 'density'], 'Workbook has all 4 Thai sheets');
foreach ($sheets as $sheetKey => $sheetData) {
    $len = mb_strlen((string) $sheetData['title']);
    check($len > 0 && $len <= 31, "Sheet {$sheetKey} title length {$len} <= 31");
}

// Formula-injection sanitization check
$evilReport = $reportFb;
$evilReport['rule_insights'][] = [
    'key' => 'evil',
    'severity' => 'warn',
    'title' => '=CMD|"/C calc"!A0',
    'detail' => '+1+1',
    'recommendation' => '@SUM(A1:A2)',
];
$evilSheets = $workbook->buildSheetData($evilReport);
$lastIns = end($evilSheets['fast_track']['insights']['rows']);
check(str_starts_with($lastIns['title'], "'="), 'Excel sanitizes = formula injection');
check(str_starts_with($lastIns['detail'], "'+"), 'Excel sanitizes + formula injection');
check(str_starts_with($lastIns['recommendation'], "'@"), 'Excel sanitizes @ formula injection');

// Cross-layer data fidelity checks (EXACT service output -> workbook output!)
$ovKpis = $sheets['overview']['kpis'];
$kpiTriageRow = findRowByLabelContains($ovKpis, 'Triage');
check($kpiTriageRow !== null && $kpiTriageRow['value'] !== null, 'Workbook Overview Triage <= 4m KPI receives real pass_pct');
checkApprox((float) $kpiTriageRow['value'], 66.7, 0.2, 'Workbook Overview Triage <= 4m KPI matches 66.7%');

$kpiAdmitRow = findRowByLabelContains($ovKpis, 'Admit');
check($kpiAdmitRow !== null && abs((float) $kpiAdmitRow['value'] - 16.7) <= 0.1, 'Workbook Overview Admit KPI matches 16.7% (1/6)');
$kpiReferRow = findRowByLabelContains($ovKpis, 'Refer');
check($kpiReferRow !== null && abs((float) $kpiReferRow['value'] - 16.7) <= 0.1, 'Workbook Overview Refer KPI matches 16.7% (1/6)');
$kpiHomeRow = findRowByLabelContains($ovKpis, 'กลับบ้าน');
check($kpiHomeRow !== null && abs((float) $kpiHomeRow['value'] - 33.3) <= 0.1, 'Workbook Overview Home KPI matches 33.3% (2/6)');

// Data completeness table fidelity
$compRows = $sheets['overview']['data_completeness']['rows'];
$compArrival = findRowByLabelContains($compRows, 'arrival_at');
check($compArrival !== null && $compArrival['recorded_count'] === 6, 'Workbook completeness arrival_at recorded_count=6');
$compDoctor = findRowByLabelContains($compRows, 'doctor_at');
check($compDoctor !== null && $compDoctor['recorded_count'] === 4 && $compDoctor['fallback_count'] === 1, 'Workbook completeness doctor_at recorded=4 fallback=1');

// Observe recorded/missing fidelity in Fast Track sheet (V6 has NO leave timestamp -> recorded must be 2, NOT 3!)
$obsRows = $sheets['fast_track']['observe']['rows'];
$obsRecRow = findRowByLabelContains($obsRows, 'เคสที่มีบันทึกเวลารวมครบ');
check($obsRecRow !== null && $obsRecRow['value'] === 2, 'Workbook Observe recorded count=2 (excludes V6 missing leave)');

// ESI sheet fidelity
$esiRows = $sheets['esi']['rows'];
$wbEsi1 = findRowByKey($esiRows, 1, 'esi_level');
check($wbEsi1 !== null && $wbEsi1['avg_wait_min'] !== null, 'Workbook ESI 1 avg_wait_min populated (0.0, not null)');
check($wbEsi1['avg_los_min'] !== null && abs((float) $wbEsi1['avg_los_min'] - 70.0) <= 0.1, 'Workbook ESI 1 avg_los_min matches 70.0');
$wbEsi3 = findRowByKey($esiRows, 3, 'esi_level');
check($wbEsi3 !== null && abs((float) $wbEsi3['avg_wait_min'] - 25.0) <= 0.1, 'Workbook ESI 3 avg_wait_min matches 25.0');

// Fast Track sheet fidelity
$wbFtRows = $sheets['fast_track']['fast_track']['rows'];
$wbStrokeCt = findRowByLabelContains($wbFtRows, 'Door-to-CT');
check($wbStrokeCt !== null && $wbStrokeCt['recorded_count'] === 1, 'Workbook Fast Track Door-to-CT recorded_count=1');
$wbStemiBalloon = findRowByLabelContains($wbFtRows, 'Door-to-Balloon');
check($wbStemiBalloon !== null && $wbStemiBalloon['recorded_count'] === 1, 'Workbook Fast Track Door-to-Balloon recorded_count=1');
$wbSepsisDoor = findRowByLabelContains($wbFtRows, 'Door-to-Antibiotic');
check($wbSepsisDoor !== null && $wbSepsisDoor['recorded_count'] === 1, 'Workbook Fast Track Door-to-Antibiotic recorded_count=1');

// Density sheet shifts & 24h fidelity
$wbShifts = $sheets['density']['shifts']['rows'];
$wbMorning = findRowByKey($wbShifts, 'morning', 'key');
check($wbMorning !== null && $wbMorning['esi_1_3_count'] === 1, 'Workbook Density morning esi_1_3_count=1');
check($wbMorning['avg_wait_min'] !== null && abs((float) $wbMorning['avg_wait_min'] - 15.0) <= 0.1, 'Workbook Density morning avg_wait_min=15.0');
check($wbMorning['avg_los_min'] !== null && abs((float) $wbMorning['avg_los_min'] - 65.0) <= 0.1, 'Workbook Density morning avg_los_min=65.0');
check($wbMorning['pass_120_pct'] !== null && abs((float) $wbMorning['pass_120_pct'] - 100.0) <= 0.1, 'Workbook Density morning pass_120_pct=100.0');

$wbHours = $sheets['density']['hours']['rows'];
check(count($wbHours) === 24, 'Workbook Density has 24 hour rows');
$wbH8 = findRowByKey($wbHours, 8, 'hour');
check($wbH8 !== null && $wbH8['visit_count'] === 1 && $wbH8['esi_1_3_count'] === 1, 'Workbook Density hour 08 has 1 visit, 1 urgent');
check($wbH8['avg_los_min'] !== null && abs((float) $wbH8['avg_los_min'] - 70.0) <= 0.1, 'Workbook Density hour 08 avg_los_min=70.0');

/* ============================================================================
 * 8. Maewong HOSxP XE v4 Real-Schema Regression Tests & Missing-Field Tracker
 * ============================================================================ */
check(stripos($sqlText, 'er_leave_status_name') !== false, 'SQL template selects els.er_leave_status_name');
check(stripos($serviceSrc, 'er_leave_status_name') !== false, 'QueueFlowErService inspects er_leave_status_name');

$mwRows = [
    // Real Maewong Refer ทางกาย (id=2, empty label fallback) + triage_sec=0 placeholder (triage_datetime=null)
    [
        'vn' => '691222110101',
        'patient_bucket' => 101,
        'oqueue' => '101',
        'vstdate' => '2026-12-22',
        'vsttime' => '09:00:00',
        'enter_er_time' => '2026-12-22 09:00:00',
        'triage_datetime' => null,
        'time_to_triage_second' => 0,
        'doctor_tx_time' => null,
        'disposition_decision_datetime' => null,
        'finish_time' => '2026-12-22 09:45:00',
        'leave_datetime' => '2026-12-22 09:45:05',
        'er_emergency_type' => '2',
        'er_emergency_type_name' => 'Emergency (ชมพู)',
        'observe_flag' => '0',
        'er_leave_status_id' => '2',
        'er_leave_status_name' => '',
        'admit_flag' => 0,
        'refer_flag' => 0,
    ],
    // Real Maewong Refer ทางจิต (id=3, label='Refer ทางจิต')
    [
        'vn' => '691222110102',
        'patient_bucket' => 102,
        'oqueue' => '102',
        'vstdate' => '2026-12-22',
        'vsttime' => '10:00:00',
        'enter_er_time' => null, // missing enter_er_time -> falls back to ovst.vsttime but flagged missing!
        'triage_datetime' => '2026-12-22 10:03:00',
        'time_to_triage_second' => 180,
        'doctor_tx_time' => '2026-12-22 10:08:00',
        'disposition_decision_datetime' => '2026-12-22 10:30:00',
        'finish_time' => '2026-12-22 10:35:00',
        'leave_datetime' => '2026-12-22 10:35:10',
        'er_emergency_type' => '3',
        'er_emergency_type_name' => 'Urgency (เหลือง)',
        'observe_flag' => '0',
        'er_leave_status_id' => '3',
        'er_leave_status_name' => 'Refer ทางจิต',
        'admit_flag' => 0,
        'refer_flag' => 0,
    ],
    // Real Maewong Observe via er_leave_status_id=5 even though observe_flag='0'
    [
        'vn' => '691222110103',
        'patient_bucket' => 103,
        'oqueue' => '103',
        'vstdate' => '2026-12-22',
        'vsttime' => '11:00:00',
        'enter_er_time' => '2026-12-22 11:00:00',
        'triage_datetime' => '2026-12-22 11:02:00',
        'time_to_triage_second' => 120,
        'doctor_tx_time' => '2026-12-22 11:10:00',
        'disposition_decision_datetime' => '2026-12-22 12:00:00',
        'finish_time' => '2026-12-22 12:05:00',
        'leave_datetime' => '2026-12-22 12:05:10',
        'er_emergency_type' => '3',
        'er_emergency_type_name' => 'Urgency (เหลือง)',
        'observe_flag' => '0',
        'er_leave_status_id' => '5',
        'er_leave_status_name' => 'Observe',
        'admit_flag' => 0,
        'refer_flag' => 0,
    ],
    // Real Maewong เสียชีวิต (id=7) must be 'other', NOT 'home'
    [
        'vn' => '691222110104',
        'patient_bucket' => 104,
        'oqueue' => '104',
        'vstdate' => '2026-12-22',
        'vsttime' => '12:00:00',
        'enter_er_time' => '2026-12-22 12:00:00',
        'triage_datetime' => '2026-12-22 12:01:00',
        'time_to_triage_second' => 60,
        'doctor_tx_time' => '2026-12-22 12:01:00',
        'disposition_decision_datetime' => '2026-12-22 12:30:00',
        'finish_time' => '2026-12-22 12:35:00',
        'leave_datetime' => '2026-12-22 12:35:05',
        'er_emergency_type' => '1',
        'er_emergency_type_name' => 'Resuscitate (แดง)',
        'observe_flag' => '0',
        'er_leave_status_id' => '7',
        'er_leave_status_name' => 'เสียชีวิต',
        'admit_flag' => 0,
        'refer_flag' => 0,
    ],
    // Real Maewong รับยา (id=4) -> 'home'
    [
        'vn' => '691222110105',
        'patient_bucket' => 105,
        'oqueue' => '105',
        'vstdate' => '2026-12-22',
        'vsttime' => '13:00:00',
        'enter_er_time' => '2026-12-22 13:00:00',
        'triage_datetime' => '2026-12-22 13:02:00',
        'time_to_triage_second' => 120,
        'doctor_tx_time' => '2026-12-22 13:05:00',
        'disposition_decision_datetime' => '2026-12-22 13:20:00',
        'finish_time' => '2026-12-22 13:25:00',
        'leave_datetime' => '2026-12-22 13:25:05',
        'er_emergency_type' => '4',
        'er_emergency_type_name' => 'Semi Urgency (เขียว)',
        'observe_flag' => '0',
        'er_leave_status_id' => '4',
        'er_leave_status_name' => 'รับยา',
        'admit_flag' => 0,
        'refer_flag' => 0,
    ],
    // Real Maewong blank er_leave_status_id (no admit/refer) -> must be 'other' (NOT fake 'home') + missing leave_status
    [
        'vn' => '691222110106',
        'patient_bucket' => 106,
        'oqueue' => '106',
        'vstdate' => '2026-12-22',
        'vsttime' => '13:30:00',
        'enter_er_time' => '2026-12-22 13:30:00',
        'triage_datetime' => '2026-12-22 13:32:00',
        'time_to_triage_second' => 120,
        'doctor_tx_time' => '2026-12-22 13:35:00',
        'disposition_decision_datetime' => '2026-12-22 13:50:00',
        'finish_time' => '2026-12-22 13:55:00',
        'leave_datetime' => '2026-12-22 13:55:05',
        'er_emergency_type' => '5',
        'er_emergency_type_name' => 'Non Urgency (ขาว)',
        'observe_flag' => '0',
        'er_leave_status_id' => '',
        'er_leave_status_name' => '',
        'admit_flag' => 0,
        'refer_flag' => 0,
    ],
];

$mw1 = $service->normalizeVisitRow($mwRows[0], true);
check($mw1['disposition_code'] === 'refer', 'MW row1 id=2 (empty label) maps to refer');
check($mw1['triage_zero_placeholder'] === true && $mw1['triage_min'] === null && $mw1['pass_triage_4'] === null, 'MW row1 triage_sec=0 with null triage_datetime ignored (no fake 0m pass)');
$mw1Keys = array_column($mw1['missing_fields'], 'key');
check(in_array('triage', $mw1Keys, true) && in_array('doctor_tx_time', $mw1Keys, true) && in_array('decision_dt', $mw1Keys, true), 'MW row1 flags triage, doctor_tx_time, decision_dt missing');

$mw2 = $service->normalizeVisitRow($mwRows[1], true);
check($mw2['disposition_code'] === 'refer', 'MW row2 Refer ทางจิต maps to refer');
check($mw2['has_enter_er_time'] === false && in_array('enter_er_time', array_column($mw2['missing_fields'], 'key'), true), 'MW row2 flags missing enter_er_time even when ovst.vsttime exists');

$mw3 = $service->normalizeVisitRow($mwRows[2], true);
check($mw3['is_observe'] === true && $mw3['disposition_code'] === 'other', 'MW row3 id=5 Observe sets is_observe=true & disp=other');

$mw4 = $service->normalizeVisitRow($mwRows[3], true);
check($mw4['disposition_code'] === 'other' && $mw4['disposition_label'] === 'เสียชีวิต', 'MW row4 เสียชีวิต is other (NOT home)');

$mw5 = $service->normalizeVisitRow($mwRows[4], true);
check($mw5['disposition_code'] === 'home' && empty($mw5['missing_fields']), 'MW row5 รับยา maps to home with 0 missing fields');

$mw6 = $service->normalizeVisitRow($mwRows[5], true);
check($mw6['disposition_code'] === 'other' && in_array('leave_status', array_column($mw6['missing_fields'], 'key'), true), 'MW row6 blank leave_status is other (NOT fake home) and flagged missing');

$mwReport = $service->buildReport($mwRows, ['start_date' => '2026-12-22', 'end_date' => '2026-12-22', 'use_fallback' => true], $schemaInfo, $now);
check($mwReport['kpi']['dispositions']['refer_count'] === 2, 'MW report refer_count=2 (both id=2 and id=3)');
check($mwReport['kpi']['dispositions']['home_count'] === 1, 'MW report home_count=1 (only รับยา; blank/เสียชีวิต/Observe excluded)');
check($mwReport['kpi']['dispositions']['other_count'] === 3, 'MW report other_count=3 (Observe, เสียชีวิต, blank)');
check($mwReport['kpi']['data_completeness']['triage_zero_placeholder_count'] === 1, 'MW report flags triage_zero_placeholder_count=1');
check($mwReport['kpi']['data_completeness']['incomplete_visits'] === 3, 'MW report incomplete_visits=3 (rows 1,2,6)');
check($mwReport['kpi']['data_completeness']['complete_visits'] === 3, 'MW report complete_visits=3 (rows 3,4,5)');
check(findRowByKey($mwReport['rule_insights'], 'triage_zero_placeholder') !== null, 'MW report emits triage_zero_placeholder rule insight');

$mwPageMissing = $service->buildVisitsPage($mwRows, ['start_date' => '2026-12-22', 'end_date' => '2026-12-22'], ['missing_only' => '1', 'sort' => 'missing_desc'], $now);
check($mwPageMissing['pagination']['total'] === 3, 'missing_only returns 3 incomplete visits');
check($mwPageMissing['rows'][0]['queue_no'] === '101' && $mwPageMissing['rows'][0]['missing_count'] === 3, 'missing_desc sorts row 101 (3 missing) first');
check($mwPageMissing['missing_summary']['incomplete_visits'] === 3 && $mwPageMissing['missing_summary']['complete_visits'] === 3, 'missing_summary totals match');

$mwPageLeave = $service->buildVisitsPage($mwRows, ['start_date' => '2026-12-22', 'end_date' => '2026-12-22'], ['missing_field' => 'leave_status'], $now);
check($mwPageLeave['pagination']['total'] === 1 && $mwPageLeave['rows'][0]['queue_no'] === '106', 'missing_field=leave_status returns only queue 106');

// X-Ray uses xray_report (confirm_radiology_date/time -> confirm_read -> report -> accept) & ASCII-only
check(stripos($sqlText, 'FROM xray_report xr') !== false, 'SQL template reads X-Ray from xray_report');
check(stripos($sqlText, 'confirm_radiology_date') !== false && stripos($sqlText, 'request_date') !== false, 'SQL template uses request_date and confirm_radiology_date');
check(stripos($serviceSrc, 'confirm_radiology_date') !== false && stripos($serviceSrc, 'order_date_time') !== false, 'Service supports xray_report confirm_radiology and xray_head order_date_time fallback');
$jsSrc = (string) file_get_contents($root . '/public/js/queue-flow-er.js');
check(strpos($jsSrc, 'metricVal !== null && cnt !== null') !== false, 'Mind-Map skips duplicate count on line 3 for count-only nodes');

echo "PASS: All {$assertions} ER assertions passed.\n";
