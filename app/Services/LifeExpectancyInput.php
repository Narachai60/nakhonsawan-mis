<?php

namespace App\Services;

use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

class LifeExpectancyInput
{
    public const MONTH_FIELDS = ['births_male', 'births_female', 'deaths_male', 'deaths_female'];
    public const MONTH_LABELS = ['births_male' => 'เกิดชาย', 'births_female' => 'เกิดหญิง', 'deaths_male' => 'ตายชาย', 'deaths_female' => 'ตายหญิง'];

    public function validate(array $input): array
    {
        $rules = ['year_be' => 'required|integer|min:2500|max:'.(now()->year + 543), 'source' => 'required|string|max:500',
            'notes' => 'nullable|string|max:4000', 'births_male' => 'nullable|integer|min:0|max:10000000', 'births_female' => 'nullable|integer|min:0|max:10000000',
            'ages' => 'required|array|size:2', 'ages.male' => 'required|array|size:19', 'ages.female' => 'required|array|size:19',
            'months' => 'required|array|size:12', 'health_source' => 'nullable|string|max:500',
            'health_year_be' => 'nullable|integer|min:2500|max:'.(now()->year + 543),
            'health_scope' => 'nullable|in:district,province,region,national'];
        $attributes = ['year_be' => 'ปี พ.ศ.', 'source' => 'แหล่งข้อมูล', 'births_male' => 'เกิดมีชีพชาย', 'births_female' => 'เกิดมีชีพหญิง'];
        foreach (['male' => 'ชาย', 'female' => 'หญิง'] as $sex => $sexLabel) {
            foreach (LifeTableCalculator::bands() as $age => $band) {
                $rules["ages.$sex.$age.health_weight"] = 'nullable|numeric|min:0|max:1';
                $attributes["ages.$sex.$age.health_weight"] = 'น้ำหนักสุขภาพ '.$sexLabel.' '.$band['label'];
                foreach (['population' => 'ประชากรกลางปี', 'deaths' => 'ตาย'] as $key => $keyLabel) {
                    $rules["ages.$sex.$age.$key"] = 'nullable|integer|min:0|max:10000000';
                    $attributes["ages.$sex.$age.$key"] = $keyLabel.' '.$sexLabel.' '.$band['label'];
                }
            }
        }
        for ($month = 1; $month <= 12; $month++) {
            $rules['months.'.$month] = 'required|array';
            foreach (self::MONTH_FIELDS as $key) {
                $rules["months.$month.$key"] = 'nullable|integer|min:0|max:10000000';
                $attributes["months.$month.$key"] = 'เดือน '.$month.' '.self::MONTH_LABELS[$key];
            }
        }
        $valid = Validator::make($input, $rules, ['integer' => ':attribute ต้องเป็นจำนวนเต็ม', 'min' => ':attribute ต้องไม่น้อยกว่า :min', 'max' => ':attribute ต้องไม่เกิน :max', 'required' => 'กรุณาระบุ :attribute'], $attributes)->validate();
        $rows = []; $monthly = [];
        foreach (['male', 'female'] as $sex) foreach (array_keys(LifeTableCalculator::bands()) as $age) {
            $item = $valid['ages'][$sex][$age] ?? null;
            if (!is_array($item)) throw ValidationException::withMessages(['ages' => 'ช่วงอายุไม่ครบตามเทมเพลต']);
            $weight = $item['health_weight'] ?? null;
            $rows[] = ['sex' => $sex, 'age_start' => $age, 'population' => $this->count($item['population'] ?? null), 'deaths' => $this->count($item['deaths'] ?? null),
                'health_weight' => $weight === null || $weight === '' ? null : round((float) $weight, 8)];
        }
        for ($month = 1; $month <= 12; $month++) {
            $item = ['month' => $month];
            foreach (self::MONTH_FIELDS as $key) $item[$key] = $this->count($valid['months'][$month][$key] ?? null);
            $monthly[] = $item;
        }
        return ['year_ad' => (int) $valid['year_be'] - 543, 'source' => $valid['source'], 'notes' => $valid['notes'] ?? null,
            'births_male' => $this->count($valid['births_male'] ?? null), 'births_female' => $this->count($valid['births_female'] ?? null),
            'health_source' => $valid['health_source'] ?? null, 'health_scope' => $valid['health_scope'] ?? null,
            'health_year_ad' => empty($valid['health_year_be']) ? null : ((int) $valid['health_year_be'] - 543),
            'rows' => $rows, 'months' => $monthly];
    }

    private function count($value): ?int { return $value === null || $value === '' ? null : (int) $value; }

    public function publishErrors(array $data, LifeTableCalculator $calculator): array
    {
        $report = $calculator->summarize($data['rows'], $data['births_male'], $data['births_female']); $errors = [];
        foreach (['all' => 'รวม', 'male' => 'ชาย', 'female' => 'หญิง'] as $sex => $label) {
            // A genuine zero at 85+ is valid source data. Publish the counts while leaving annual LE unavailable.
            if (($report[$sex]['unavailable_reason'] ?? null) === 'open_zero_deaths') continue;
            foreach ($report[$sex]['errors'] as $error) $errors[] = $label.': '.$error;
        }
        if ($data['births_male'] === null || $data['births_female'] === null) $errors[] = 'ยังไม่กรอกยอดเกิดมีชีพชายและหญิง';
        $healthEntered = array_filter($data['rows'], fn ($r) => isset($r['health_weight']) && $r['health_weight'] !== '');
        if ($healthEntered || !empty($data['health_source']) || !empty($data['health_year_ad']) || !empty($data['health_scope'])) {
            foreach ((new LifeExpectancyReport($calculator))->healthErrors($data['rows'], $data) as $error) $errors[] = 'HALE: '.$error;
        }
        $months = $data['months']; $entered = false;
        foreach ($months as $row) foreach (self::MONTH_FIELDS as $key) if ($row[$key] !== null) $entered = true;
        if ($entered) {
            foreach (self::MONTH_FIELDS as $key) {
                if (count(array_filter($months, fn ($row) => $row[$key] !== null)) !== 12) { $errors[] = 'ข้อมูลรายเดือนต้องครบ 12 เดือนทั้ง 4 รายการ หรือเว้นว่างทั้งหมด'; break; }
                $annual = str_starts_with($key, 'births_') ? $data[$key] : array_sum(array_column(array_filter($data['rows'], fn ($r) => $r['sex'] === substr($key, 7)), 'deaths'));
                if ($annual !== null && array_sum(array_column($months, $key)) !== $annual) $errors[] = 'ยอดรายเดือน '.self::MONTH_LABELS[$key].' ไม่ตรงยอดรายปี';
            }
        }
        return array_values(array_unique($errors));
    }
}
