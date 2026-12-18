<?php

namespace App\Services;

use DateTimeImmutable;
use DateTimeZone;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class VisitMapPatientDetails
{
    /**
     * PDPA-safe summary for public queue display: never queries or returns individual
     * vital signs (weight/height/BMI/BP/pulse/temp/RR), pregnancy indicators, or exact age.
     */
    public function fetch(string $vn, string $date): array
    {
        $patient = DB::connection('pgsql')->table('ovst as o')
            ->leftJoin('patient as p', 'p.hn', '=', 'o.hn')
            ->where('o.vn', $vn)->where('o.vstdate', $date)
            ->select(['p.sex', 'p.birthday'])->first();

        $raw = $patient ? (array) $patient : [];
        $raw['visit_date'] = $date;

        return $this->normalize($raw);
    }

    public function normalize(array $row): array
    {
        $age = null;
        $birth = $this->date($row['birthday'] ?? null);
        $visitDate = $this->date($row['visit_date'] ?? null);
        if ($birth && $visitDate && $birth <= $visitDate) {
            $age = $birth->diff($visitDate)->y;
        }

        $sex = ['1' => 'ชาย', '2' => 'หญิง'][(string) ($row['sex'] ?? '')] ?? 'ไม่ระบุ';
        $ageGroup = $age === null
            ? 'ไม่ระบุกลุ่มอายุ'
            : ($age < 15 ? 'เด็ก (< 15 ปี)' : ($age < 60 ? 'ผู้ใหญ่ (15–59 ปี)' : 'ผู้สูงอายุ (60 ปีขึ้นไป)'));

        return [
            'sex' => $sex,
            'age_group' => $ageGroup,
            'age_years' => null,
            'vitals' => [],
            'bmi_source' => null,
            'bmi_level' => null,
            'bmi_note' => 'สงวนข้อมูลสัญญาณชีพรายบุคคลตามนโยบาย PDPA',
            'screen_updated_at' => null,
            'vital_status' => 'redacted',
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
