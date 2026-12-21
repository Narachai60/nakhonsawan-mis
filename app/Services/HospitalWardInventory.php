<?php

namespace App\Services;

use DateTimeImmutable;
use DateTimeZone;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class HospitalWardInventory
{
    private const SCHEMA_CACHE_TTL = 900; // 15 minutes
    private const CLOCK_SKEW_SECONDS = 300;

    private array $columnCache = [];

    private function columns(string $table): array
    {
        if (isset($this->columnCache[$table])) {
            return $this->columnCache[$table];
        }

        $loader = static function () use ($table): array {
            try {
                return Schema::connection('pgsql')->getColumnListing($table);
            } catch (\Throwable $e) {
                report($e);

                return [];
            }
        };

        try {
            $cols = Cache::remember('hospital_ward_schema_cols_v1_' . $table, self::SCHEMA_CACHE_TTL, $loader);
        } catch (\Throwable $e) {
            $cols = $loader();
        }

        $this->columnCache[$table] = is_array($cols) ? $cols : [];

        return $this->columnCache[$table];
    }

    public function readCached(string $date, DateTimeImmutable $now, string $key, array $config, int $ttlSeconds = 15): array
    {
        $cacheKey = 'hospital_ward_inventory_v2_' . hash(
            'sha256',
            $date . '|' . json_encode($config['inpatient'] ?? []) . '|' . $key
        );

        return Cache::remember($cacheKey, $ttlSeconds, fn () => $this->read($date, $now, $key, $config));
    }

    public function read(string $date, DateTimeImmutable $now, string $key, array $config): array
    {
        try {
            if ($key === '') {
                throw new \RuntimeException('Missing application key');
            }

            $ipdCode = $this->wardCode($config['inpatient']['ward_code'] ?? '01');

            foreach ([
                'bedno' => ['bedno', 'roomno', 'bed_order'],
                'ipt' => ['an', 'vn', 'hn', 'ward', 'regdate', 'regtime', 'dchdate'],
                'ward' => ['ward', 'bedcount'],
            ] as $table => $fields) {
                if (array_diff($fields, $this->columns($table))) {
                    throw new \RuntimeException('Incomplete inpatient schema: ' . $table);
                }
            }

            $db = DB::connection('pgsql');

            // Filter bedno strictly to Ward 01 via bedno.ward or roomno.ward (matching WardBedDashboardService).
            $bedCols = $this->columns('bedno');
            $roomCols = $this->columns('roomno');
            if (in_array('ward', $bedCols, true)) {
                $beds = $db->select(
                    'SELECT b.bedno::text, b.roomno::text, b.bed_order FROM bedno b WHERE BTRIM(b.ward::text) = :ward ORDER BY b.roomno, b.bed_order, b.bedno',
                    ['ward' => $ipdCode]
                );
            } elseif (in_array('roomno', $bedCols, true) && in_array('roomno', $roomCols, true) && in_array('ward', $roomCols, true)) {
                $beds = $db->select(
                    'SELECT b.bedno::text, b.roomno::text, b.bed_order FROM bedno b INNER JOIN roomno r ON BTRIM(r.roomno::text) = BTRIM(b.roomno::text) WHERE BTRIM(r.ward::text) = :ward ORDER BY b.roomno, b.bed_order, b.bedno',
                    ['ward' => $ipdCode]
                );
            } else {
                throw new \RuntimeException('Incomplete inpatient schema: bedno ward relation');
            }

            $registry = $db->select('SELECT ward::text, bedcount FROM ward');

            $patientColumns = $this->columns('patient');
            $demographics = !array_diff(['hn', 'sex', 'birthday'], $patientColumns);

            $iptadmColumns = $this->columns('iptadm');
            $hasIptadm = !array_diff(['an', 'bedno'], $iptadmColumns);

            // Include today's discharged/new admissions for the separate daily counters.
            // Read live iptadm.bedno first (fallback to ipt_bed_stat only if null).
            $admissionsSql = 'SELECT DISTINCT ON (i.an) i.an::text, i.vn::text, i.ward::text, i.regdate::text, i.regtime::text, i.dchdate::text, '
                . ($hasIptadm ? 'ia.bedno::text AS live_bedno, ' : 'NULL::text AS live_bedno, ')
                . ($demographics ? 'p.sex::text, p.birthday::text ' : 'NULL::text AS sex, NULL::text AS birthday ')
                . 'FROM ipt i '
                . ($hasIptadm ? 'LEFT JOIN iptadm ia ON ia.an = i.an ' : '')
                . ($demographics ? 'LEFT JOIN patient p ON p.hn = i.hn ' : '')
                . 'WHERE i.regdate <= CAST(:as_of AS date) AND (i.dchdate IS NULL OR i.regdate = CAST(:reg_day AS date) OR i.dchdate = CAST(:dch_day AS date)) '
                . 'ORDER BY i.an';

            $admissions = $db->select($admissionsSql, [
                'as_of' => $date,
                'reg_day' => $date,
                'dch_day' => $date,
            ]);

            $assignments = [];
            $bedStatColumns = $this->columns('ipt_bed_stat');
            if (!array_diff(['ipt_bed_stat_id', 'an', 'adm_date', 'bedno'], $bedStatColumns)) {
                $assignments = $db->select(
                    'SELECT DISTINCT ON(s.an) s.an::text, s.bedno::text, s.adm_date::text, s.ipt_bed_stat_id
                     FROM ipt_bed_stat s JOIN ipt i ON i.an = s.an
                     WHERE i.regdate <= CAST(:as_of AS date) AND s.adm_date <= CAST(:bed_day AS date)
                       AND (i.dchdate IS NULL OR i.regdate = CAST(:reg_day AS date) OR i.dchdate = CAST(:dch_day AS date))
                     ORDER BY s.an, s.adm_date DESC, s.ipt_bed_stat_id DESC',
                    ['as_of' => $date, 'bed_day' => $date, 'reg_day' => $date, 'dch_day' => $date]
                );
            }

            return $this->project(
                array_map(fn ($r) => (array) $r, $beds),
                array_map(fn ($r) => (array) $r, $admissions),
                array_map(fn ($r) => (array) $r, $assignments),
                $date,
                $now,
                $key,
                $config,
                array_map(fn ($r) => (array) $r, $registry)
            );
        } catch (\Throwable $e) {
            report($e);

            return [
                'available' => false,
                'message' => 'ยังอ่านข้อมูลแยกหอผู้ป่วยใน / HOME WARD ไม่ได้ กรุณาลองใหม่',
                'wards' => [],
                'patients' => [],
            ];
        }
    }

    private function date(string $value): ?DateTimeImmutable
    {
        $tz = new DateTimeZone('Asia/Bangkok');
        foreach (['!Y-m-d', '!d/m/Y'] as $format) {
            $d = DateTimeImmutable::createFromFormat($format, trim($value), $tz);
            $e = DateTimeImmutable::getLastErrors();
            if ($d && (!$e || (!$e['warning_count'] && !$e['error_count']))) {
                return $d;
            }
        }

        return null;
    }

    private function wardCode($value): string
    {
        return str_pad(trim((string) $value), 2, '0', STR_PAD_LEFT);
    }

    private function isWaitingBed(string $bedCode, array $waitingTokens): bool
    {
        $code = trim($bedCode);
        if ($code === '') {
            return false;
        }

        $tokens = array_unique(array_merge($waitingTokens, ['รอรับ', 'รอเตียง']));
        foreach ($tokens as $token) {
            $token = trim((string) $token);
            if ($token !== '' && mb_strpos($code, $token) !== false) {
                return true;
            }
        }

        return false;
    }

    private function appearance(array $row, string $date, array $config): array
    {
        $sex = ['1' => 'male', '2' => 'female'][trim((string) ($row['sex'] ?? ''))] ?? 'unknown';
        $ageGroup = 'unknown';
        $birth = $this->date((string) ($row['birthday'] ?? ''));
        $today = $this->date($date);
        if ($birth && $today && $birth <= $today) {
            $age = $birth->diff($today)->y;
            if ($age <= 120) {
                $bands = $config['avatar_age_bands'];
                $ageGroup = $age <= $bands['child_max_age']
                    ? 'child'
                    : ($age >= $bands['senior_min_age'] ? 'senior' : 'adult');
            }
        }

        return ['sex' => $sex, 'age_group' => $ageGroup];
    }

    private function emptySummary(): array
    {
        return [
            'patients' => 0,
            'male' => 0,
            'female' => 0,
            'unknown_sex' => 0,
            'new_today' => 0,
            'discharged_today' => 0,
        ];
    }

    public function project(
        array $beds,
        array $admissions,
        array $assignments,
        string $date,
        DateTimeImmutable $now,
        string $key,
        array $config,
        array $registry = []
    ): array {
        if (array_diff(
            ['ward_code', 'home_ward_code', 'occupancy_base_beds', 'regular_bed_pattern', 'supplemental_bed_pattern', 'waiting_bed_numbers'],
            array_keys($config['inpatient'] ?? [])
        )) {
            throw new \RuntimeException('Missing ward classification configuration');
        }

        $options = $config['inpatient'];
        $ipdCode = $this->wardCode($options['ward_code']);
        $homeCode = $this->wardCode($options['home_ward_code']);
        $baseBeds = filter_var($options['occupancy_base_beds'], FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        if ($baseBeds === false) {
            throw new \RuntimeException('Invalid real-bed denominator');
        }

        $waiting = is_array($options['waiting_bed_numbers']) ? $options['waiting_bed_numbers'] : ['รอรับ', 'รอเตียง'];
        $catalog = [];
        $latest = [];
        $byAn = [];
        $patients = [];
        $vnCounts = [];
        $warnings = [];

        foreach ($beds as $bed) {
            $code = trim((string) ($bed['bedno'] ?? ''));
            if ($code === '') {
                continue;
            }
            $kind = $this->isWaitingBed($code, $waiting)
                ? 'waiting'
                : (preg_match($options['regular_bed_pattern'], $code)
                    ? 'regular'
                    : (preg_match($options['supplemental_bed_pattern'], $code) ? 'supplemental' : 'other'));
            $id = 'bed:' . $code;
            if (isset($catalog[$id])) {
                $catalog[$id]['ambiguous'] = true;
                continue;
            }
            $catalog[$id] = [
                'id' => $id,
                'label' => $code,
                'kind' => $kind,
                'room_number' => trim((string) ($bed['roomno'] ?? '')),
                'order' => is_numeric($bed['bed_order'] ?? null) ? (int) $bed['bed_order'] : PHP_INT_MAX,
                'outside' => false,
                'occupancy' => 'vacant',
            ];
        }

        foreach ($admissions as $row) {
            $an = trim((string) ($row['an'] ?? ''));
            $start = $this->date((string) ($row['regdate'] ?? ''));
            if ($an === '' || !$start || $start->format('Y-m-d') > $date) {
                continue;
            }
            if (isset($byAn[$an])) {
                if ($byAn[$an] !== $row) {
                    $byAn[$an]['ambiguous'] = true;
                }
                continue;
            }
            $byAn[$an] = $row;
            $vn = trim((string) ($row['vn'] ?? ''));
            if ($vn !== '') {
                $vnCounts[$vn] = ($vnCounts[$vn] ?? 0) + 1;
            }
        }

        foreach ($assignments as $row) {
            $an = trim((string) ($row['an'] ?? ''));
            $day = $this->date((string) ($row['adm_date'] ?? ''));
            if (!isset($byAn[$an]) || !$day || $day->format('Y-m-d') > $date) {
                continue;
            }
            $rank = [$day->getTimestamp(), (int) ($row['ipt_bed_stat_id'] ?? 0)];
            if (!isset($latest[$an]) || $rank > $latest[$an]['rank']) {
                $latest[$an] = ['rank' => $rank, 'bed' => 'bed:' . trim((string) ($row['bedno'] ?? ''))];
            }
        }

        $ipd = $this->emptySummary() + ['regular_patients' => 0, 'supplemental_patients' => 0];
        $home = $this->emptySummary();
        $home['capacity'] = null;
        $homeCounts = [];
        foreach ($registry as $r) {
            if ($this->wardCode($r['ward'] ?? '') === $homeCode && is_numeric($r['bedcount'] ?? null) && (int) $r['bedcount'] >= 0) {
                $homeCounts[(int) $r['bedcount']] = true;
            }
        }
        if (count($homeCounts) === 1) {
            $home['capacity'] = (int) array_key_first($homeCounts);
        } else {
            $warnings[] = 'ยังยืนยันจำนวนรองรับ HOME WARD จากทะเบียนหอไม่ได้';
        }

        $occupants = [];
        $unassigned = 0;
        $nowTs = $now->getTimestamp();
        $tz = new DateTimeZone('Asia/Bangkok');

        foreach ($byAn as $an => $row) {
            $ward = $this->wardCode($row['ward'] ?? '');
            if ($ward !== $homeCode && $ward !== $ipdCode) {
                continue;
            }

            $start = $this->date((string) $row['regdate']);
            $current = trim((string) ($row['dchdate'] ?? '')) === '';
            $discharged = $this->date((string) ($row['dchdate'] ?? ''));

            // Live iptadm.bedno takes precedence; fallback to ipt_bed_stat only if null/empty.
            $liveBedCode = trim((string) ($row['live_bedno'] ?? ''));
            if ($liveBedCode !== '') {
                $bed = 'bed:' . $liveBedCode;
            } else {
                $bed = $latest[$an]['bed'] ?? null;
                if (isset($latest[$an]) && $latest[$an]['rank'][0] < $start->getTimestamp()) {
                    $bed = null;
                }
            }

            // Exclude waiting/holding beds by substring match (รอรับ / รอเตียง).
            if ($bed !== null && $this->isWaitingBed(substr($bed, 4), $waiting)) {
                continue;
            }

            // Parse regtime with +300s clock-skew tolerance.
            $admitted = null;
            $clock = trim((string) ($row['regtime'] ?? ''));
            if (preg_match('/^([01]?[0-9]|2[0-3]):[0-5][0-9]:[0-5][0-9](?:\.[0-9]+)?$/D', $clock)) {
                $at = new DateTimeImmutable($start->format('Y-m-d') . ' ' . explode('.', $clock)[0], $tz);
                if ($at->getTimestamp() > $nowTs + self::CLOCK_SKEW_SECONDS) {
                    continue;
                }
                $admitted = min($at->getTimestamp(), $nowTs);
            }

            // Count new_today / discharged_today BEFORE bed-catalog filtering so newly admitted or
            // discharged patients without a current catalog bed are never undercounted.
            if ($ward === $homeCode) {
                if ($start->format('Y-m-d') === $date) {
                    $home['new_today']++;
                }
                if ($discharged && $discharged->format('Y-m-d') === $date) {
                    $home['discharged_today']++;
                }
                if (!$current) {
                    continue;
                }
                $home['patients']++;
                $profile = $this->appearance($row, $date, $config);
                $home[$profile['sex'] === 'unknown' ? 'unknown_sex' : $profile['sex']]++;
                continue;
            }

            // Ward 01 (IPD)
            if ($start->format('Y-m-d') === $date) {
                $ipd['new_today']++;
            }
            if ($discharged && $discharged->format('Y-m-d') === $date) {
                $ipd['discharged_today']++;
            }
            if (!$current) {
                continue;
            }

            if ($bed === null || !isset($catalog[$bed]) || !empty($catalog[$bed]['ambiguous']) || !empty($row['ambiguous'])) {
                $unassigned++;
                continue;
            }

            $kind = $catalog[$bed]['kind'];
            if (!in_array($kind, ['regular', 'supplemental'], true)) {
                $unassigned++;
                continue;
            }

            $ipd['patients']++;
            $profile = $this->appearance($row, $date, $config);
            $ipd[$profile['sex'] === 'unknown' ? 'unknown_sex' : $profile['sex']]++;
            $ipd[$kind === 'regular' ? 'regular_patients' : 'supplemental_patients']++;

            $vn = trim((string) ($row['vn'] ?? ''));
            $id = hash_hmac('sha256', $vn !== '' && $vnCounts[$vn] === 1 ? $date . '|' . $vn : $date . '|inpatient|' . $an, $key);
            $code = $kind === 'regular' ? 'IPD' : 'IPD_EXTRA';
            $patients[$id] = [
                'id' => $id,
                'ward_code' => $code,
                'ward_name' => $kind === 'regular' ? 'หอผู้ป่วยใน' : 'เตียงแทรกผู้ป่วยใน',
                'bed_id' => $bed,
                'bed_label' => $catalog[$bed]['label'],
                'room_number' => $catalog[$bed]['room_number'],
                'outside' => false,
                'admitted_at' => $admitted,
                'appearance' => $profile,
            ];
            $occupants[$bed][] = $id;
        }

        $wards = [];
        $counts = [];
        $conflicts = 0;
        foreach (['regular' => ['IPD', 'หอผู้ป่วยใน'], 'supplemental' => ['IPD_EXTRA', 'เตียงแทรกผู้ป่วยใน']] as $kind => [$code, $name]) {
            $group = array_filter($catalog, fn ($b) => $b['kind'] === $kind);
            $used = 0;
            uasort(
                $group,
                fn ($a, $b) => strnatcmp($a['room_number'], $b['room_number'])
                    ?: ($a['order'] <=> $b['order'])
                    ?: strnatcmp($a['label'], $b['label'])
            );
            foreach ($group as &$bed) {
                $ids = $occupants[$bed['id']] ?? [];
                if ($ids) {
                    $used++;
                }
                if (count($ids) > 1 || !empty($bed['ambiguous'])) {
                    $conflicts++;
                    $bed['occupancy'] = 'unknown';
                    foreach ($ids as $id) {
                        $patients[$id]['bed_id'] = null;
                    }
                } elseif ($ids) {
                    $bed['occupancy'] = 'occupied';
                }
            }
            unset($bed);
            $counts[$kind] = ['beds' => count($group), 'occupied' => $used, 'free' => count($group) - $used];
            if ($group) {
                $wards[] = [
                    'code' => $code,
                    'name' => $name,
                    'beds' => array_values(array_map(
                        fn ($b) => array_intersect_key($b, array_flip(['id', 'label', 'room_number', 'outside', 'occupancy'])),
                        $group
                    )),
                    'patients' => $kind === 'regular' ? $ipd['regular_patients'] : $ipd['supplemental_patients'],
                    'occupied' => $used,
                    'waiting_patients' => 0,
                    'waiting_points' => 0,
                ];
            }
        }

        $ipd['regular_beds'] = $counts['regular']['beds'];
        $ipd['regular_occupied'] = $counts['regular']['occupied'];
        $ipd['regular_free'] = $counts['regular']['free'];
        $ipd['supplemental_beds'] = $counts['supplemental']['beds'];
        $ipd['supplemental_occupied'] = $counts['supplemental']['occupied'];
        $ipd['supplemental_free'] = $counts['supplemental']['free'];
        // Active beds are distinct occupied regular and supplemental beds, not patients.
        $ipd['active_beds'] = $ipd['regular_occupied'] + $ipd['supplemental_occupied'];
        $ipd['occupancy_base_beds'] = $baseBeds;
        $ipd['occupancy_percent'] = round(100 * $ipd['active_beds'] / $baseBeds, 1);
        $ipd['base_beds_remaining'] = max(0, $baseBeds - $ipd['active_beds']);
        $ipd['over_capacity_beds'] = max(0, $ipd['active_beds'] - $baseBeds);
        $home['occupancy_percent'] = $home['capacity'] ? round(100 * $home['patients'] / $home['capacity'], 1) : null;
        $home['remaining'] = $home['capacity'] === null ? null : max(0, $home['capacity'] - $home['patients']);

        if ($unassigned) {
            $warnings[] = 'หอผู้ป่วยในที่ยังจับคู่เตียงตามเกณฑ์ไม่ได้ ' . $unassigned . ' ราย แยกออกจากยอดที่ยืนยันแล้ว';
        }
        if ($conflicts) {
            $warnings[] = 'ข้อมูลผูกเตียงขัดแย้ง ' . $conflicts . ' เตียง ไม่เลือกวางตัวละครโดยคาดเดา';
        }

        return [
            'available' => true,
            'snapshot_at' => $nowTs,
            'wards' => $wards,
            'patients' => array_values($patients),
            'home_ward' => $home,
            'dashboard_summary' => [
                'inpatient' => $ipd,
                'home_ward' => $home,
                'unassigned' => $unassigned,
                'conflicting_beds' => $conflicts,
            ],
            'summary' => [
                'patients' => $ipd['patients'],
                'beds' => $ipd['regular_beds'],
                'occupied' => $ipd['regular_occupied'],
                'supplemental_beds' => $ipd['supplemental_beds'],
                'supplemental_occupied' => $ipd['supplemental_occupied'],
                'other_beds' => 0,
                'waiting_beds' => 0,
                'waiting_patients' => 0,
                'unassigned' => $unassigned,
            ],
            'warnings' => $warnings,
        ];
    }
}
