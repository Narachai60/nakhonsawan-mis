<?php

namespace App\Services;

use DateTimeImmutable;
use DateTimeZone;

class HospitalFlowProjector
{
    private const CLOCK_SKEW_SECONDS = 300;
    private const OPEN_SCREEN_CAP_SECONDS = 5400; // 90 minutes cap when service_time_second is null/0

    private string $date;
    private int $now;
    private array $invalid = [];

    private function time($value, ?string $date = null): ?int
    {
        $value = trim((string) $value);
        if ($value === '') {
            return null;
        }
        if (preg_match('/^\d{1,2}:\d{2}:\d{2}(?:\.\d+)?$/', $value)) {
            $baseDate = trim((string) ($date ?? '')) !== '' ? substr(trim((string) $date), 0, 10) : $this->date;
            $value = $baseDate . ' ' . explode('.', $value)[0];
        }
        $tz = new DateTimeZone('Asia/Bangkok');
        foreach (['!Y-m-d H:i:s.uP', '!Y-m-d H:i:sP', '!Y-m-d H:i:s.u', '!Y-m-d H:i:s', '!d/m/Y H:i:s'] as $format) {
            $t = DateTimeImmutable::createFromFormat($format, $value, $tz);
            $e = DateTimeImmutable::getLastErrors();
            if ($t && (!$e || (!$e['warning_count'] && !$e['error_count']))) {
                $n = $t->getTimestamp();
                // Allow +300s DB/app clock-skew tolerance and clamp to snapshot time.
                if ($n <= $this->now + self::CLOCK_SKEW_SECONDS) {
                    return min($n, $this->now);
                }

                return null;
            }
        }

        return null;
    }

    private function bangkokDate(int $timestamp): string
    {
        return (new DateTimeImmutable('@' . $timestamp))
            ->setTimezone(new DateTimeZone('Asia/Bangkok'))
            ->format('Y-m-d');
    }

    private function group(array $rows): array
    {
        $out = [];
        foreach ($rows as $r) {
            $vn = trim((string) ($r['vn'] ?? ''));
            if ($vn !== '') {
                $out[$vn][] = $r;
            }
        }

        return $out;
    }

    private function code($v): string
    {
        $clean = trim((string) $v);

        return $clean === '' ? '' : str_pad($clean, 3, '0', STR_PAD_LEFT);
    }

    private function zoneForSpan(string $depCode, string $typeCode, array $depToZone, array $backofficeDeps, array $homeDeliveryDeps): ?string
    {
        if ($depCode !== '') {
            if (in_array($depCode, $backofficeDeps, true) || in_array($depCode, $homeDeliveryDeps, true)) {
                return null;
            }
            if (isset($depToZone[$depCode])) {
                return $depToZone[$depCode];
            }
        }

        return match ($typeCode) {
            'OPD-NEW-VISIT' => 'registration',
            'OPD-SCREEN' => 'screening',
            'OPD-DOCTOR' => 'doctor',
            'OPD-FINANCE' => 'finance',
            'OPD-RX-ENTRY', 'OPD-RX-CHECK', 'OPD-RX-DISPENSE' => 'pharmacy',
            'OPD-ER' => 'er',
            'OPD-DENTAL' => 'dental',
            default => null,
        };
    }

    private function appearance(array $rows, array $bands): array
    {
        // Conflicting demographics must not assign an arbitrary appearance to a Visit.
        $unique = [];
        foreach ($rows as $row) {
            $entry = [
                'sex' => trim((string) ($row['sex'] ?? '')),
                'birthday' => trim((string) ($row['birthday'] ?? '')),
            ];
            $unique[json_encode($entry)] = $entry;
        }
        $row = count($unique) === 1 ? reset($unique) : [];
        $sex = ['1' => 'male', '2' => 'female'][$row['sex'] ?? ''] ?? 'unknown';
        $group = 'unknown';
        $value = $row['birthday'] ?? '';
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $value)) {
            $tz = new DateTimeZone('Asia/Bangkok');
            $birth = DateTimeImmutable::createFromFormat('!Y-m-d', $value, $tz);
            $errors = DateTimeImmutable::getLastErrors();
            $visit = new DateTimeImmutable($this->date, $tz);
            if ($birth && (!$errors || (!$errors['warning_count'] && !$errors['error_count'])) && $birth <= $visit) {
                $age = $birth->diff($visit)->y;
                if ($age <= 120) {
                    $group = $age <= $bands['child_max_age']
                        ? 'child'
                        : ($age >= $bands['senior_min_age'] ? 'senior' : 'adult');
                }
            }
        }

        // Only broad groups leave the server. Birthday and exact age are not needed to render an avatar.
        return ['sex' => $sex, 'age_group' => $group];
    }

    public function project(array $tables, string $date, DateTimeImmutable $now, string $key, bool $replay, array $config): array
    {
        $this->date = $date;
        $this->now = $now->getTimestamp();
        $this->invalid = [];

        $groups = [];
        foreach ([
            'service_time',
            'ovst_service_time',
            'rcpt_print',
            'visit_pttype',
            'er_regist',
            'lab_head',
            'xray_head',
            'dtmain',
            'rx_operator',
            'patient_demographics',
            'opd_dep_queue',
        ] as $t) {
            $groups[$t] = $this->group($tables[$t] ?? []);
        }

        $bands = $config['avatar_age_bands'] ?? ['child_max_age' => 14, 'senior_min_age' => 60];
        if (
            !isset($bands['child_max_age'], $bands['senior_min_age'])
            || !is_int($bands['child_max_age'])
            || !is_int($bands['senior_min_age'])
            || $bands['child_max_age'] < 0
            || $bands['senior_min_age'] <= $bands['child_max_age']
        ) {
            throw new \InvalidArgumentException('ช่วงวัยตัวละครไม่ถูกต้อง');
        }

        $zonesConfig = $config['zones'] ?? [];
        $depToZone = [];
        foreach ($zonesConfig as $zoneKey => $zoneDef) {
            foreach ($zoneDef['departments'] ?? [] as $dep) {
                $code = $this->code($dep);
                if ($code !== '') {
                    $depToZone[$code] = $zoneKey;
                }
            }
        }

        $screeningDeps = array_map(
            fn ($d) => $this->code($d),
            $zonesConfig['screening']['departments'] ?? ['031', '024', '026', '027', '038', '041', '042', '040', '043']
        );
        $exitDeps = array_map(fn ($d) => $this->code($d), $config['exit_departments'] ?? ['046', '999']);
        $admitDeps = array_map(fn ($d) => $this->code($d), $config['admit_departments'] ?? ['045', '052']);
        $satelliteDeps = array_map(fn ($d) => $this->code($d), $config['satellite_departments'] ?? ['053']);
        $satelliteSpclty = array_values(array_unique(array_filter(array_map(
            static fn ($s) => ltrim(trim((string) $s), '0'),
            $config['satellite_spclty'] ?? ['31', '031']
        ), static fn ($s) => $s !== '')));
        $backofficeDeps = array_map(fn ($d) => $this->code($d), $config['backoffice_departments'] ?? ['039']);
        $homeDeliveryDeps = array_map(fn ($d) => $this->code($d), $config['home_delivery_rx_departments'] ?? ['034']);
        $telemedDeps = array_map(fn ($d) => $this->code($d), $config['telemed_departments'] ?? ['042', '051']);

        $names = [];
        foreach ($tables['kskdepartment'] ?? [] as $r) {
            $c = $this->code($r['depcode'] ?? '');
            if ($c !== '') {
                $names[$c] = (string) ($r['department'] ?? $c);
            }
        }

        $ovstostNames = [];
        foreach ($tables['ovstost_lookup'] ?? [] as $r) {
            $code = trim((string) ($r['ovstost'] ?? ''));
            if ($code !== '') {
                $ovstostNames[$code] = trim((string) ($r['name'] ?? $code));
            }
        }

        $visits = [];
        $pcu = [];
        $satellite = [];
        $satelliteRphstCount = 0;
        $satelliteLegacyCount = 0;
        $admittedTodayCount = 0;
        $homeDeliveryRxCount = 0;
        $telemedCount = 0;
        $unknown = 0;
        $seen = [];

        $realSlots = ['service1', 'service2', 'service3', 'service5', 'service6', 'service7', 'service9', 'service10'];

        foreach ($tables['ovst'] ?? [] as $row) {
            $vn = trim((string) ($row['vn'] ?? ''));
            if ($vn === '' || isset($seen[$vn])) {
                continue;
            }
            $seen[$vn] = true;

            $main = $this->code($row['main_dep'] ?? '');
            $curDep = $this->code($row['cur_dep'] ?? '');
            $ovstostRaw = trim((string) ($row['ovstost'] ?? ''));
            $ovstost = $ovstostRaw !== '' ? str_pad($ovstostRaw, 2, '0', STR_PAD_LEFT) : null;
            $ovstostName = $ovstost !== null ? ($ovstostNames[$ovstost] ?? $ovstostNames[$ovstostRaw] ?? null) : null;
            $spcltyRaw = trim((string) ($row['spclty'] ?? ''));
            $spcltyNorm = $spcltyRaw !== '' ? ltrim($spcltyRaw, '0') : '';
            $an = trim((string) ($row['an'] ?? ''));
            $admitted = ($an !== '');

            $opened = $this->time($row['vsttime'] ?? null);
            if ($opened === null) {
                $unknown++;
                continue;
            }

            if ((string) ($row['pt_subtype'] ?? '') === '1') {
                $pcu[] = ['opened' => $opened, 'main_dep' => $main];
                continue;
            }

            // Route 053 RPHST & spclty 31/031 annual blood draw out of active OPD into satellite_rphst.
            $isSatelliteRphst = in_array($main, $satelliteDeps, true)
                || ($spcltyNorm !== '' && in_array($spcltyNorm, $satelliteSpclty, true));
            if ($isSatelliteRphst) {
                $satelliteRphstCount++;
                $satellite[] = ['opened' => $opened, 'main_dep' => $main];
                continue;
            }

            if ($main !== '' && (int) $main >= 600 && (int) $main <= 607) {
                $satelliteLegacyCount++;
                $satellite[] = ['opened' => $opened, 'main_dep' => $main];
                continue;
            }

            // Exclude remote Telemedicine visits (042/051) from physical hospital waiting rooms.
            if ($main !== '' && in_array($main, $telemedDeps, true)) {
                $telemedCount++;
                continue;
            }

            if ((string) ($row['pt_subtype'] ?? '') !== '0') {
                continue;
            }

            // Keep today's admitted visits tagged admitted=true (do NOT delete them).
            if ($admitted) {
                $admittedTodayCount++;
            }

            $backofficeTouched = in_array($curDep, $backofficeDeps, true);
            $homeDeliveryRx = in_array($curDep, $homeDeliveryDeps, true) || in_array($main, $homeDeliveryDeps, true);
            $rxOpRows = $groups['rx_operator'][$vn] ?? [];
            $hasRx = false;
            foreach ($rxOpRows as $rxr) {
                $rDep = $this->code($rxr['rx_depcode'] ?? '');
                $pDep = $this->code($rxr['pay_depcode'] ?? '');
                if (($rDep !== '' && in_array($rDep, $homeDeliveryDeps, true)) || ($pDep !== '' && in_array($pDep, $homeDeliveryDeps, true))) {
                    $homeDeliveryRx = true;
                    continue;
                }
                $hasRx = true;
            }

            // 1. Real Maewong service_time slots (no dead service4/11/12/16, no cross-slot monotonic nulling).
            $service = $groups['service_time'][$vn] ?? [];
            if (count($service) > 1) {
                $this->invalid[] = 'พบ service_time ซ้ำต่อ VN จึงไม่ใช้เวลาบริการของ Visit ที่ซ้ำ';
            }
            $raw = count($service) === 1 ? $service[0] : [];
            $times = [];
            $slotDeps = [];
            $timeIssues = [];
            $serviceEvents = [];

            foreach ($realSlots as $field) {
                $rawVal = trim((string) ($raw[$field] ?? ''));
                $t = $this->time($raw[$field] ?? null);
                $depCode = $this->code($raw[$field . '_dep'] ?? '');
                $expected = $config['service_departments'][$field] ?? [];

                if ($depCode !== '' && in_array($depCode, $backofficeDeps, true)) {
                    $backofficeTouched = true;
                }
                if ($depCode !== '' && in_array($depCode, $homeDeliveryDeps, true)) {
                    $homeDeliveryRx = true;
                }

                if (count($service) > 1) {
                    $timeIssues[$field] = 'multiple_records';
                    $t = null;
                } elseif ($rawVal === '') {
                    $t = null;
                } elseif ($t === null) {
                    $timeIssues[$field] = 'invalid_or_future';
                } elseif ($t < $opened) {
                    $timeIssues[$field] = 'out_of_order';
                    $t = null;
                } elseif ($depCode !== '' && $expected !== [] && !in_array($depCode, $expected, true)) {
                    $timeIssues[$field] = 'department_mismatch';
                    $t = null;
                }

                $times[$field] = $t;
                $slotDeps[$field] = $depCode;

                if ($t !== null && $depCode !== '' && !in_array($depCode, $backofficeDeps, true)) {
                    $serviceEvents[] = [
                        'at' => $t,
                        'department_code' => $depCode,
                        'department_name' => $names[$depCode] ?? $depCode,
                        'source' => $field,
                    ];
                }
            }

            // 2. Primary timeline: ovst_service_time -> structured service_spans & COMPLETED timestamps only.
            $completion = [
                'reg_done_at' => null,
                'screen_done_at' => null,
                'doctor_done_at' => null,
                'rx_entry_at' => null,
                'rx_check_at' => null,
                'dispensed_at' => null,
                'finance_done_at' => null,
                'rcpt_at' => null,
                'er_done_at' => null,
                'dental_done_at' => null,
                'thai_med_done_at' => null,
                'rehab_done_at' => null,
                'anc_done_at' => null,
                'pp_done_at' => null,
                'tb_done_at' => null,
                'psych_done_at' => null,
                'xray_done_at' => null,
                'other_clinic_done_at' => null,
            ];

            $serviceSpans = [];
            $inProgressZones = [];
            $hasErSpan = false;

            foreach ($groups['ovst_service_time'][$vn] ?? [] as $ost) {
                $tc = strtoupper(trim((string) ($ost['ovst_service_time_type_code'] ?? '')));
                $depCode = $this->code($ost['depcode'] ?? '');
                $begin = $this->time($ost['service_begin_datetime'] ?? null);
                if ($begin === null) {
                    continue;
                }
                // Allow minor clock skew between ovst.vsttime and ovst_service_time.service_begin_datetime.
                if ($begin < $opened - self::CLOCK_SKEW_SECONDS) {
                    continue;
                }
                if ($begin < $opened) {
                    $begin = $opened;
                }

                if ($depCode !== '' && in_array($depCode, $backofficeDeps, true)) {
                    $backofficeTouched = true;
                }
                if ($depCode !== '' && in_array($depCode, $homeDeliveryDeps, true)) {
                    $homeDeliveryRx = true;
                }
                if (in_array($tc, ['OPD-RX-ENTRY', 'OPD-RX-CHECK', 'OPD-RX-DISPENSE'], true) || in_array($depCode, ['010', '034'], true)) {
                    $hasRx = true;
                }
                if ($tc === 'OPD-ER' || $depCode === '030') {
                    $hasErSpan = true;
                }

                $endRaw = $this->time($ost['service_end_datetime'] ?? null);
                if ($endRaw !== null && $endRaw < $begin) {
                    $endRaw = null;
                }

                $secsRaw = isset($ost['service_time_second']) && is_numeric($ost['service_time_second'])
                    ? (int) $ost['service_time_second']
                    : null;
                $secs = ($secsRaw !== null && $secsRaw >= 0) ? $secsRaw : null;

                // CRITICAL: Separate in_progress vs completed and NEVER collapse service_time_second == 0 to begin+0.
                $inProgress = ($endRaw === null && ($secs === null || $secs <= 0));
                if ($inProgress) {
                    $effectiveEnd = null;
                } elseif ($secs !== null && $secs > 0) {
                    $cappedEnd = min($this->now, $begin + $secs);
                    $effectiveEnd = $endRaw !== null ? min($endRaw, $cappedEnd) : $cappedEnd;
                } else {
                    // $endRaw !== null and ($secs === null || $secs <= 0): cap open-screen lag at 5400s.
                    $effectiveEnd = min($endRaw, $begin + self::OPEN_SCREEN_CAP_SECONDS);
                }

                $zone = $this->zoneForSpan($depCode, $tc, $depToZone, $backofficeDeps, $homeDeliveryDeps);
                $spanId = isset($ost['ovst_service_time_id']) && is_numeric($ost['ovst_service_time_id'])
                    ? (int) $ost['ovst_service_time_id']
                    : null;

                $serviceSpans[] = [
                    'id' => $spanId,
                    'dep' => $depCode,
                    'zone' => $zone,
                    'type_code' => $tc,
                    'begin_at' => $begin,
                    'end_at' => $endRaw,
                    'effective_end_at' => $effectiveEnd,
                    'service_seconds' => $secs,
                    'in_progress' => $inProgress,
                ];

                if ($inProgress && $zone !== null) {
                    $inProgressZones[$zone] = true;
                }

                if ($depCode !== '' && !in_array($depCode, $backofficeDeps, true)) {
                    $serviceEvents[] = [
                        'at' => $begin,
                        'department_code' => $depCode,
                        'department_name' => $names[$depCode] ?? $depCode,
                        'source' => 'ovst_service_time.' . ($tc !== '' ? $tc : 'EVENT'),
                    ];
                }

                // CRITICAL: ONLY set completion timestamps from COMPLETED non-back-office spans!
                if ($inProgress || $effectiveEnd === null) {
                    continue;
                }
                if ($depCode !== '' && in_array($depCode, $backofficeDeps, true)) {
                    continue;
                }

                // Route pharmacy type_codes first (covers both 010 and 034 home delivery),
                // then specific clinic/support zones BEFORE generic OPD-SCREEN / OPD-DOCTOR type_codes
                // because HOSxP XE v4 One-Stop clinics (005/016/012/029) & X-Ray (017) often log OPD-SCREEN/OPD-DOCTOR.
                if ($tc === 'OPD-RX-DISPENSE') {
                    if ($completion['dispensed_at'] === null || $effectiveEnd > $completion['dispensed_at']) {
                        $completion['dispensed_at'] = $effectiveEnd;
                    }
                } elseif ($tc === 'OPD-RX-CHECK') {
                    if ($completion['rx_check_at'] === null || $effectiveEnd > $completion['rx_check_at']) {
                        $completion['rx_check_at'] = $effectiveEnd;
                    }
                } elseif ($tc === 'OPD-RX-ENTRY') {
                    if ($completion['rx_entry_at'] === null || $effectiveEnd < $completion['rx_entry_at']) {
                        $completion['rx_entry_at'] = $effectiveEnd;
                    }
                } elseif ($zone === 'thai_med') {
                    if ($completion['thai_med_done_at'] === null || $effectiveEnd > $completion['thai_med_done_at']) {
                        $completion['thai_med_done_at'] = $effectiveEnd;
                    }
                } elseif ($zone === 'rehab') {
                    if ($completion['rehab_done_at'] === null || $effectiveEnd > $completion['rehab_done_at']) {
                        $completion['rehab_done_at'] = $effectiveEnd;
                    }
                } elseif ($zone === 'anc') {
                    if ($completion['anc_done_at'] === null || $effectiveEnd > $completion['anc_done_at']) {
                        $completion['anc_done_at'] = $effectiveEnd;
                    }
                } elseif ($zone === 'pp') {
                    if ($completion['pp_done_at'] === null || $effectiveEnd > $completion['pp_done_at']) {
                        $completion['pp_done_at'] = $effectiveEnd;
                    }
                } elseif ($zone === 'tb') {
                    if ($completion['tb_done_at'] === null || $effectiveEnd > $completion['tb_done_at']) {
                        $completion['tb_done_at'] = $effectiveEnd;
                    }
                } elseif ($zone === 'psych') {
                    if ($completion['psych_done_at'] === null || $effectiveEnd > $completion['psych_done_at']) {
                        $completion['psych_done_at'] = $effectiveEnd;
                    }
                } elseif ($zone === 'xray') {
                    if ($completion['xray_done_at'] === null || $effectiveEnd > $completion['xray_done_at']) {
                        $completion['xray_done_at'] = $effectiveEnd;
                    }
                } elseif ($zone === 'dental' || $tc === 'OPD-DENTAL') {
                    if ($completion['dental_done_at'] === null || $effectiveEnd > $completion['dental_done_at']) {
                        $completion['dental_done_at'] = $effectiveEnd;
                    }
                } elseif ($zone === 'er' || $tc === 'OPD-ER') {
                    if ($completion['er_done_at'] === null || $effectiveEnd > $completion['er_done_at']) {
                        $completion['er_done_at'] = $effectiveEnd;
                    }
                } elseif ($zone === 'finance' || $tc === 'OPD-FINANCE') {
                    if ($completion['finance_done_at'] === null || $effectiveEnd > $completion['finance_done_at']) {
                        $completion['finance_done_at'] = $effectiveEnd;
                    }
                } elseif ($zone === 'registration' || ($depCode === '' && $tc === 'OPD-NEW-VISIT')) {
                    if ($completion['reg_done_at'] === null || $effectiveEnd > $completion['reg_done_at']) {
                        $completion['reg_done_at'] = $effectiveEnd;
                    }
                } elseif ($zone === 'screening' || ($depCode === '' && $tc === 'OPD-SCREEN')) {
                    if ($completion['screen_done_at'] === null || $effectiveEnd > $completion['screen_done_at']) {
                        $completion['screen_done_at'] = $effectiveEnd;
                    }
                } elseif ($zone === 'doctor' || ($depCode === '' && $tc === 'OPD-DOCTOR')) {
                    if ($completion['doctor_done_at'] === null || $effectiveEnd > $completion['doctor_done_at']) {
                        $completion['doctor_done_at'] = $effectiveEnd;
                    }
                } elseif ($depCode !== '' && $zone === null) {
                    // Unmapped clinics (e.g. 021 Counseling, 037 Health Checkup, 050) must NEVER leak into screening/doctor_wait!
                    if ($completion['other_clinic_done_at'] === null || $effectiveEnd > $completion['other_clinic_done_at']) {
                        $completion['other_clinic_done_at'] = $effectiveEnd;
                    }
                }
            }

            usort($serviceSpans, static function (array $a, array $b): int {
                return ($a['begin_at'] <=> $b['begin_at'])
                    ?: (($a['id'] ?? PHP_INT_MAX) <=> ($b['id'] ?? PHP_INT_MAX));
            });

            // 3. Receipt printed (rcpt_print) -> rcpt_at & fallback finance_done_at.
            foreach ($groups['rcpt_print'][$vn] ?? [] as $rp) {
                $billAt = $this->time($rp['bill_date_time'] ?? null)
                    ?? $this->time($rp['bill_time'] ?? null, $rp['bill_date'] ?? null);
                if ($billAt !== null && $billAt >= $opened) {
                    if ($completion['rcpt_at'] === null || $billAt > $completion['rcpt_at']) {
                        $completion['rcpt_at'] = $billAt;
                    }
                    if ($completion['finance_done_at'] === null && !isset($inProgressZones['finance'])) {
                        $completion['finance_done_at'] = $billAt;
                    }
                }
            }

            // 4. ER registration & finish times (er_regist).
            $erEvents = [];
            $erEnterAt = null;
            $erFinishAt = null;
            $erObserve = false;
            foreach ($groups['er_regist'][$vn] ?? [] as $r) {
                $enterAt = $this->time($r['enter_er_time'] ?? null);
                $doctorTxAt = $this->time($r['doctor_tx_time'] ?? null);
                $finishAt = $this->time($r['finish_time'] ?? null);
                $leaveAt = $this->time($r['leave_datetime'] ?? null);
                $dispositionAt = $this->time($r['disposition_decision_datetime'] ?? null);
                $updateAt = $this->time($r['update_datetime'] ?? null);
                $leaveStatusId = trim((string) ($r['er_leave_status_id'] ?? ''));
                $hasLeaveStatus = ($leaveStatusId !== '' && $leaveStatusId !== '0');
                $observe = in_array(strtoupper(trim((string) ($r['observe'] ?? ''))), ['Y', '1', 'TRUE'], true);

                if ($enterAt !== null && $enterAt < $opened - self::CLOCK_SKEW_SECONDS) {
                    $enterAt = null;
                } elseif ($enterAt !== null && $enterAt < $opened) {
                    $enterAt = $opened;
                }
                if ($finishAt !== null && $finishAt < ($enterAt ?? $opened)) {
                    $finishAt = null;
                }
                if ($leaveAt !== null && $leaveAt < ($enterAt ?? $opened)) {
                    $leaveAt = null;
                }
                if ($dispositionAt !== null && $dispositionAt < ($enterAt ?? $opened)) {
                    $dispositionAt = null;
                }

                $doneCandidate = $finishAt ?? $leaveAt ?? $dispositionAt;
                if ($finishAt !== null && $leaveAt !== null) {
                    $doneCandidate = max($finishAt, $leaveAt);
                }
                // If nurse already recorded an ER disposition/leave status (e.g. Discharged/Admit/Refer) without finish_time,
                // use update_datetime or doctor_tx_time so discharged ER patients never linger for 3 hours!
                if ($doneCandidate === null && $hasLeaveStatus) {
                    $fallbackDone = ($updateAt !== null && $updateAt >= ($enterAt ?? $opened))
                        ? $updateAt
                        : (($doctorTxAt !== null && $doctorTxAt >= ($enterAt ?? $opened)) ? $doctorTxAt : null);
                    $doneCandidate = $fallbackDone;
                }

                if ($enterAt !== null || $doneCandidate !== null) {
                    $erEvents[] = [
                        'at' => $enterAt ?? $opened,
                        'doctor_tx_at' => $doctorTxAt,
                        'finish_at' => $finishAt,
                        'leave_at' => $leaveAt,
                        'leave_status_id' => isset($r['er_leave_status_id']) && trim((string) $r['er_leave_status_id']) !== ''
                            ? trim((string) $r['er_leave_status_id'])
                            : null,
                        'observe' => $observe,
                    ];
                }
                if ($enterAt !== null && ($erEnterAt === null || $enterAt < $erEnterAt)) {
                    $erEnterAt = $enterAt;
                }
                if ($observe) {
                    $erObserve = true;
                }
                if ($doneCandidate !== null && ($erFinishAt === null || $doneCandidate > $erFinishAt)) {
                    $erFinishAt = $doneCandidate;
                }
            }
            usort($erEvents, static fn (array $a, array $b) => $a['at'] <=> $b['at']);
            if ($erFinishAt !== null && ($completion['er_done_at'] === null || $erFinishAt > $completion['er_done_at'])) {
                $completion['er_done_at'] = $erFinishAt;
            }
            $isEr = ($erEvents !== [] || $main === '030' || $curDep === '030' || $hasErSpan);

            // 5. Dental procedure times (dtmain).
            $dentalBegin = null;
            $dentalEnd = null;
            foreach ($groups['dtmain'][$vn] ?? [] as $dm) {
                $dDate = trim((string) ($dm['vstdate'] ?? '')) ?: $this->date;
                $b = $this->time($dm['begin_time'] ?? null, $dDate);
                $e = $this->time($dm['end_time'] ?? null, $dDate);
                if ($b !== null && $b >= $opened - self::CLOCK_SKEW_SECONDS) {
                    $b = max($b, $opened);
                    if ($dentalBegin === null || $b < $dentalBegin) {
                        $dentalBegin = $b;
                    }
                }
                if ($e !== null && $e >= ($dentalBegin ?? $opened)) {
                    if ($dentalEnd === null || $e > $dentalEnd) {
                        $dentalEnd = $e;
                    }
                }
            }
            $dentalTimes = ($dentalBegin !== null || $dentalEnd !== null)
                ? ['begin_at' => $dentalBegin, 'end_at' => $dentalEnd]
                : null;
            if ($dentalEnd !== null && ($completion['dental_done_at'] === null || $dentalEnd > $completion['dental_done_at'])) {
                $completion['dental_done_at'] = $dentalEnd;
            }

            // 6. X-Ray orders (xray_head).
            $xrayOrders = [];
            foreach ($groups['xray_head'][$vn] ?? [] as $xr) {
                $xOrderDate = substr(trim((string) ($xr['order_date'] ?? '')), 0, 10);
                $xOrder = $this->time($xr['order_date_time'] ?? null)
                    ?? $this->time($xr['order_time'] ?? null, $xOrderDate !== '' ? $xOrderDate : null);
                $xBegin = $this->time($xr['xray_time'] ?? null, $xr['xray_date'] ?? ($xOrderDate !== '' ? $xOrderDate : null))
                    ?? $this->time($xr['begin_time'] ?? null, $xr['begin_date'] ?? ($xOrderDate !== '' ? $xOrderDate : null));
                $xReport = $this->time($xr['report_date_time'] ?? null)
                    ?? $this->time($xr['report_time'] ?? null, $xr['report_date'] ?? $xr['xray_date'] ?? ($xOrderDate !== '' ? $xOrderDate : null));

                if ($xOrder === null && $xBegin === null && $xReport === null) {
                    continue;
                }
                if ($xBegin !== null && $xOrder !== null && $xBegin < $xOrder) {
                    $xBegin = null;
                }
                if ($xReport !== null && ($xBegin ?? $xOrder) !== null && $xReport < ($xBegin ?? $xOrder)) {
                    $xReport = null;
                }

                $xrayOrders[] = [
                    'order_at' => $xOrder,
                    'begin_at' => $xBegin,
                    'report_at' => $xReport,
                ];

                if ($xReport !== null && ($completion['xray_done_at'] === null || $xReport > $completion['xray_done_at'])) {
                    $completion['xray_done_at'] = $xReport;
                }
            }

            // 7. Lab orders (lab_head) — keep pre-ordered rows when receive_date or report_date = target date.
            $labOrders = [];
            foreach ($groups['lab_head'][$vn] ?? [] as $r) {
                $orderDate = substr(trim((string) ($r['order_date'] ?? '')), 0, 10);
                $receiveDate = substr(trim((string) ($r['receive_date'] ?? '')), 0, 10);
                $reportDate = substr(trim((string) ($r['report_date'] ?? '')), 0, 10);

                $orderAt = $this->time($r['order_time'] ?? null, $orderDate !== '' ? $orderDate : null);
                $receiveAt = $this->time($r['receive_time'] ?? null, $receiveDate !== '' ? $receiveDate : ($orderDate !== '' ? $orderDate : null));
                $reportAt = $this->time($r['report_time'] ?? null, $reportDate !== '' ? $reportDate : ($receiveDate !== '' ? $receiveDate : ($orderDate !== '' ? $orderDate : null)));

                if ($orderAt === null && $receiveAt === null && $reportAt === null) {
                    continue;
                }

                $preOrdered = ($orderDate !== '' && $orderDate < $this->date)
                    || ($orderAt !== null && $orderAt < $opened);

                // For prior-day pre-ordered rows, only keep if received or reported on target date (Asia/Bangkok).
                if ($orderDate !== '' && $orderDate < $this->date) {
                    $receivedToday = ($receiveDate === $this->date) || ($receiveAt !== null && $this->bangkokDate($receiveAt) === $this->date);
                    $reportedToday = ($reportDate === $this->date) || ($reportAt !== null && $this->bangkokDate($reportAt) === $this->date);
                    if (!$receivedToday && !$reportedToday) {
                        continue;
                    }
                }

                if ($receiveAt !== null && $orderAt !== null && $receiveAt < $orderAt) {
                    $receiveAt = null;
                }
                if ($reportAt !== null && ($receiveAt ?? $orderAt) !== null && $reportAt < ($receiveAt ?? $orderAt)) {
                    $reportAt = null;
                }

                $labOrders[] = [
                    'order_at' => $orderAt,
                    'receive_at' => $receiveAt,
                    'report_at' => $reportAt,
                    'items' => isset($r['item_count']) && is_numeric($r['item_count']) && (int) $r['item_count'] >= 0
                        ? (int) $r['item_count']
                        : null,
                    'pre_ordered' => $preOrdered,
                ];
            }

            // 8. Real service_time fallbacks (ONLY when completion is still null & zone is not in_progress).
            if ($completion['reg_done_at'] === null && !isset($inProgressZones['registration']) && $times['service1'] !== null && $slotDeps['service1'] === '006') {
                $completion['reg_done_at'] = $times['service1'];
            }
            // Restrict service1 screening fallback STRICTLY to screening depcodes!
            if ($completion['screen_done_at'] === null && !isset($inProgressZones['screening']) && $times['service1'] !== null && in_array($slotDeps['service1'], $screeningDeps, true)) {
                $completion['screen_done_at'] = $times['service1'];
            }
            if ($completion['doctor_done_at'] === null && !isset($inProgressZones['doctor']) && $times['service2'] !== null && ($slotDeps['service2'] === '' || $slotDeps['service2'] === '009')) {
                $completion['doctor_done_at'] = $times['service2'];
            }
            if ($completion['rx_entry_at'] === null && !isset($inProgressZones['pharmacy']) && $times['service5'] !== null && ($slotDeps['service5'] === '' || in_array($slotDeps['service5'], ['010', '034'], true))) {
                $completion['rx_entry_at'] = $times['service5'];
                $hasRx = true;
            }
            if ($times['service6'] !== null) {
                $s6Dep = $slotDeps['service6'];
                if ($completion['finance_done_at'] === null && !isset($inProgressZones['finance']) && ($s6Dep === '' || $s6Dep === '007')) {
                    $completion['finance_done_at'] = $times['service6'];
                } elseif ($completion['thai_med_done_at'] === null && !isset($inProgressZones['thai_med']) && $s6Dep === '005') {
                    $completion['thai_med_done_at'] = $times['service6'];
                } elseif ($completion['er_done_at'] === null && !isset($inProgressZones['er']) && $s6Dep === '030') {
                    $completion['er_done_at'] = $times['service6'];
                }
            }
            if ($completion['dispensed_at'] === null && !isset($inProgressZones['pharmacy']) && $times['service7'] !== null && ($slotDeps['service7'] === '' || in_array($slotDeps['service7'], ['010', '034'], true))) {
                $completion['dispensed_at'] = $times['service7'];
                $hasRx = true;
            }
            if ($completion['rehab_done_at'] === null && !isset($inProgressZones['rehab']) && $times['service9'] !== null && ($slotDeps['service9'] === '' || $slotDeps['service9'] === '016')) {
                $completion['rehab_done_at'] = $times['service9'];
            }
            if ($completion['dental_done_at'] === null && !isset($inProgressZones['dental']) && $times['service10'] !== null && ($slotDeps['service10'] === '' || $slotDeps['service10'] === '011')) {
                $completion['dental_done_at'] = $times['service10'];
            }
            // One-stop fallbacks on service2 / service3 when depcode explicitly identifies the clinic.
            foreach (['service3', 'service2'] as $slot) {
                $t = $times[$slot];
                $d = $slotDeps[$slot];
                if ($t === null || $d === '') {
                    continue;
                }
                if ($d === '005' && $completion['thai_med_done_at'] === null && !isset($inProgressZones['thai_med'])) {
                    $completion['thai_med_done_at'] = $t;
                } elseif (in_array($d, ['016', '025'], true) && $completion['rehab_done_at'] === null && !isset($inProgressZones['rehab'])) {
                    $completion['rehab_done_at'] = $t;
                } elseif (in_array($d, ['029', '004', '019'], true) && $completion['anc_done_at'] === null && !isset($inProgressZones['anc'])) {
                    $completion['anc_done_at'] = $t;
                } elseif (in_array($d, ['012', '002'], true) && $completion['pp_done_at'] === null && !isset($inProgressZones['pp'])) {
                    $completion['pp_done_at'] = $t;
                } elseif ($d === '028' && $completion['tb_done_at'] === null && !isset($inProgressZones['tb'])) {
                    $completion['tb_done_at'] = $t;
                } elseif ($d === '047' && $completion['psych_done_at'] === null && !isset($inProgressZones['psych'])) {
                    $completion['psych_done_at'] = $t;
                } elseif ($d === '011' && $completion['dental_done_at'] === null && !isset($inProgressZones['dental'])) {
                    $completion['dental_done_at'] = $t;
                } elseif ($d === '030' && $completion['er_done_at'] === null && !isset($inProgressZones['er'])) {
                    $completion['er_done_at'] = $t;
                }
            }

            if ($completion['rx_entry_at'] !== null || $completion['rx_check_at'] !== null || $completion['dispensed_at'] !== null) {
                $hasRx = true;
            }
            if ($homeDeliveryRx) {
                $homeDeliveryRxCount++;
            }

            // Deduplicate and sort legacy service_events by (at, dep).
            $dedupedEvents = [];
            foreach ($serviceEvents as $ev) {
                $evKey = $ev['at'] . '|' . $ev['department_code'];
                if (!isset($dedupedEvents[$evKey]) || str_starts_with($ev['source'], 'ovst_service_time.')) {
                    $dedupedEvents[$evKey] = $ev;
                }
            }
            $serviceEvents = array_values($dedupedEvents);
            usort($serviceEvents, static fn (array $a, array $b) => ($a['at'] <=> $b['at']) ?: strnatcmp($a['source'], $b['source']));

            $cur = $this->time($row['cur_dep_time'] ?? null);
            if ($cur !== null && $cur < $opened) {
                $cur = null;
            }

            $queues = [];
            foreach ($groups['opd_dep_queue'][$vn] ?? [] as $q) {
                $queued = $this->time($q['queue_datetime'] ?? null);
                $code = $this->code($q['depcode'] ?? '');
                if ($queued === null || $queued < $opened || $code === '') {
                    continue;
                }
                $accepted = $this->time($q['accept_datetime'] ?? null);
                if ($accepted !== null && $accepted < $queued) {
                    $accepted = null;
                }
                $finished = $this->time($q['finish_datetime'] ?? null);
                if ($finished !== null && $finished < ($accepted ?? $queued)) {
                    $finished = null;
                }
                $queues[] = [
                    'department_code' => $code,
                    'department_name' => $names[$code] ?? $code,
                    'queued_at' => $queued,
                    'accepted_at' => $accepted,
                    'finished_at' => $finished,
                    'status' => strtoupper(trim((string) ($q['tx_status'] ?? ''))),
                    'queue_no' => trim((string) ($q['day_queue_no'] ?? '')) !== '' ? (string) $q['day_queue_no'] : null,
                ];
            }
            usort($queues, static fn (array $a, array $b) => $a['queued_at'] <=> $b['queued_at']);

            $rights = $groups['visit_pttype'][$vn] ?? [];
            $allLocked = count($rights) > 0;
            $locked = [];
            foreach ($rights as $r) {
                if (($r['confirm_and_locked'] ?? '') !== 'Y') {
                    $allLocked = false;
                }
                $t = $this->time($r['confirm_and_locked_datetime'] ?? null);
                if ($t !== null && $t >= $opened) {
                    $locked[] = $t;
                }
            }
            $lockedAt = $allLocked && count($locked) === count($rights) ? max($locked) : null;

            // PDPA CRITICAL: Never emit raw HOSxP staff logins on unauthenticated /dashboard/flow-data!
            $visits[] = [
                'id' => hash_hmac('sha256', $date . '|' . $vn, $key),
                'main_dep' => $main,
                'main_name' => $names[$main] ?? $main,
                'cur_dep' => $curDep,
                'cur_time' => $cur,
                'ovstost' => $ovstost,
                'ovstost_name' => $ovstostName,
                'opened' => $opened,
                'queue_no' => trim((string) ($row['oqueue'] ?? '')) !== '' ? (string) $row['oqueue'] : null,
                'admitted' => $admitted,
                'er' => $isEr,
                'er_enter_at' => $erEnterAt,
                'er_observe' => $erObserve,
                'er_finish_at' => $erFinishAt,
                'er_events' => $erEvents,
                'has_rx' => $hasRx,
                'home_delivery_rx' => $homeDeliveryRx,
                'backoffice_touched' => $backofficeTouched,
                'pttype_locked' => $allLocked,
                'rights_locked' => $allLocked,
                'locked_at' => $lockedAt,
                'lab_orders' => $labOrders,
                'xray_orders' => $xrayOrders,
                'dental_times' => $dentalTimes,
                'service_time' => $times,
                'times' => $times,
                'service_spans' => $serviceSpans,
                'completion' => $completion,
                'appearance' => $this->appearance($groups['patient_demographics'][$vn] ?? [], $bands),
                'service_events' => $serviceEvents,
                'queues' => $queues,
                'time_issues' => $timeIssues,
                'staff' => null,
            ];
        }

        return [
            'visits' => $visits,
            'zones' => $zonesConfig,
            'pcu' => $pcu,
            'satellite' => $satellite,
            'excluded_counts' => [
                'satellite_rphst' => $satelliteRphstCount,
                'pcu' => count($pcu),
                'satellite_legacy' => $satelliteLegacyCount,
            ],
            'cohorts' => [
                'satellite_rphst' => $satelliteRphstCount,
                'admitted_today' => $admittedTodayCount,
                'home_delivery_rx' => $homeDeliveryRxCount,
                'telemed' => $telemedCount,
            ],
            'invalid_visit_count' => $unknown,
            'departments' => $names,
            'warnings' => array_values(array_unique(array_merge($tables['warnings'] ?? [], $this->invalid))),
            'snapshot_at' => $this->now,
            'date' => $date,
            'replay' => $replay,
            'config' => [
                'zones' => $zonesConfig,
                'reviewed' => (bool) ($config['reviewed'] ?? true),
                'refresh_seconds' => (int) ($config['refresh_seconds'] ?? 30),
                'targets' => $config['targets'] ?? [],
                'avatar_age_bands' => $bands,
                'exit_departments' => $exitDeps,
                'admit_departments' => $admitDeps,
                'satellite_departments' => $satelliteDeps,
                'backoffice_departments' => $backofficeDeps,
                'home_delivery_rx_departments' => $homeDeliveryDeps,
            ],
        ];
    }
}
