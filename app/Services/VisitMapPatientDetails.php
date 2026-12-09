<?php

namespace App\Services;

use DateTimeImmutable;
use DateTimeZone;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class VisitMapPatientDetails
{
    public function fetch(string $vn, string $date): array
    {
        $patient = DB::connection('pgsql')->table('ovst as o')
            ->leftJoin('patient as p', 'p.hn', '=', 'o.hn')
            ->where('o.vn', $vn)->where('o.vstdate', $date)
            ->select(['p.sex', 'p.birthday'])->first();
        $raw = $patient ? (array) $patient : [];
        $raw['visit_date'] = $date;
        $raw['vital_status'] = 'unavailable';
        // Missing optional screening data must not take down the queue map.
        try {
            $columns = Schema::connection('pgsql')->getColumnListing('opdscreen');
            if (in_array('vn', $columns, true)) {
                $mapping = config('visit_map.vital_columns', []);
                $select = ['vn'];
                foreach ($mapping as $field => $column) {
                    if (preg_match('/^[a-z_]+$/', $field) && in_array($column, $columns, true)) $select[] = $column . ' as ' . $field;
                }
                foreach (['update_datetime', 'pregnancy'] as $column) if (in_array($column, $columns, true)) $select[] = $column;
                $query = DB::connection('pgsql')->table('opdscreen')->where('vn', $vn)->select($select);
                if (in_array('update_datetime', $columns, true)) $query->orderByRaw('update_datetime DESC NULLS LAST');
                $rows = $query->limit(2)->get();
                // Do not silently combine measurements from different screening rows.
                $latestIsUnique = $rows->count() > 1 && !empty($rows[0]->update_datetime)
                    && $rows[0]->update_datetime !== ($rows[1]->update_datetime ?? null);
                if ($rows->count() === 1 || $latestIsUnique) {
                    $screen = (array) $rows->first();
                    unset($screen['vn']);
                    $raw = array_merge($raw, $screen);
                    $raw['vital_status'] = 'available';
                } else $raw['vital_status'] = $rows->count() ? 'multiple_records' : 'not_recorded';
            }
        } catch (\Throwable $error) { report($error); }
        return $this->normalize($raw);
    }

    public function normalize(array $row): array
    {
        $age = null;
        $birth = $this->date($row['birthday'] ?? null);
        $visitDate = $this->date($row['visit_date'] ?? null);
        if ($birth && $visitDate && $birth <= $visitDate) $age = $birth->diff($visitDate)->y;
        $sex = ['1' => 'ชาย', '2' => 'หญิง'][(string) ($row['sex'] ?? '')] ?? 'ไม่ระบุ';
        $vitals = [];
        foreach (['weight', 'height', 'bmi', 'systolic', 'diastolic', 'pulse', 'temperature', 'respiratory_rate'] as $key) {
            $value = $row[$key] ?? null;
            $vitals[$key] = is_numeric($value) && is_finite((float) $value) && (float) $value > 0 ? (float) $value : null;
        }
        $bmiSource = $vitals['bmi'] !== null ? 'recorded' : null;
        if ($vitals['bmi'] === null && $vitals['weight'] !== null && $vitals['height'] !== null) {
            $vitals['bmi'] = round($vitals['weight'] / (($vitals['height'] / 100) ** 2), 1);
            $bmiSource = 'calculated';
        }
        $bmi = $vitals['bmi'];
        $level = null;
        // Adult Asian cutoffs. Do not apply adult labels to children or unknown ages.
        $pregnancy = !in_array(strtoupper(trim((string) ($row['pregnancy'] ?? ''))), ['', 'N', '0', 'NO', 'FALSE'], true);
        if ($age !== null && $age >= 20 && $bmi !== null && !$pregnancy) {
            $level = $bmi < 18.5 ? 'น้ำหนักต่ำกว่าเกณฑ์' : ($bmi < 23 ? 'สมส่วน' : ($bmi < 25 ? 'น้ำหนักเกิน' : ($bmi < 30 ? 'อ้วนระดับ 1' : 'อ้วนระดับ 2')));
        }
        return [
            'sex' => $sex, 'age_years' => $age, 'vitals' => $vitals,
            'bmi_source' => $bmiSource, 'bmi_level' => $level,
            'bmi_note' => $bmi !== null && $level === null ? 'ไม่แปลระดับ BMI เมื่ออายุต่ำกว่า 20 ปี ไม่ทราบอายุ หรือมีบันทึกการตั้งครรภ์' : 'ระดับ BMI ตามเกณฑ์ผู้ใหญ่เอเชีย',
            'screen_updated_at' => $row['update_datetime'] ?? null,
            'vital_status' => $row['vital_status'] ?? 'unavailable',
        ];
    }

    private function date($value): ?DateTimeImmutable
    {
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) $value)) return null;
        $date = DateTimeImmutable::createFromFormat('!Y-m-d', (string) $value, new DateTimeZone('Asia/Bangkok'));
        $errors = DateTimeImmutable::getLastErrors();
        return $date && (!$errors || (!$errors['warning_count'] && !$errors['error_count'])) ? $date : null;
    }
}
