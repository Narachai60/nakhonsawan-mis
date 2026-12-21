<?php

declare(strict_types=1);

/**
 * Comprehensive PHP Unit & Contract Verification Suite for 3D Hospital Flow Overhaul
 * Tests: config/hospital_flow.php, HospitalFlowProjector, HospitalWardInventory,
 *        HospitalFlowSource (static SQL/WIN874/PDPA), and Controllers.
 * Run: php developer/tests/test-hospital-flow.php
 */

$root = dirname(__DIR__, 2);
require_once $root . '/app/Services/HospitalFlowProjector.php';
require_once $root . '/app/Services/HospitalWardInventory.php';

use App\Services\HospitalFlowProjector;
use App\Services\HospitalWardInventory;

$assertions = 0;
function check(bool $cond, string $msg): void
{
    global $assertions;
    $assertions++;
    if (!$cond) {
        throw new RuntimeException("FAIL: {$msg}");
    }
}

$tz = new DateTimeZone('Asia/Bangkok');
$date = '2026-12-21';
$now = new DateTimeImmutable('2026-12-21 16:39:00', $tz);
$ts = static fn (string $hms): int => (new DateTimeImmutable("{$date} {$hms}", $tz))->getTimestamp();
$key = 'TEST-APP-KEY-32-BYTES-SECRET-XYZ';

/* ============================================================================
 * 1. Config Verification (config/hospital_flow.php)
 * ============================================================================ */
$config = require $root . '/config/hospital_flow.php';
check(is_array($config), 'config/hospital_flow.php returns array');
check(($config['reviewed'] ?? false) === true, 'config.reviewed === true');
check((int) ($config['refresh_seconds'] ?? 0) === 30, 'config.refresh_seconds === 30');
check(($config['timezone'] ?? '') === 'Asia/Bangkok', 'config.timezone === Asia/Bangkok');
check(($config['exit_departments'] ?? []) === ['046', '999'], 'exit_departments = [046, 999]');
check(($config['admit_departments'] ?? []) === ['045', '052'], 'admit_departments = [045, 052]');
check(($config['satellite_departments'] ?? []) === ['053'], 'satellite_departments = [053]');
check(($config['satellite_spclty'] ?? []) === ['31', '031'], 'satellite_spclty = [31, 031]');
check(($config['backoffice_departments'] ?? []) === ['039'], 'backoffice_departments = [039]');
check(($config['home_delivery_rx_departments'] ?? []) === ['034'], 'home_delivery_rx_departments = [034]');

$expectedZoneOrder = [
    'registration', 'screening', 'doctor', 'lab', 'xray', 'finance', 'pharmacy',
    'er', 'anc', 'dental', 'tb', 'thai_med', 'rehab', 'pp', 'psych',
];
check(array_keys($config['zones'] ?? []) === $expectedZoneOrder, 'All 15 Maewong zones defined in exact campus order');
check(($config['zones']['lab']['departments'] ?? []) === ['001'], 'lab zone contains ONLY 001 (017 and 003 removed)');
check(($config['zones']['xray']['departments'] ?? []) === ['017'], 'xray zone maps 017');
check(($config['zones']['finance']['departments'] ?? []) === ['007'], 'finance zone contains ONLY 007 (039 removed)');
check(($config['zones']['pharmacy']['departments'] ?? []) === ['010'], 'pharmacy zone contains ONLY 010 (034 removed)');
check(($config['zones']['thai_med']['departments'] ?? []) === ['005'], 'thai_med zone maps 005');
check(($config['zones']['rehab']['departments'] ?? []) === ['016', '025'], 'rehab zone maps 016 and 025');
check(($config['zones']['anc']['departments'] ?? []) === ['029', '004', '019'], 'anc zone maps 029, 004, 019 in Admin building');
check(($config['zones']['pp']['departments'] ?? []) === ['012', '002'], 'pp zone maps 012, 002 in Anniversary building');
check(($config['zones']['tb']['departments'] ?? []) === ['028'], 'tb zone maps 028 in Admin building');
check(($config['zones']['psych']['departments'] ?? []) === ['047'], 'psych zone maps 047 in Anniversary building');
check(($config['zones']['dental']['departments'] ?? []) === ['011'], 'dental zone maps 011');
check(($config['zones']['er']['departments'] ?? []) === ['030'], 'er zone maps 030');

foreach ($config['zones'] as $zk => $z) {
    check(isset($z['wing'], $z['group'], $z['order'], $z['code'], $z['capacity']), "Zone {$zk} has wing/group/order/code/capacity");
}

$expectedRealSlots = ['service1', 'service2', 'service3', 'service5', 'service6', 'service7', 'service9', 'service10'];
check(array_keys($config['service_departments'] ?? []) === $expectedRealSlots, 'service_departments has real Maewong slots only (no dead service4/11/12/16)');
check(in_array('010', $config['service_departments']['service5'], true), 'service5 accepts 010 (Rx Entry)');
check(in_array('007', $config['service_departments']['service6'], true)
    && in_array('005', $config['service_departments']['service6'], true)
    && in_array('030', $config['service_departments']['service6'], true), 'service6 accepts 007/005/030');
check(in_array('010', $config['service_departments']['service7'], true), 'service7 accepts 010 (Dispense)');

/* ============================================================================
 * 2. HospitalFlowProjector End-to-End 16:39 Scenario Projection Tests
 * ============================================================================ */
$projector = new HospitalFlowProjector();

$kskdepartment = [
    ['depcode' => '001', 'department' => 'ห้องชันสูตรโรค'],
    ['depcode' => '005', 'department' => 'แพทย์แผนไทย'],
    ['depcode' => '006', 'department' => 'ห้องเวชระเบียน'],
    ['depcode' => '007', 'department' => 'ห้องการเงิน'],
    ['depcode' => '009', 'department' => 'ห้องตรวจแพทย์'],
    ['depcode' => '010', 'department' => 'ห้องเภสัชกรรม'],
    ['depcode' => '011', 'department' => 'ห้องทันตกรรม'],
    ['depcode' => '012', 'department' => 'ส่งเสริมสุขภาพ'],
    ['depcode' => '016', 'department' => 'กายภาพบำบัด'],
    ['depcode' => '017', 'department' => 'ห้องรังสีวิทยา'],
    ['depcode' => '029', 'department' => 'คลินิกฝากครรภ์'],
    ['depcode' => '030', 'department' => 'ห้องฉุกเฉิน'],
    ['depcode' => '031', 'department' => 'แผนกผู้ป่วยนอก'],
    ['depcode' => '034', 'department' => 'ส่งยากลับบ้าน'],
    ['depcode' => '039', 'department' => 'งานประกัน'],
    ['depcode' => '045', 'department' => 'หอผู้ป่วยใน'],
    ['depcode' => '046', 'department' => 'กลับบ้าน'],
    ['depcode' => '053', 'department' => 'รพ.สต.'],
];

$tables = [
    'kskdepartment' => $kskdepartment,
    'ovst' => [
        // V1: Full OPD journey + re-opened screen capped + 039 late back-office edit + dispensed
        ['vn' => 'SYN-VN-01', 'vstdate' => $date, 'vsttime' => '08:00:00', 'main_dep' => '009', 'cur_dep' => '039', 'cur_dep_time' => '16:35:00', 'pt_subtype' => '0', 'spclty' => '01', 'oqueue' => '101', 'an' => ''],
        // V2: Satellite RPHST via main_dep 053 -> MUST be excluded from active visits
        ['vn' => 'SYN-VN-02', 'vstdate' => $date, 'vsttime' => '08:05:00', 'main_dep' => '053', 'cur_dep' => '053', 'cur_dep_time' => '08:10:00', 'pt_subtype' => '0', 'spclty' => '01', 'oqueue' => '102', 'an' => ''],
        // V3: Annual blood draw via spclty 31 -> MUST be excluded from active visits
        ['vn' => 'SYN-VN-03', 'vstdate' => $date, 'vsttime' => '08:10:00', 'main_dep' => '031', 'cur_dep' => '031', 'cur_dep_time' => '08:12:00', 'pt_subtype' => '0', 'spclty' => '31', 'oqueue' => '103', 'an' => ''],
        // V4: Admitted today (an != '') -> MUST be retained with admitted=true
        ['vn' => 'SYN-VN-04', 'vstdate' => $date, 'vsttime' => '09:00:00', 'main_dep' => '030', 'cur_dep' => '045', 'cur_dep_time' => '10:30:00', 'pt_subtype' => '0', 'spclty' => '11', 'oqueue' => '104', 'an' => 'SYN-AN-04'],
        // V5: Screening IN-PROGRESS (no end_at, service_time_second=null) -> MUST NOT set screen_done_at!
        ['vn' => 'SYN-VN-05', 'vstdate' => $date, 'vsttime' => '16:20:00', 'main_dep' => '031', 'cur_dep' => '031', 'cur_dep_time' => '16:25:00', 'pt_subtype' => '0', 'spclty' => '01', 'oqueue' => '105', 'an' => ''],
        // V6: Screening COMPLETED with service_time_second=0 (must NOT collapse to begin+0; must cap open-screen at 5400s!)
        ['vn' => 'SYN-VN-06', 'vstdate' => $date, 'vsttime' => '13:00:00', 'main_dep' => '031', 'cur_dep' => '031', 'cur_dep_time' => '13:05:00', 'pt_subtype' => '0', 'spclty' => '01', 'oqueue' => '106', 'an' => ''],
        // V7: ER patient ongoing >20m with observe=Y
        ['vn' => 'SYN-VN-07', 'vstdate' => $date, 'vsttime' => '15:30:00', 'main_dep' => '030', 'cur_dep' => '030', 'cur_dep_time' => '15:35:00', 'pt_subtype' => '0', 'spclty' => '11', 'oqueue' => '107', 'an' => ''],
        // V8: X-Ray 017 + pre-ordered lab from yesterday (received today) + pre-ordered lab NOT received today (filtered out!)
        ['vn' => 'SYN-VN-08', 'vstdate' => $date, 'vsttime' => '15:50:00', 'main_dep' => '009', 'cur_dep' => '017', 'cur_dep_time' => '16:15:00', 'pt_subtype' => '0', 'spclty' => '01', 'oqueue' => '108', 'an' => ''],
        // V9: Thai Med 005 One-Stop with OPD-DOCTOR span + service6_dep='005'
        ['vn' => 'SYN-VN-09', 'vstdate' => $date, 'vsttime' => '15:00:00', 'main_dep' => '005', 'cur_dep' => '005', 'cur_dep_time' => '15:05:00', 'pt_subtype' => '0', 'spclty' => '05', 'oqueue' => '109', 'an' => ''],
        // V10: ANC 029 One-Stop with OPD-SCREEN span
        ['vn' => 'SYN-VN-10', 'vstdate' => $date, 'vsttime' => '15:10:00', 'main_dep' => '029', 'cur_dep' => '029', 'cur_dep_time' => '15:15:00', 'pt_subtype' => '0', 'spclty' => '03', 'oqueue' => '110', 'an' => ''],
        // V11: service5 (Rx Entry 010) + service6 (Finance 007) + rcpt_print + service1 (006 reg ONLY -> must NOT set screen_done_at!)
        ['vn' => 'SYN-VN-11', 'vstdate' => $date, 'vsttime' => '16:00:00', 'main_dep' => '009', 'cur_dep' => '010', 'cur_dep_time' => '16:28:00', 'pt_subtype' => '0', 'spclty' => '01', 'oqueue' => '111', 'an' => ''],
        // V12: Home delivery Rx (034) + clock skew +180s (clamped to $now) + age > 120 guard
        ['vn' => 'SYN-VN-12', 'vstdate' => $date, 'vsttime' => '16:42:00', 'main_dep' => '009', 'cur_dep' => '034', 'cur_dep_time' => '16:42:00', 'pt_subtype' => '0', 'spclty' => '01', 'oqueue' => '112', 'an' => ''],
        // V13: PCU visit (pt_subtype=1)
        ['vn' => 'SYN-VN-13', 'vstdate' => $date, 'vsttime' => '08:30:00', 'main_dep' => '014', 'cur_dep' => '014', 'cur_dep_time' => '08:35:00', 'pt_subtype' => '1', 'spclty' => '01', 'oqueue' => '113', 'an' => ''],
        // V14: Dental 011 with dtmain begin/end
        ['vn' => 'SYN-VN-14', 'vstdate' => $date, 'vsttime' => '16:00:00', 'main_dep' => '011', 'cur_dep' => '011', 'cur_dep_time' => '16:05:00', 'pt_subtype' => '0', 'spclty' => '04', 'oqueue' => '114', 'an' => ''],
    ],
    'patient_demographics' => [
        ['vn' => 'SYN-VN-01', 'sex' => '2', 'birthday' => '1955-06-15'], // female senior
        ['vn' => 'SYN-VN-12', 'sex' => '1', 'birthday' => '1890-01-01'], // age 136 > 120 -> unknown!
    ],
    'ovst_service_time' => [
        // V1: reg 08:00-08:02, screen 08:10-15:00 (re-opened! sec=300 -> eff 08:15), doctor 08:30-08:40, dispense 09:00-09:03, late 039 backoffice 16:35-16:37
        ['ovst_service_time_id' => 1, 'vn' => 'SYN-VN-01', 'depcode' => '006', 'ovst_service_time_type_code' => 'OPD-NEW-VISIT', 'service_begin_datetime' => "{$date} 08:00:00", 'service_end_datetime' => "{$date} 08:02:00", 'service_time_second' => 120],
        ['ovst_service_time_id' => 2, 'vn' => 'SYN-VN-01', 'depcode' => '031', 'ovst_service_time_type_code' => 'OPD-SCREEN', 'service_begin_datetime' => "{$date} 08:10:00", 'service_end_datetime' => "{$date} 15:00:00", 'service_time_second' => 300],
        ['ovst_service_time_id' => 3, 'vn' => 'SYN-VN-01', 'depcode' => '009', 'ovst_service_time_type_code' => 'OPD-DOCTOR', 'service_begin_datetime' => "{$date} 08:30:00", 'service_end_datetime' => "{$date} 08:40:00", 'service_time_second' => 600],
        ['ovst_service_time_id' => 4, 'vn' => 'SYN-VN-01', 'depcode' => '010', 'ovst_service_time_type_code' => 'OPD-RX-DISPENSE', 'service_begin_datetime' => "{$date} 09:00:00", 'service_end_datetime' => "{$date} 09:03:00", 'service_time_second' => 180],
        ['ovst_service_time_id' => 5, 'vn' => 'SYN-VN-01', 'depcode' => '039', 'ovst_service_time_type_code' => 'OPD-FINANCE', 'service_begin_datetime' => "{$date} 16:35:00", 'service_end_datetime' => "{$date} 16:37:00", 'service_time_second' => 120],
        ['ovst_service_time_id' => 6, 'vn' => 'SYN-VN-01', 'depcode' => '039', 'ovst_service_time_type_code' => 'OPD-SCREEN', 'service_begin_datetime' => "{$date} 16:36:00", 'service_end_datetime' => "{$date} 16:37:00", 'service_time_second' => 60],

        // V5: Open in-progress screening span (end=null, sec=null)
        ['ovst_service_time_id' => 50, 'vn' => 'SYN-VN-05', 'depcode' => '031', 'ovst_service_time_type_code' => 'OPD-SCREEN', 'service_begin_datetime' => "{$date} 16:25:00", 'service_end_datetime' => null, 'service_time_second' => null],

        // V6: Screening with sec=0 and end 3h later (13:05 -> 16:05) -> MUST NOT collapse to 13:05+0; MUST cap at +5400s (14:35)!
        ['ovst_service_time_id' => 60, 'vn' => 'SYN-VN-06', 'depcode' => '031', 'ovst_service_time_type_code' => 'OPD-SCREEN', 'service_begin_datetime' => "{$date} 13:05:00", 'service_end_datetime' => "{$date} 16:05:00", 'service_time_second' => 0],

        // V8: X-Ray 017 span with OPD-SCREEN type_code -> MUST route to xray_done_at, NOT screen_done_at!
        ['ovst_service_time_id' => 80, 'vn' => 'SYN-VN-08', 'depcode' => '017', 'ovst_service_time_type_code' => 'OPD-SCREEN', 'service_begin_datetime' => "{$date} 16:15:00", 'service_end_datetime' => "{$date} 16:25:00", 'service_time_second' => 600],

        // V9: Thai Med 005 span with OPD-DOCTOR type_code -> MUST route to thai_med_done_at, NOT doctor_done_at!
        ['ovst_service_time_id' => 90, 'vn' => 'SYN-VN-09', 'depcode' => '005', 'ovst_service_time_type_code' => 'OPD-DOCTOR', 'service_begin_datetime' => "{$date} 15:10:00", 'service_end_datetime' => "{$date} 15:40:00", 'service_time_second' => 1800],

        // V10: ANC 029 span with OPD-SCREEN type_code -> MUST route to anc_pp_done_at, NOT screen_done_at!
        ['ovst_service_time_id' => 100, 'vn' => 'SYN-VN-10', 'depcode' => '029', 'ovst_service_time_type_code' => 'OPD-SCREEN', 'service_begin_datetime' => "{$date} 15:20:00", 'service_end_datetime' => "{$date} 15:35:00", 'service_time_second' => 900],
    ],
    'service_time' => [
        // V9: service6 with dep 005 (must NOT be rejected as department_mismatch!)
        ['vn' => 'SYN-VN-09', 'service6' => '15:45:00', 'service6_dep' => '005'],
        // V11: service1 at 006 (reg ONLY, NOT screen_done_at!), service5 at 010 AFTER service6 at 007 (NO cross-slot monotonic nulling!)
        ['vn' => 'SYN-VN-11', 'service1' => '16:02:00', 'service1_dep' => '006', 'service5' => '16:25:00', 'service5_dep' => '010', 'service6' => '16:20:00', 'service6_dep' => '007'],
    ],
    'rcpt_print' => [
        ['vn' => 'SYN-VN-11', 'bill_date_time' => "{$date} 16:21:00"],
    ],
    'er_regist' => [
        ['vn' => 'SYN-VN-07', 'enter_er_time' => "{$date} 15:32:00", 'doctor_tx_time' => "{$date} 15:40:00", 'finish_time' => null, 'leave_datetime' => null, 'er_leave_status_id' => null, 'observe' => 'Y'],
    ],
    'xray_head' => [
        ['vn' => 'SYN-VN-08', 'order_date' => $date, 'order_time' => '16:10:00', 'xray_date' => $date, 'xray_time' => '16:15:00', 'report_date' => $date, 'report_time' => '16:26:00'],
    ],
    'lab_head' => [
        // Pre-ordered yesterday, received today -> KEPT with pre_ordered=true
        ['vn' => 'SYN-VN-08', 'id' => 1, 'order_date' => '2026-12-20', 'order_time' => '10:00:00', 'receive_date' => $date, 'receive_time' => '16:00:00', 'report_date' => null, 'report_time' => null, 'item_count' => 3],
        // Pre-ordered yesterday, NOT received/reported today -> DROPPED
        ['vn' => 'SYN-VN-08', 'id' => 2, 'order_date' => '2026-12-20', 'order_time' => '11:00:00', 'receive_date' => null, 'receive_time' => null, 'report_date' => null, 'report_time' => null, 'item_count' => 2],
    ],
    'dtmain' => [
        ['vn' => 'SYN-VN-14', 'vstdate' => $date, 'begin_time' => '16:10:00', 'end_time' => '16:30:00'],
    ],
    'rx_operator' => [
        ['vn' => 'SYN-VN-01'],
        ['vn' => 'SYN-VN-11'],
    ],
];

$proj = $projector->project($tables, $date, $now, $key, false, $config);

// Top-level contract verification
foreach ([
    'visits', 'zones', 'pcu', 'satellite', 'excluded_counts', 'cohorts',
    'invalid_visit_count', 'departments', 'warnings', 'snapshot_at', 'date', 'replay', 'config',
] as $topKey) {
    check(array_key_exists($topKey, $proj), "Projected payload contains top-level key: {$topKey}");
}

// Cohort & exclusion counts: V2 (053) + V3 (spclty 31) = 2 satellite_rphst; V13 = 1 PCU; 11 OPD visits remain
check($proj['excluded_counts']['satellite_rphst'] === 2, '053 + spclty 31 counted in excluded_counts.satellite_rphst=2');
check($proj['cohorts']['satellite_rphst'] === 2, 'cohorts.satellite_rphst=2');
check(count($proj['satellite']) === 2, 'satellite array has 2 entries (053 + spclty 31)');
check($proj['excluded_counts']['pcu'] === 1 && count($proj['pcu']) === 1, 'PCU cohort has 1 visit');
check($proj['cohorts']['admitted_today'] === 1, 'cohorts.admitted_today=1');
check($proj['cohorts']['home_delivery_rx'] === 1, 'cohorts.home_delivery_rx=1');
check(count($proj['visits']) === 11, '11 active/retained OPD visits (excluding 053, spclty 31, PCU; retaining admitted V4)');

$byId = [];
foreach ($proj['visits'] as $v) {
    $byId[$v['id']] = $v;
}
$vid = static fn (string $vn): string => hash_hmac('sha256', "{$date}|{$vn}", $key);

check(!isset($byId[$vid('SYN-VN-02')]), '053 visit excluded from visits[]');
check(!isset($byId[$vid('SYN-VN-03')]), 'spclty 31 visit excluded from visits[]');
check(!isset($byId[$vid('SYN-VN-13')]), 'PCU visit excluded from visits[]');

// V1 assertions
$v1 = $byId[$vid('SYN-VN-01')];
check($v1['backoffice_touched'] === true, 'V1 marks backoffice_touched=true for 039');
check($v1['completion']['reg_done_at'] === $ts('08:02:00'), 'V1 reg_done_at=08:02');
check($v1['completion']['screen_done_at'] === $ts('08:15:00'), 'V1 screen_done_at capped to 08:15 (re-opened 15:00 ignored & 039 OPD-SCREEN ignored)');
check($v1['completion']['doctor_done_at'] === $ts('08:40:00'), 'V1 doctor_done_at=08:40');
check($v1['completion']['dispensed_at'] === $ts('09:03:00'), 'V1 dispensed_at=09:03');
check($v1['completion']['finance_done_at'] === null, 'V1 039 OPD-FINANCE span ignored (finance_done_at stays null)');
check($v1['appearance'] === ['sex' => 'female', 'age_group' => 'senior'], 'V1 demographics mapped to female/senior');
check($v1['staff'] === null, 'PDPA: staff is null on public payload');

// V4 admitted retained
$v4 = $byId[$vid('SYN-VN-04')];
check($v4['admitted'] === true, 'V4 admitted visit retained with admitted=true');

// V5 in-progress screening
$v5 = $byId[$vid('SYN-VN-05')];
check($v5['completion']['screen_done_at'] === null, 'V5 in-progress OPD-SCREEN does NOT set screen_done_at');
check(count($v5['service_spans']) === 1 && $v5['service_spans'][0]['in_progress'] === true && $v5['service_spans'][0]['effective_end_at'] === null, 'V5 service_span marked in_progress=true with null effective_end_at');

// V6 service_time_second=0 does NOT collapse to begin+0; caps open-screen lag at 5400s
$v6 = $byId[$vid('SYN-VN-06')];
check($v6['service_spans'][0]['in_progress'] === false, 'V6 completed span has in_progress=false');
check($v6['service_spans'][0]['effective_end_at'] === $ts('14:35:00'), 'V6 sec=0 caps 3h open-screen lag at 5400s (13:05 + 90m = 14:35), never collapsing to 13:05+0');
check($v6['completion']['screen_done_at'] === $ts('14:35:00'), 'V6 screen_done_at matches capped effective_end_at');

// V7 ER
$v7 = $byId[$vid('SYN-VN-07')];
check($v7['er'] === true && $v7['er_observe'] === true && $v7['er_enter_at'] === $ts('15:32:00') && $v7['er_finish_at'] === null, 'V7 ER fields populated cleanly');

// V8 X-Ray 017 + pre-ordered labs
$v8 = $byId[$vid('SYN-VN-08')];
check(count($v8['xray_orders']) === 1 && $v8['xray_orders'][0]['report_at'] === $ts('16:26:00'), 'V8 xray_orders populated');
check($v8['completion']['xray_done_at'] === $ts('16:26:00'), 'V8 xray_done_at=16:26');
check($v8['completion']['screen_done_at'] === null, 'V8 017 OPD-SCREEN span routed to xray_done_at, NOT screen_done_at');
check(count($v8['lab_orders']) === 1 && $v8['lab_orders'][0]['pre_ordered'] === true && $v8['lab_orders'][0]['receive_at'] === $ts('16:00:00'), 'V8 keeps pre-ordered lab received today and drops unreceived prior-day pre-order');

// V9 Thai Med 005 One-Stop
$v9 = $byId[$vid('SYN-VN-09')];
check($v9['completion']['thai_med_done_at'] === $ts('15:40:00'), 'V9 005 OPD-DOCTOR span routed to thai_med_done_at');
check($v9['completion']['doctor_done_at'] === null, 'V9 005 OPD-DOCTOR span does NOT leak into doctor_done_at');
check($v9['completion']['finance_done_at'] === null, 'V9 service6_dep=005 does NOT leak into finance_done_at');
check(!isset($v9['time_issues']['service6']), 'V9 service6_dep=005 accepted without department_mismatch');

// V10 ANC 029 One-Stop
$v10 = $byId[$vid('SYN-VN-10')];
check($v10['completion']['anc_done_at'] === $ts('15:35:00'), 'V10 029 OPD-SCREEN span routed to anc_done_at');
check($v10['completion']['screen_done_at'] === null, 'V10 029 OPD-SCREEN span does NOT leak into screen_done_at');

// V11 service1=006 + service5/service6 non-monotonic + rcpt_print
$v11 = $byId[$vid('SYN-VN-11')];
check($v11['completion']['reg_done_at'] === $ts('16:02:00'), 'V11 service1_dep=006 sets reg_done_at');
check($v11['completion']['screen_done_at'] === null, 'V11 service1_dep=006 does NOT set screen_done_at');
check($v11['completion']['rx_entry_at'] === $ts('16:25:00'), 'V11 service5 sets rx_entry_at=16:25');
check($v11['completion']['finance_done_at'] === $ts('16:21:00') && $v11['completion']['rcpt_at'] === $ts('16:21:00'), 'V11 rcpt_print sets rcpt_at & finance_done_at without nulling service6 when service6 < service5');
check($v11['times']['service6'] === $ts('16:20:00'), 'V11 service6 preserved even when service6 (16:20) < service5 (16:25)');

// V12 +300s clock skew & age > 120 guard & home_delivery_rx
$v12 = $byId[$vid('SYN-VN-12')];
check($v12['opened'] === $now->getTimestamp(), 'V12 +180s clock skew accepted and clamped to snapshot_at');
check($v12['appearance']['age_group'] === 'unknown', 'V12 age 136 (>120) guarded to unknown');
check($v12['home_delivery_rx'] === true, 'V12 cur_dep=034 sets home_delivery_rx=true');

// V14 Dental dtmain
$v14 = $byId[$vid('SYN-VN-14')];
check($v14['dental_times']['begin_at'] === $ts('16:10:00') && $v14['dental_times']['end_at'] === $ts('16:30:00'), 'V14 dtmain begin/end parsed');
check($v14['completion']['dental_done_at'] === $ts('16:30:00'), 'V14 dental_done_at set from dtmain.end_time');

/* ============================================================================
 * 3. PDPA & Security Audit on Serialized Output + Source Files
 * ============================================================================ */
$json = (string) json_encode($proj, JSON_UNESCAPED_UNICODE);
check(!preg_match('/SYN-(?:VN|AN)-/', $json), 'PDPA: Zero raw VN/AN strings in projected flow-data JSON');
check(!preg_match('/"(?:hn|cid|fname|lname|birthday|pname|ptname|loginname)"/i', $json), 'PDPA: Zero PII keys in projected flow-data JSON');
foreach ($proj['visits'] as $v) {
    check($v['staff'] === null, 'PDPA: Every visit has staff === null');
}

$sourceSrc = (string) file_get_contents($root . '/app/Services/HospitalFlowSource.php');
check(!preg_match('/->select\(\s*\[[^\]]*(?:loginname|doctor|staff|fname|lname|cid)/i', $sourceSrc), 'HospitalFlowSource never selects staff logins or patient names/CID');
check(str_contains($sourceSrc, 'VN_CHUNK_SIZE = 500'), 'HospitalFlowSource chunks whereIn by 500 VNs');
check(str_contains($sourceSrc, 'SCHEMA_CACHE_TTL = 900'), 'HospitalFlowSource caches Schema::getColumnListing for 15m');

$controllerSrc = (string) file_get_contents($root . '/app/Http/Controllers/HospitalFlowController.php');
check(str_contains($controllerSrc, 'hospital_flow_v9_curdep_'), 'HospitalFlowController uses v9 cur_dep/ovstost cache key');
check(str_contains($controllerSrc, 'JSON_INVALID_UTF8_SUBSTITUTE'), 'HospitalFlowController sets JSON_INVALID_UTF8_SUBSTITUTE');
check(str_contains($controllerSrc, 'readCached('), 'HospitalFlowController uses shared HospitalWardInventory::readCached()');

$visitCtrlSrc = (string) file_get_contents($root . '/app/Http/Controllers/DashboardVisitController.php');
check(str_contains($visitCtrlSrc, "\$stageDepartments['lab'] = ['001']"), 'DashboardVisitController aligns stage_departments.lab to 001');
check(str_contains($visitCtrlSrc, 'visit_map_hmac_v2_'), 'DashboardVisitController caches hmac map instead of plaintext VN list');
check(str_contains($visitCtrlSrc, 'JSON_INVALID_UTF8_SUBSTITUTE'), 'DashboardVisitController uses JSON_INVALID_UTF8_SUBSTITUTE');

echo "PASS: All {$assertions} HospitalFlow backend/config/projector/PDPA/controller assertions passed.\n";
