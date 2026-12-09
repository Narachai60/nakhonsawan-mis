<?php

namespace App\Services;

/** Local unadjusted life table + Sullivan health adjustment, BOD Thailand report (2024), pp.5–6. */
class LifeExpectancyReport
{
    public const METHOD = 'TH-JHS19-SULLIVAN-2024-v2';
    public const HEALTH_SCOPES = ['district' => 'อำเภอแม่วงก์', 'province' => 'จังหวัดนครสวรรค์ (ตัวแทน)', 'region' => 'ระดับภาค (ตัวแทน)', 'national' => 'ระดับประเทศ (ตัวแทน)'];

    public function __construct(private LifeTableCalculator $calculator) {}

    public function healthErrors(array $rows, array $meta): array
    {
        $errors = []; $keys = [];
        foreach ($rows as $row) {
            $key = ($row['sex'] ?? '').':'.($row['age_start'] ?? '');
            $v = $row['health_weight'] ?? null;
            if (isset($keys[$key]) || !in_array($row['sex'] ?? '', ['male', 'female'], true) || !array_key_exists($row['age_start'] ?? -1, LifeTableCalculator::bands())) $errors[] = 'ข้อมูลสถานะสุขภาพมีเพศ/ช่วงอายุซ้ำหรือไม่ตรงตาราง';
            $keys[$key] = true;
            if ($v === null || $v === '' || !is_numeric($v) || !is_finite((float) $v) || $v < 0 || $v > 1) $errors[] = 'น้ำหนักสุขภาพต้องครบทั้ง 19 ช่วงอายุ × 2 เพศ และอยู่ในช่วง 0–1';
        }
        if (count($rows) !== 38) $errors[] = 'ข้อมูลสถานะสุขภาพต้องครบ 38 แถว';
        if (!trim($meta['health_source'] ?? '')) $errors[] = 'ระบุแหล่งสำรวจ วิธีคำนวณน้ำหนัก และการคำนึงถึงภาวะป่วยร่วม';
        if (empty($meta['health_year_ad']) || $meta['health_year_ad'] > ($meta['year_ad'] ?? 0)) $errors[] = 'ระบุปีสำรวจสุขภาพที่ไม่เกินปีตารางชีพ';
        if (!array_key_exists($meta['health_scope'] ?? '', self::HEALTH_SCOPES)) $errors[] = 'ระบุระดับพื้นที่ที่ข้อมูลสุขภาพเป็นตัวแทน';
        return array_values(array_unique($errors));
    }

    public function summarize(array $rows, ?int $birthsMale, ?int $birthsFemale, array $meta = []): array
    {
        $report = $this->calculator->summarize($rows, $birthsMale, $birthsFemale);
        $entered = count(array_filter($rows, fn ($r) => isset($r['health_weight']) && $r['health_weight'] !== ''));
        $errors = $this->healthErrors($rows, $meta);
        $available = !$errors && $report['all']['valid'] && $report['male']['valid'] && $report['female']['valid'];
        $report['health'] = ['available' => $available, 'inputs_valid' => !$errors, 'entered' => $entered, 'errors' => $errors];
        $weights = [];
        foreach ($rows as $row) $weights[$row['sex']][$row['age_start']] = $row;
        foreach (['male', 'female', 'all'] as $sex) {
            $report[$sex] += ['hale0' => null, 'hale60' => null, 'gap0' => null, 'gap60' => null];
            if (!$available) continue;
            $healthyT = 0.0;
            for ($i = count($report[$sex]['rows']) - 1; $i >= 0; $i--) {
                $row = &$report[$sex]['rows'][$i]; $age = $row['age_start'];
                // Aggregate the health index by population at each age, then use the combined life table.
                $h = $sex !== 'all' ? (float) $weights[$sex][$age]['health_weight'] :
                    ($weights['male'][$age]['population'] * $weights['male'][$age]['health_weight'] + $weights['female'][$age]['population'] * $weights['female'][$age]['health_weight']) / $row['population'];
                $row['health_weight'] = $h; $row['YLHx'] = $row['Lx'] * $h;
                $healthyT += $row['YLHx']; $row['healthy_Tx'] = $healthyT;
                $row['hale'] = $row['lx'] > 0 ? $healthyT / $row['lx'] : null;
                if (in_array($age, [0, 60], true)) {
                    $report[$sex]['hale'.$age] = $row['hale'];
                    $report[$sex]['gap'.$age] = $row['hale'] === null ? null : max(0, $row['ex'] - $row['hale']);
                }
                unset($row);
            }
        }
        $counted = count(array_filter($rows, fn ($r) => isset($r['population'], $r['deaths'])));
        $report['quality'] = ['complete_rows' => $counted, 'expected_rows' => 38,
            'zero_death_rows' => count(array_filter($rows, fn ($r) => isset($r['deaths']) && (int) $r['deaths'] === 0)),
            'infant_deaths' => $counted === 38 ? array_sum(array_column(array_filter($rows, fn ($r) => (int) $r['age_start'] === 0), 'deaths')) : null];
        return $report;
    }

    /** Sum deaths and annual mid-year populations (person-years); never average annual LE. */
    public function pooled(array $datasets, int $endYear, int $span): array
    {
        if (!in_array($span, [3, 5], true)) throw new \InvalidArgumentException('Pooled period must be 3 or 5 years');
        $years = range($endYear - $span + 1, $endYear); $found = [];
        foreach ($datasets as $dataset) if (in_array($dataset['year_ad'], $years, true)) $found[$dataset['year_ad']] = $dataset;
        $missing = array_values(array_diff($years, array_keys($found)));
        if ($missing) return ['valid' => false, 'missing' => array_map(fn ($y) => $y + 543, $missing), 'report' => null];
        $rows = []; $errors = [];
        foreach ($found as $dataset) {
            $summary = $this->calculator->summarize($dataset['age_rows'], null, null);
            // A year may have zero 85+ deaths; pooling can close this band, but missing/invalid counts cannot be filled.
            foreach (['male', 'female'] as $sex) {
                if (($summary[$sex]['unavailable_reason'] ?? null) === 'open_zero_deaths') continue;
                foreach ($summary[$sex]['errors'] as $error) $errors[] = $error;
            }
            foreach ($dataset['age_rows'] as $row) {
                $key = $row['sex'].':'.$row['age_start'];
                if (!isset($rows[$key])) $rows[$key] = ['sex' => $row['sex'], 'age_start' => $row['age_start'], 'population' => 0, 'deaths' => 0];
                $rows[$key]['population'] += $row['population'] ?? 0; $rows[$key]['deaths'] += $row['deaths'] ?? 0;
            }
        }
        $report = $errors ? null : $this->calculator->summarize(array_values($rows), null, null);
        return ['valid' => (bool) ($report && $report['all']['valid'] && $report['male']['valid'] && $report['female']['valid']), 'missing' => [], 'report' => $report];
    }
}
