<?php

namespace App\Services;

/** Abridged life table: Thai Journal of Health Science 33(2), 2024, pp.197–198. */
class LifeTableCalculator
{
    public const METHOD = 'TH-JHS-2024-19-v1';
    public const SOURCE = 'https://ihppthaigov.net/sa22/publication/download/fl_1714536122705.pdf';

    public static function bands(): array
    {
        $bands = [0 => ['label' => 'ต่ำกว่า 1 ปี', 'n' => 1, 'a' => 0.1], 1 => ['label' => '1–4 ปี', 'n' => 4, 'a' => 0.4]];
        for ($x = 5; $x <= 80; $x += 5) {
            $bands[$x] = ['label' => $x.'–'.($x + 4).' ปี', 'n' => 5, 'a' => 0.5];
        }
        $bands[85] = ['label' => '85 ปีขึ้นไป', 'n' => null, 'a' => null];
        return $bands;
    }

    /** Input: one explicitly recorded population/deaths row per age band. Blank is never zero. */
    public function calculate(array $input): array
    {
        $bands = self::bands();
        $indexed = []; $errors = [];
        foreach ($input as $row) {
            $age = $row['age_start'] ?? null;
            if (!is_numeric($age) || !array_key_exists((int) $age, $bands) || (int) $age != $age) {
                $errors[] = 'พบช่วงอายุที่ไม่อยู่ในตารางชีพ'; continue;
            }
            $age = (int) $age;
            if (isset($indexed[$age])) $errors[] = 'ช่วงอายุ '.$bands[$age]['label'].' ซ้ำ';
            $indexed[$age] = $row;
        }
        foreach ($bands as $age => $band) {
            $row = $indexed[$age] ?? [];
            foreach (['population' => 'ประชากรกลางปี', 'deaths' => 'ผู้เสียชีวิต'] as $key => $label) {
                $value = $row[$key] ?? null;
                if ($value === null || $value === '' || !is_numeric($value) || !is_finite((float) $value) || $value < 0 || floor((float) $value) != $value) {
                    $errors[] = $label.' '.$band['label'].' ยังไม่ครบหรือไม่ใช่จำนวนเต็มตั้งแต่ 0';
                }
            }
            if (isset($row['population']) && is_numeric($row['population']) && $row['population'] == 0) {
                $errors[] = 'ประชากรกลางปี '.$band['label'].' เป็น 0 จึงหาอัตราตายไม่ได้';
            }
        }
        if ($errors) return ['valid' => false, 'errors' => array_values(array_unique($errors)), 'rows' => [], 'e0' => null, 'e60' => null];
        $rows = []; $l = 100000.0;
        foreach ($bands as $age => $band) {
            $p = (int) $indexed[$age]['population']; $d = (int) $indexed[$age]['deaths'];
            $m = $d / $p; $n = $band['n']; $a = $band['a'];
            $q = $n === null ? 1.0 : $n * $m / (1 + (1 - $a) * $n * $m);
            if ($q < 0 || $q > 1 || !is_finite($q)) {
                return ['valid' => false, 'errors' => ['อัตราตาย '.$band['label'].' ให้ความน่าจะเป็นเกินช่วง 0–1 กรุณาตรวจยอดและฐานประชากร'], 'rows' => [], 'e0' => null, 'e60' => null];
            }
            if ($n === null && $m <= 0) {
                return ['valid' => false, 'unavailable_reason' => 'open_zero_deaths', 'errors' => ['กลุ่ม 85 ปีขึ้นไปไม่มีผู้เสียชีวิต จึงปิดตารางชีพไม่ได้ ไม่ประมาณค่าทดแทน'], 'rows' => [], 'e0' => null, 'e60' => null];
            }
            $dx = $l * $q; $next = $l - $dx;
            $L = $n === null ? $l / $m : $n * ($next + $a * $dx);
            $rows[$age] = ['age_start' => $age, 'label' => $band['label'], 'population' => $p, 'deaths' => $d, 'n' => $n, 'a' => $a, 'mx' => $m, 'qx' => $q, 'lx' => $l, 'dx' => $dx, 'Lx' => $L];
            $l = $next;
        }
        $T = 0.0;
        foreach (array_reverse(array_keys($rows)) as $age) {
            $T += $rows[$age]['Lx']; $rows[$age]['Tx'] = $T;
            $rows[$age]['ex'] = $rows[$age]['lx'] > 0 ? $T / $rows[$age]['lx'] : null;
        }
        return ['valid' => true, 'errors' => [], 'rows' => array_values($rows), 'e0' => $rows[0]['ex'], 'e60' => $rows[60]['ex']];
    }

    public function summarize(array $rows, ?int $birthsMale, ?int $birthsFemale): array
    {
        $bySex = ['male' => [], 'female' => []];
        foreach ($rows as $row) {
            if (isset($bySex[$row['sex'] ?? ''])) $bySex[$row['sex']][] = $row;
        }
        $result = [];
        foreach ($bySex as $sex => $items) $result[$sex] = $this->calculate($items);
        $combined = [];
        foreach (array_keys(self::bands()) as $age) {
            $r = ['age_start' => $age, 'population' => null, 'deaths' => null];
            foreach (['population', 'deaths'] as $key) {
                $values = [];
                foreach ($bySex as $items) {
                    $found = array_values(array_filter($items, fn ($item) => (int) $item['age_start'] === $age));
                    $values[] = count($found) === 1 ? ($found[0][$key] ?? null) : null;
                }
                if (!in_array(null, $values, true) && !in_array('', $values, true)) $r[$key] = array_sum($values);
            }
            $combined[] = $r;
        }
        $result['all'] = $this->calculate($combined);
        $complete = fn ($key) => count($rows) === 38 && count(array_filter($rows, fn ($r) => isset($r[$key]) && $r[$key] !== '')) === 38;
        $p = $complete('population') ? array_sum(array_column($rows, 'population')) : null;
        $d = $complete('deaths') ? array_sum(array_column($rows, 'deaths')) : null;
        $b = $birthsMale !== null && $birthsFemale !== null ? $birthsMale + $birthsFemale : null;
        $infants = array_filter($combined, fn ($r) => $r['age_start'] === 0);
        $infantDeaths = array_values($infants)[0]['deaths'];
        $result['totals'] = ['population' => $p, 'deaths' => $d, 'births' => $b,
            'birth_rate' => $p > 0 && $b !== null ? 1000 * $b / $p : null,
            'death_rate' => $p > 0 && $d !== null ? 1000 * $d / $p : null,
            'infant_mortality' => $b > 0 && $infantDeaths !== null ? 1000 * $infantDeaths / $b : null,
            'natural_change' => $b !== null && $d !== null ? $b - $d : null];
        return $result;
    }
}
