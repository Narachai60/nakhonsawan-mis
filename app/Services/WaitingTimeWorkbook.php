<?php

namespace App\Services;

use Carbon\Carbon;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

class WaitingTimeWorkbook
{
    private const HEADER_ROW = 5;

    public function write(array $report, string $path): void
    {
        $book = new Spreadsheet;
        try {
            $book->getDefaultStyle()->getFont()->setName('Tahoma')->setSize(10);
            $filters = $report['filters'];
            $group = match ($filters['visit_group']) {
                'all' => 'ผู้ป่วยทั้งหมด',
                'appointed' => 'ผู้ป่วยมีนัด',
                'walk_in' => 'ผู้ป่วยไม่มีนัด',
            };
            $range = $this->thaiDate($filters['start_date']).' ถึง '.$this->thaiDate($filters['end_date']);
            $metadata = [$group.' | '.$range, 'อัปเดตข้อมูล '.$filters['updated_at'].' น.'];
            if ($filters['exclude_lab'] ?? false) {
                $metadata[] = 'เฉพาะ Visit ที่ไม่มีรายการสั่งแล็บ';
            }

            $this->writeSummary($book->getActiveSheet(), $report['summary'], $metadata);
            foreach (['daily' => 'รายวัน', 'monthly' => 'รายเดือน', 'yearly' => 'รายปี'] as $period => $label) {
                $sheet = $book->createSheet();
                $sheet->setTitle($label);
                $this->writeSheet($sheet, $this->columns($period), $report[$period], $metadata);
            }

            $book->setActiveSheetIndex(0);
            (new Xlsx($book))->save($path);
        } finally {
            $book->disconnectWorksheets();
        }
    }

    private function thaiDate(string $date): string
    {
        $day = Carbon::parse($date, 'Asia/Bangkok');
        return $day->format('d/m/').($day->year + 543);
    }

    private function writeSummary(Worksheet $sheet, array $summary, array $metadata): void
    {
        $sheet->setTitle('สรุป');
        $this->writeTitle($sheet, 'สรุประยะเวลารอคอย', $metadata, 'C');
        $sheet->getColumnDimension('A')->setWidth(42);
        $sheet->getColumnDimension('B')->setWidth(15);
        $sheet->getColumnDimension('C')->setWidth(13);

        $sections = [
            'ปริมาณบริการ' => [
                'visit_count' => ['จำนวนครั้งรับบริการ', 'Visit', '0'],
                'patient_count' => ['จำนวนผู้รับบริการไม่ซ้ำ', 'คน', '0'],
            ],
            'ระยะเวลารอ' => [
                'avg_wait_visit_to_screen_min' => ['รอซักประวัติเฉลี่ย', 'นาที', '0.00'],
                'avg_wait_screen_to_doctor_min' => ['รอตรวจเฉลี่ย', 'นาที', '0.00'],
                'avg_wait_doctor_to_rx_min' => ['รอรับยาเฉลี่ย', 'นาที', '0.00'],
                'avg_total_wait_min' => ['รอรวมเฉลี่ย', 'นาที', '0.00'],
                'median_total_wait_min' => ['มัธยฐานเวลารอรวม', 'นาที', '0.00'],
                'p90_total_wait_min' => ['P90 เวลารอรวม', 'นาที', '0.00'],
                'p95_total_wait_min' => ['P95 เวลารอรวม', 'นาที', '0.00'],
                'min_total_wait_min' => ['รอรวมน้อยสุด', 'นาที', '0.00'],
                'max_total_wait_min' => ['รอรวมนานสุด', 'นาที', '0.00'],
            ],
            'ร้อยละตามเวลารอรวม' => [
                'within_60_percent' => ['ภายใน 60 นาที', '', '0.00%'],
                'within_90_percent' => ['ภายใน 90 นาที', '', '0.00%'],
                'within_120_percent' => ['ภายใน 120 นาที', '', '0.00%'],
                'over_120_percent' => ['เกิน 120 นาที', '', '0.00%'],
            ],
            'จำนวนครั้งตามช่วงเวลารอรวม' => [
                'wait_0_60_count' => ['ไม่เกิน 60 นาที', 'Visit', '0'],
                'wait_61_90_count' => ['มากกว่า 60 ถึง 90 นาที', 'Visit', '0'],
                'wait_91_120_count' => ['มากกว่า 90 ถึง 120 นาที', 'Visit', '0'],
                'wait_over_120_count' => ['เกิน 120 นาที', 'Visit', '0'],
            ],
        ];

        $hasVisits = (int) $summary['visit_count'] > 0;
        $row = self::HEADER_ROW;
        foreach ($sections as $title => $metrics) {
            $sheet->fromArray([$title, 'ค่า', 'หน่วย'], null, "A{$row}");
            $this->styleHeader($sheet, $row++, 'C');

            foreach ($metrics as $key => [$label, $unit, $format]) {
                $sheet->fromArray([$label, null, $unit], null, "A{$row}");
                if ($hasVisits || $format === '0') {
                    $this->writeNumber($sheet, "B{$row}", $summary[$key], $format);
                    $sheet->getStyle("B{$row}")->getNumberFormat()->setFormatCode($format);
                } else {
                    $sheet->setCellValueExplicit("B{$row}", '—', DataType::TYPE_STRING);
                }
                $row++;
            }
            $row++;
        }
        $sheet->freezePane('A6');
    }

    private function columns(string $period): array
    {
        $periodLabel = ['daily' => 'วันที่ (พ.ศ.)', 'monthly' => 'เดือน (พ.ศ.)', 'yearly' => 'ปี พ.ศ.'][$period];
        $columns = [
            'period_text' => [$periodLabel, 17, null],
            'visit_count' => ['Visit', 10, '0'],
            'patient_count' => ['คน', 10, '0'],
        ];
        if ($period === 'daily') {
            $columns['doctor_count'] = ['แพทย์ (คน)', 13, '0'];
        }

        return $columns + [
            'avg_wait_visit_to_screen_min' => ['รอซักประวัติ (นาที)', 19, '0.00'],
            'avg_wait_screen_to_doctor_min' => ['รอตรวจ (นาที)', 17, '0.00'],
            'avg_wait_doctor_to_rx_min' => ['รอรับยา (นาที)', 16, '0.00'],
            'avg_total_wait_min' => ['รอรวมเฉลี่ย (นาที)', 18, '0.00'],
            'median_total_wait_min' => ['Median (นาที)', 16, '0.00'],
            'p90_total_wait_min' => ['P90 (นาที)', 13, '0.00'],
            'p95_total_wait_min' => ['P95 (นาที)', 13, '0.00'],
            'max_total_wait_min' => ['นานสุด (นาที)', 16, '0.00'],
            'within_60_percent' => ['ใน 60 นาที', 15, '0.00%'],
            'within_120_percent' => ['ใน 120 นาที', 16, '0.00%'],
            'over_120_percent' => ['เกิน 120 นาที', 16, '0.00%'],
            'first_visit_time' => ['เปิด Visit แรก', 23, null],
            'last_rx_time' => ['จ่ายยาสุดท้าย', 23, null],
        ];
    }

    private function writeSheet(Worksheet $sheet, array $columns, array $rows, array $metadata): void
    {
        $lastColumn = Coordinate::stringFromColumnIndex(count($columns));
        $header = self::HEADER_ROW;
        $firstDataRow = $header + 1;
        $lastRow = $header + count($rows);
        $this->writeTitle($sheet, 'รายงานระยะเวลารอคอย '.$sheet->getTitle(), $metadata, $lastColumn);
        $this->styleHeader($sheet, $header, $lastColumn);
        $sheet->freezePane('B'.$firstDataRow);
        if ($rows !== []) {
            $sheet->setAutoFilter("A{$header}:{$lastColumn}{$lastRow}");
        }

        $index = 0;
        foreach ($columns as $key => [$label, $width, $format]) {
            $letter = Coordinate::stringFromColumnIndex(++$index);
            $sheet->getColumnDimension($letter)->setWidth($width);
            $sheet->setCellValueExplicit($letter.$header, $label, DataType::TYPE_STRING);
            if ($format !== null && $rows !== []) {
                $sheet->getStyle("{$letter}{$firstDataRow}:{$letter}{$lastRow}")
                    ->getNumberFormat()->setFormatCode($format);
            }
            foreach ($rows as $offset => $values) {
                $value = $values[$key] ?? null;
                if ($value === null) {
                    continue;
                }
                $cell = $letter.($firstDataRow + $offset);
                if ($format === null) {
                    $sheet->setCellValueExplicit($cell, (string) $value, DataType::TYPE_STRING);
                } else {
                    $this->writeNumber($sheet, $cell, $value, $format);
                }
            }
        }
    }

    private function writeTitle(Worksheet $sheet, string $title, array $metadata, string $lastColumn): void
    {
        foreach ([$title, ...$metadata] as $index => $text) {
            $row = $index + 1;
            $sheet->mergeCells("A{$row}:{$lastColumn}{$row}");
            $sheet->setCellValueExplicit("A{$row}", $text, DataType::TYPE_STRING);
        }
        $sheet->getStyle('A1')->getFont()->setBold(true)->setSize(14)->getColor()->setRGB('0F2A5F');
        $sheet->getRowDimension(1)->setRowHeight(26);
    }

    private function styleHeader(Worksheet $sheet, int $row, string $lastColumn): void
    {
        $sheet->getRowDimension($row)->setRowHeight(30);
        $sheet->getStyle("A{$row}:{$lastColumn}{$row}")->applyFromArray([
            'font' => ['bold' => true, 'color' => ['rgb' => 'FFFFFF']],
            'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => '1E3A8A']],
            'alignment' => ['vertical' => Alignment::VERTICAL_CENTER, 'wrapText' => true],
        ]);
    }

    private function writeNumber(Worksheet $sheet, string $cell, mixed $value, string $format): void
    {
        $number = $format === '0.00%' ? (float) $value / 100 : (float) $value;
        $sheet->setCellValueExplicit($cell, $number, DataType::TYPE_NUMERIC);
    }
}
