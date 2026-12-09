<?php

namespace App\Services;

use Illuminate\Validation\ValidationException;

class LifeExpectancyWorkbook
{
    public function read(string $path): array
    {
        $book = (new LifeExpectancyXlsxReader)->read($path);
        $meta = $book['ข้อมูลรายปี'] ?? null; $ages = $book['ประชากรและการตาย'] ?? null; $months = $book['เกิดตายรายเดือน'] ?? null;
        $version = $meta ? $this->cell($meta, 'A1') : null;
        if (!$meta || !$ages || !$months || !in_array($version, ['LE_MAEWONG_V1', 'LE_MAEWONG_V2'], true)) $this->fail('ชื่อชีตหรือรุ่นเทมเพลตไม่ตรง');
        foreach ([[$ages, 39, ['A', 'B', 'C', 'D']], [$months, 13, ['A', 'B', 'C', 'D', 'E']]] as [$sheet, $last, $columns]) {
            for ($row = $last + 1; $row <= $sheet['last_row']; $row++) foreach ($columns as $column) {
                $value = $this->cell($sheet, $column.$row);
                if ($value !== null && $value !== '') $this->fail('มีแถวข้อมูลเกินเทมเพลต กรุณาตรวจรายการซ้ำ');
            }
        }
        $data = ['year_be' => $this->cell($meta, 'B2'), 'source' => $this->cell($meta, 'B3'), 'births_male' => $this->cell($meta, 'B4'), 'births_female' => $this->cell($meta, 'B5'), 'notes' => $this->cell($meta, 'B6'), 'ages' => [], 'months' => []];
        $row = 2;
        foreach (['male', 'female'] as $sex) foreach (array_keys(LifeTableCalculator::bands()) as $age) {
            if ($this->cell($ages, 'A'.$row) !== $sex || (string) $this->cell($ages, 'B'.$row) !== (string) $age) $this->fail('ลำดับเพศหรือช่วงอายุถูกเปลี่ยนที่แถว '.$row);
            $data['ages'][$sex][$age] = ['population' => $this->cell($ages, 'C'.$row), 'deaths' => $this->cell($ages, 'D'.$row)]; $row++;
        }
        if ($version === 'LE_MAEWONG_V2') {
            $health = $book['สถานะสุขภาพ'] ?? null;
            if (!$health) $this->fail('เทมเพลตรุ่น 2 ต้องมีชีตสถานะสุขภาพ แม้ยังเว้นว่าง');
            $data['health_source'] = $this->cell($health, 'G2'); $data['health_year_be'] = $this->cell($health, 'G3'); $data['health_scope'] = $this->cell($health, 'G4');
            for ($row = 40; $row <= $health['last_row']; $row++) foreach (['A', 'B', 'C'] as $col) {
                $value = $this->cell($health, $col.$row); if ($value !== null && $value !== '') $this->fail('มีแถวสถานะสุขภาพเกินเทมเพลต');
            }
            $row = 2;
            foreach (['male', 'female'] as $sex) foreach (array_keys(LifeTableCalculator::bands()) as $age) {
                if ($this->cell($health, 'A'.$row) !== $sex || (string) $this->cell($health, 'B'.$row) !== (string) $age) $this->fail('ลำดับเพศ/อายุในชีตสถานะสุขภาพถูกเปลี่ยน');
                $data['ages'][$sex][$age]['health_weight'] = $this->cell($health, 'C'.$row); $row++;
            }
        }
        for ($month = 1; $month <= 12; $month++) {
            $row = $month + 1;
            if ((string) $this->cell($months, 'A'.$row) !== (string) $month) $this->fail('ลำดับเดือนถูกเปลี่ยน');
            foreach (array_combine(['B', 'C', 'D', 'E'], LifeExpectancyInput::MONTH_FIELDS) as $col => $key) $data['months'][$month][$key] = $this->cell($months, $col.$row);
        }
        return $data;
    }

    private function cell($sheet, string $address)
    {
        $cell = $sheet['cells'][$address] ?? null;
        if ($cell === null) return null;
        if ($cell['formula'] || $cell['error'] || $cell['boolean']) $this->fail('ช่อง '.$sheet['title'].'!'.$address.' ต้องเป็นค่าจริง ไม่ใช้สูตรหรือค่าผิดพลาด');
        $value = $cell['value']; return is_string($value) ? trim($value) : $value;
    }

    private function fail(string $message): void { throw ValidationException::withMessages(['workbook' => $message]); }
}
