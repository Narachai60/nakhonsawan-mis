<?php

declare(strict_types=1);

require __DIR__ . '/../../app/Services/HospitalWardInventory.php';
$config = require __DIR__ . '/../../config/hospital_flow.php';

$assertions = 0;
function check(bool $v, string $m): void
{
    global $assertions;
    $assertions++;
    if (!$v) {
        throw new RuntimeException("FAIL: {$m}");
    }
}

$now = new DateTimeImmutable('2026-10-14 10:00:00', new DateTimeZone('Asia/Bangkok'));
$service = new App\Services\HospitalWardInventory();

// 1. Verify source code enforces Ward 01 bedno filter and prefers live iptadm.bedno
$wardSrc = (string) file_get_contents(__DIR__ . '/../../app/Services/HospitalWardInventory.php');
check(
    str_contains($wardSrc, "WHERE BTRIM(b.ward::text) IN (:ward, :home_ward)")
    && str_contains($wardSrc, "WHERE BTRIM(r.ward::text) IN (:ward, :home_ward)"),
    'HospitalWardInventory::read() filters bedno strictly to Ward 01 and Home Ward 04 via bedno.ward or roomno.ward'
);
check(
    str_contains($wardSrc, 'ia.bedno::text AS live_bedno')
    && str_contains($wardSrc, 'LEFT JOIN iptadm ia ON ia.an = i.an'),
    'HospitalWardInventory::read() reads live iptadm.bedno first'
);
check(
    str_contains($wardSrc, 'hospital_ward_schema_cols_v1_')
    && str_contains($wardSrc, 'function readCached('),
    'HospitalWardInventory caches schema columns and exposes readCached()'
);

// 2. Build realistic Ward 01 bed catalogue (30 regular: 1..24, P1..P4, C1..C2; 20 supplemental: T1..T20; waiting beds + 001 other)
$beds = [];
$labels = array_merge(
    array_map('strval', range(1, 24)),
    ['P1', 'P2', 'P3', 'P4', 'C1', 'C2'],
    array_map(fn ($n) => 'T' . $n, range(1, 20)),
    ['001', 'รอรับ', 'รอเตียง 1']
);
foreach ($labels as $i => $code) {
    $beds[] = [
        'bedno' => $code,
        'roomno' => str_starts_with($code, 'T') ? '002' : (str_contains($code, 'รอ') ? '009' : '001'),
        'bed_order' => $i + 1,
    ];
}
$registry = [
    ['ward' => '01', 'bedcount' => 52],
    ['ward' => '04', 'bedcount' => 5],
];

// Synthetic fixtures covering:
// 0: Ward 01 bed '1' (via ipt_bed_stat)
// 1: Ward 01 live_bedno 'P1' overriding stale ipt_bed_stat '2'
// 2: Ward 01 bed 'T1' (supplemental)
// 3: Ward 01 bed 'C1' admitted today
// 4: Ward 01 bed 'รอรับ' (holding — excluded)
// 5: Ward 01 bed 'รอเตียง 1' (substring waiting bed — excluded)
// 6: Ward 01 unassigned (no bed yet, admitted today — counted in new_today & unassigned)
// 7: Ward 01 discharged today (no bed needed — counted in new_today & discharged_today)
// 8: Ward 01 bed '001' (leading zeros not coerced to '1' -> unclassified/unassigned)
// 9: Ward 04 HOME WARD (separate cohort)
// 10: Ward 01 regtime +180s (within +300s clock-skew tolerance, clamped to $now)
// 11: Ward 01 regtime +600s (> +300s future -> excluded)
$admissions = [
    ['an' => 'TEST-AN-0', 'vn' => 'TEST-VN-0', 'hn' => 'TEST-HN-0', 'ward' => '01', 'regdate' => '2026-10-12', 'regtime' => '08:00:00', 'dchdate' => null, 'sex' => '1', 'birthday' => '2018-01-01'],
    ['an' => 'TEST-AN-1', 'vn' => 'TEST-VN-1', 'hn' => 'TEST-HN-1', 'ward' => '01', 'regdate' => '2026-10-12', 'regtime' => '08:30:00', 'dchdate' => null, 'live_bedno' => 'P1', 'sex' => '2', 'birthday' => '1950-01-01'],
    ['an' => 'TEST-AN-2', 'vn' => 'TEST-VN-2', 'hn' => 'TEST-HN-2', 'ward' => '01', 'regdate' => '2026-10-12', 'regtime' => '09:00:00', 'dchdate' => null, 'sex' => '1', 'birthday' => '1990-01-01'],
    ['an' => 'TEST-AN-3', 'vn' => 'TEST-VN-3', 'hn' => 'TEST-HN-3', 'ward' => '01', 'regdate' => '2026-10-14', 'regtime' => '08:15:00', 'dchdate' => null, 'sex' => '2', 'birthday' => '1988-05-10'],
    ['an' => 'TEST-AN-4', 'vn' => 'TEST-VN-4', 'hn' => 'TEST-HN-4', 'ward' => '01', 'regdate' => '2026-10-14', 'regtime' => '08:20:00', 'dchdate' => null, 'sex' => '1', 'birthday' => '1985-01-01'],
    ['an' => 'TEST-AN-5', 'vn' => 'TEST-VN-5', 'hn' => 'TEST-HN-5', 'ward' => '01', 'regdate' => '2026-10-14', 'regtime' => '08:25:00', 'dchdate' => null, 'live_bedno' => 'รอเตียง 1', 'sex' => '2', 'birthday' => '1982-01-01'],
    ['an' => 'TEST-AN-6', 'vn' => 'TEST-VN-6', 'hn' => 'TEST-HN-6', 'ward' => '01', 'regdate' => '2026-10-14', 'regtime' => '09:10:00', 'dchdate' => null, 'sex' => '1', 'birthday' => '1970-01-01'],
    ['an' => 'TEST-AN-7', 'vn' => 'TEST-VN-7', 'hn' => 'TEST-HN-7', 'ward' => '01', 'regdate' => '2026-10-14', 'regtime' => '07:00:00', 'dchdate' => '2026-10-14', 'sex' => '2', 'birthday' => '1975-01-01'],
    ['an' => 'TEST-AN-8', 'vn' => 'TEST-VN-8', 'hn' => 'TEST-HN-8', 'ward' => '01', 'regdate' => '2026-10-12', 'regtime' => '08:00:00', 'dchdate' => null, 'sex' => '1', 'birthday' => '1980-01-01'],
    ['an' => 'TEST-AN-9', 'vn' => 'TEST-VN-9', 'hn' => 'TEST-HN-9', 'ward' => '04', 'regdate' => '2026-10-14', 'regtime' => '08:00:00', 'dchdate' => null, 'sex' => '2', 'birthday' => '1960-01-01'],
    ['an' => 'TEST-AN-10', 'vn' => 'TEST-VN-10', 'hn' => 'TEST-HN-10', 'ward' => '01', 'regdate' => '2026-10-14', 'regtime' => '10:03:00', 'dchdate' => null, 'live_bedno' => '4', 'sex' => '1', 'birthday' => '1992-01-01'],
    ['an' => 'TEST-AN-11', 'vn' => 'TEST-VN-11', 'hn' => 'TEST-HN-11', 'ward' => '01', 'regdate' => '2026-10-14', 'regtime' => '10:10:00', 'dchdate' => null, 'live_bedno' => '5', 'sex' => '1', 'birthday' => '1992-01-01'],
];

$assignments = [
    ['an' => 'TEST-AN-0', 'bedno' => '1', 'adm_date' => '2026-10-14', 'ipt_bed_stat_id' => 100],
    // Stale bed '2' should be overridden by live_bedno 'P1'
    ['an' => 'TEST-AN-1', 'bedno' => '2', 'adm_date' => '2026-10-14', 'ipt_bed_stat_id' => 101],
    ['an' => 'TEST-AN-2', 'bedno' => 'T1', 'adm_date' => '2026-10-14', 'ipt_bed_stat_id' => 102],
    ['an' => 'TEST-AN-3', 'bedno' => 'C1', 'adm_date' => '2026-10-14', 'ipt_bed_stat_id' => 103],
    ['an' => 'TEST-AN-4', 'bedno' => 'รอรับ', 'adm_date' => '2026-10-14', 'ipt_bed_stat_id' => 104],
    ['an' => 'TEST-AN-8', 'bedno' => '001', 'adm_date' => '2026-10-14', 'ipt_bed_stat_id' => 108],
];

function projectWard(?array $b = null, ?array $a = null, ?array $s = null, ?array $r = null): array
{
    global $service, $beds, $admissions, $assignments, $registry, $now, $config;
    return $service->project($b ?? $beds, $a ?? $admissions, $s ?? $assignments, '2026-10-14', $now, 'TEST', $config, $r ?? $registry);
}

$result = projectWard();
$sum = $result['summary'];
$ipd = $result['dashboard_summary']['inpatient'];

check($sum['beds'] === 30 && $sum['supplemental_beds'] === 20, '30 regular beds (1-24, P1-P4, C1-C2) and 20 supplemental T beds');
// Eligible current Ward 01 patients: AN-0(1), AN-1(P1 via live_bedno), AN-2(T1), AN-3(C1), AN-10(4 via +180s skew) = 5
check($sum['patients'] === 5 && $sum['occupied'] === 4 && $sum['supplemental_occupied'] === 1, '5 active Ward 01 patients (4 regular + 1 T); holding/waiting/unassigned/future excluded');
check($sum['unassigned'] === 2, 'AN-6 (no bed) + AN-8 (001 leading zero not coerced to 1) counted as unassigned=2');
check($sum['waiting_patients'] === 0 && $sum['waiting_beds'] === 0, 'Waiting/holding beds excluded cleanly via substring match');

// new_today counts BEFORE bed-catalog filtering: AN-3 (C1), AN-6 (no bed!), AN-7 (discharged today!), AN-10 (+180s skew) = 4
// (AN-4/AN-5 excluded as waiting beds, AN-9 is Ward 04, AN-11 is >+300s future)
check($ipd['new_today'] === 4, 'new_today=4 counted before bed-catalog filtering (includes unassigned AN-6 & same-day discharged AN-7)');
check($ipd['discharged_today'] === 1, 'discharged_today=1 includes same-day discharged AN-7 without bed');
check($ipd['active_beds'] === 5 && $ipd['occupancy_percent'] === 16.7, 'occupancy_percent = round(100 * 5 / 30, 1) = 16.7%');

// Verify live iptadm.bedno took precedence over stale ipt_bed_stat
$patientsById = [];
foreach ($result['patients'] as $p) {
    $patientsById[$p['id']] = $p;
}
$id0 = hash_hmac('sha256', '2026-10-14|TEST-VN-0', 'TEST');
$id1 = hash_hmac('sha256', '2026-10-14|TEST-VN-1', 'TEST');
$id2 = hash_hmac('sha256', '2026-10-14|TEST-VN-2', 'TEST');
$id10 = hash_hmac('sha256', '2026-10-14|TEST-VN-10', 'TEST');

check(isset($patientsById[$id0]) && $patientsById[$id0]['bed_id'] === 'bed:1', 'Stable opaque ID matches OPD HMAC and maps bed:1');
check(isset($patientsById[$id1]) && $patientsById[$id1]['bed_id'] === 'bed:P1', 'live_bedno (iptadm.bedno=P1) overrides stale ipt_bed_stat (bed 2)');
check(isset($patientsById[$id2]) && $patientsById[$id2]['ward_code'] === 'IPD_EXTRA', 'Supplemental T1 bed routes to IPD_EXTRA');
check(isset($patientsById[$id10]) && $patientsById[$id10]['admitted_at'] === $now->getTimestamp(), '+180s clock-skew regtime accepted and clamped to snapshot_at');
check($result['home_ward']['patients'] === 1 && $result['home_ward']['new_today'] === 1 && $result['home_ward']['capacity'] === 5, 'HOME WARD 04 tracked separately with ward.bedcount=5');

// Privacy: zero raw identifiers in public payload
$json = (string) json_encode($result, JSON_UNESCAPED_UNICODE);
check(!preg_match('/"(?:an|vn|hn|cid|birthday|live_bedno)"|TEST-(?:AN|VN|HN)-/', $json), 'No raw patient identifiers in public ward payload');

// Latest ipt_bed_stat ranking & edge cases
$history = $assignments;
$history[] = ['an' => 'TEST-AN-0', 'bedno' => '2', 'adm_date' => '2026-10-13', 'ipt_bed_stat_id' => 9999];
$history[] = ['an' => 'TEST-AN-0', 'bedno' => '3', 'adm_date' => '2026-10-14', 'ipt_bed_stat_id' => 200];
$history[] = ['an' => 'TEST-AN-0', 'bedno' => '4', 'adm_date' => '2026-10-15', 'ipt_bed_stat_id' => 201];
$rHist = projectWard(null, null, $history);
$pHist0 = array_values(array_filter($rHist['patients'], fn ($p) => $p['id'] === $id0))[0] ?? null;
check($pHist0 && $pHist0['bed_id'] === 'bed:3', 'Latest assignment ranks by (adm_date, ipt_bed_stat_id) and ignores future');

$history[] = ['an' => 'TEST-AN-0', 'bedno' => 'UNKNOWN', 'adm_date' => '2026-10-14', 'ipt_bed_stat_id' => 202];
$rUnk = projectWard(null, null, $history);
check(!array_filter($rUnk['patients'], fn ($p) => $p['id'] === $id0) && $rUnk['summary']['unassigned'] === 3, 'Unknown latest bed does not fall back to older bed');

// Before-admission bed rejected
$early = $assignments;
$early[0]['adm_date'] = '2026-10-11';
$rEarly = projectWard(null, null, $early);
check(!array_filter($rEarly['patients'], fn ($p) => $p['id'] === $id0), 'Bed assignment before regdate rejected');

// Bed conflict keeps census, marks bed occupancy unknown, clears bed_id for conflicting occupants
$conflictAdm = $admissions;
$conflictAdm[1]['live_bedno'] = '1';
$rConf = projectWard(null, $conflictAdm);
check($rConf['summary']['patients'] === 5 && $rConf['dashboard_summary']['conflicting_beds'] === 1, 'Bed conflict retains patient census and reports conflicting_beds=1');
$bed1 = array_values(array_filter($rConf['wards'][0]['beds'], fn ($b) => $b['id'] === 'bed:1'))[0] ?? null;
check($bed1 && $bed1['occupancy'] === 'unknown', 'Conflicting bed marked occupancy=unknown (not vacant)');

// Empty ward & missing catalogue row
$empty = projectWard($beds, [], []);
check($empty['summary']['patients'] === 0 && $empty['summary']['beds'] === 30 && $empty['summary']['supplemental_beds'] === 20, 'Empty ward preserves catalogue counts');
$missing = $beds;
array_shift($missing);
check(projectWard($missing)['summary']['beds'] === 29, 'Missing catalogue row is never fabricated to reach 30');

echo "PASS ward projection ({$assertions} assertions): Ward 01 bedno filter, live iptadm.bedno precedence, waiting-bed substring exclusion, new_today/discharged_today pre-catalog counting, +300s skew, conflicts, privacy.\n";
