<?php

namespace App\Services;

use DateTimeImmutable;
use DateTimeZone;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Worksheet\PageSetup;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

class QueueFlowWorkbook
{
    public const SHEET_OVERVIEW = 'ภาพรวมและขั้นตอน';
    public const SHEET_DEPARTMENTS = 'สรุปรายจุดบริการOPD';
    public const SHEET_MINDMAP = 'เส้นทางรอยต่อMindMap';
    public const SHEET_DENSITY = 'ความหนาแน่นรายช่วงเวลา';

    private const SEVERITY_STYLES = [
        'ok' => ['fill' => 'DCFCE7', 'font' => '166534', 'label' => 'ปกติ'],
        'warn' => ['fill' => 'FEF3C7', 'font' => '92400E', 'label' => 'เฝ้าระวัง'],
        'critical' => ['fill' => 'FEE2E2', 'font' => '991B1B', 'label' => 'คอขวด'],
    ];

    private const DEFAULT_SEVERITY_STYLE = [
        'fill' => 'F1F5F9',
        'font' => '475569',
        'label' => '—',
    ];

    /**
     * Build structured data for all 4 Thai worksheets.
     * Pure PHP (zero vendor/PhpSpreadsheet dependency) so it can be tested standalone.
     *
     * @param array<string, mixed> $report
     * @return array<string, array<string, mixed>>
     */
    public function buildSheetData(array $report): array
    {
        $metadata = $this->buildMetadata($report);

        return [
            'overview' => $this->buildOverviewSheetData($report, $metadata),
            'departments' => $this->buildDepartmentsSheetData($report, $metadata),
            'mindmap' => $this->buildMindMapSheetData($report, $metadata),
            'density' => $this->buildDensitySheetData($report, $metadata),
        ];
    }

    /**
     * Write the 4-sheet Thai Excel workbook to $path.
     *
     * @param array<string, mixed> $report
     */
    public function write(array $report, string $path): void
    {
        $sheets = $this->buildSheetData($report);
        $book = new Spreadsheet;

        try {
            $book->getDefaultStyle()->getFont()->setName('Tahoma')->setSize(10);

            $overviewSheet = $book->getActiveSheet();
            $overviewSheet->setTitle($sheets['overview']['title']);
            $this->renderOverviewSheet($overviewSheet, $sheets['overview']);

            $deptSheet = $book->createSheet();
            $deptSheet->setTitle($sheets['departments']['title']);
            $this->renderTableSheet($deptSheet, $sheets['departments'], 'C');

            $mindMapSheet = $book->createSheet();
            $mindMapSheet->setTitle($sheets['mindmap']['title']);
            $this->renderTableSheet($mindMapSheet, $sheets['mindmap'], 'C');

            $densitySheet = $book->createSheet();
            $densitySheet->setTitle($sheets['density']['title']);
            $this->renderDensitySheet($densitySheet, $sheets['density'], $report['sla'] ?? []);

            $book->setActiveSheetIndex(0);
            (new Xlsx($book))->save($path);
        } finally {
            $book->disconnectWorksheets();
        }
    }

    /**
     * @param array<string, mixed> $report
     * @return list<string>
     */
    private function buildMetadata(array $report): array
    {
        $filters = is_array($report['filters'] ?? null) ? $report['filters'] : [];
        $summary = is_array($report['summary'] ?? null) ? $report['summary'] : [];

        $start = $this->thaiDate($this->stringOrNull($filters['start_date'] ?? null));
        $end = $this->thaiDate($this->stringOrNull($filters['end_date'] ?? null));
        $range = ($start !== '—' || $end !== '—') ? "{$start} ถึง {$end}" : 'ไม่ระบุช่วงวันที่';

        $visitGroup = match ((string) ($filters['visit_group'] ?? 'all')) {
            'walk_in' => 'Walk-in (ไม่มีนัด)',
            'appointed' => 'ผู้ป่วยนัด',
            default => 'ผู้ป่วยทั้งหมด',
        };

        $timeWindow = match ((string) ($filters['time_window'] ?? 'all')) {
            '0700_1630' => 'ช่วงเวลา 07:00–16:30 น.',
            'office', 'office_hours', 'in_hours' => 'ในเวลาราชการ (08:30–16:30)',
            'after_hours', 'off_hours' => 'นอกเวลาราชการ',
            default => 'ทั้งวัน',
        };

        $dayType = match ((string) ($filters['day_type'] ?? 'all')) {
            'workday' => 'เฉพาะวันราชการ',
            'holiday' => 'วันหยุด/เสาร์-อาทิตย์',
            default => 'ทุกวัน',
        };

        $labFilter = match ((string) ($filters['lab_filter'] ?? 'all')) {
            'with_lab' => 'เฉพาะมีแลป',
            'without_lab' => 'เฉพาะไม่มีแลป',
            default => 'ทั้งหมด (รวมมี/ไม่มีแลป)',
        };

        $depcode = (string) ($filters['depcode'] ?? 'all');
        $depText = $this->resolveDepartmentFilterLabel($depcode, $report);

        $includeOutliers = (bool) ($filters['include_outliers'] ?? false);
        if ($includeOutliers) {
            $outlierText = 'รวมเคสเวลาผิดปกติ (<1 น. หรือ >8 ชม.)';
        } else {
            $excludedSegs = (int) ($summary['excluded_outlier_segments'] ?? 0);
            $excludedVisits = (int) ($summary['excluded_outlier_visits'] ?? 0);
            $outlierText = $excludedSegs > 0 || $excludedVisits > 0
                ? "ตัดเคสผิดปกติออก ({$excludedSegs} ช่วง / {$excludedVisits} Visit)"
                : 'ตัดเคสผิดปกติออก (<1 น. หรือ >8 ชม.)';
        }

        $excludeOneStop = array_key_exists('exclude_one_stop', $filters)
            ? (bool) $filters['exclude_one_stop']
            : true;
        $excludeAnnualBlood = array_key_exists('exclude_annual_blood', $filters)
            ? (bool) $filters['exclude_annual_blood']
            : true;
        $excludeAbnormal = array_key_exists('exclude_abnormal', $filters)
            ? (bool) $filters['exclude_abnormal']
            : true;
        $excludeLunchBreak = array_key_exists('exclude_lunch_break', $filters)
            ? (bool) $filters['exclude_lunch_break']
            : true;
        $excludeRetroactive = array_key_exists('exclude_retroactive', $filters)
            ? (bool) $filters['exclude_retroactive']
            : true;

        $excludedAnnualBloodCount = (int) ($summary['excluded_annual_blood_visits'] ?? 0);
        $annualBloodText = $excludeAnnualBlood
            ? ($excludedAnnualBloodCount > 0
                ? "ไม่รวม 30 เจาะเลือด รพ.สต. (ตัดออก {$excludedAnnualBloodCount} Visit)"
                : 'ไม่รวม 30 เจาะเลือด รพ.สต. (spclty 31)')
            : 'รวม 30 เจาะเลือด รพ.สต.';

        $bucket = (int) ($filters['bucket_minutes'] ?? ($report['density']['bucket_minutes'] ?? 60));
        if ($bucket <= 0) {
            $bucket = 60;
        }

        $excludedOneStopCount = (int) ($summary['excluded_one_stop_visits'] ?? 0);
        if ($excludeOneStop) {
            $scopeText = $excludedOneStopCount > 0
                ? "เฉพาะผู้ป่วยนอก OPD (ไม่รวม One-Stop Service, ตัดออก {$excludedOneStopCount} Visit)"
                : 'เฉพาะผู้ป่วยนอก OPD (ไม่รวม One-Stop Service)';
        } else {
            $scopeText = 'รวมทุกจุดบริการ (OPD + One-Stop Service)';
        }

        $extraFlags = sprintf(
            'Admit/ER/ยกเลิก/Z532: %s | พักเที่ยง: %s | บันทึกย้อนหลัง: %s',
            $excludeAbnormal ? 'ตัดออก' : 'รวมทั้งหมด',
            $excludeLunchBreak ? 'ตัดออก' : 'รวมทั้งหมด',
            $excludeRetroactive ? 'ตัดออก' : 'รวมทั้งหมด'
        );

        $updatedAt = trim((string) ($filters['updated_at'] ?? ''));
        $updatedLine = $updatedAt !== '' ? "อัปเดตข้อมูล {$updatedAt} น." : 'อัปเดตข้อมูล —';

        return [
            "ขอบเขตข้อมูล: {$scopeText} | ช่วงวันที่ {$range}",
            "กลุ่มผู้ป่วย: {$visitGroup} | ช่วงเวลา: {$timeWindow} | ประเภทวัน: {$dayType} | แลป: {$labFilter}",
            "แผนก: {$depText} | {$annualBloodText} | {$extraFlags} | ค่าผิดปกติ: {$outlierText} | ราย {$bucket} น. | {$updatedLine}",
        ];
    }

    /**
     * @param array<string, mixed> $report
     */
    private function resolveDepartmentFilterLabel(string $depcode, array $report): string
    {
        if ($depcode === '' || $depcode === 'all') {
            return 'ทุกจุดบริการ OPD';
        }

        $sources = [
            $report['filter_options']['departments'] ?? [],
            $report['departments'] ?? [],
        ];

        foreach ($sources as $list) {
            if (!is_array($list)) {
                continue;
            }
            foreach ($list as $item) {
                if (is_array($item) && (string) ($item['depcode'] ?? '') === $depcode) {
                    $name = trim((string) ($item['department'] ?? ''));
                    if ($name !== '') {
                        return "{$depcode} - {$name}";
                    }
                }
            }
        }

        return "รหัส {$depcode}";
    }

    /**
     * @param array<string, mixed> $report
     * @param list<string> $metadata
     * @return array<string, mixed>
     */
    private function buildOverviewSheetData(array $report, array $metadata): array
    {
        $summary = is_array($report['summary'] ?? null) ? $report['summary'] : [];
        $stages = is_array($report['stages'] ?? null) ? $report['stages'] : [];
        $labDetail = is_array($report['lab_detail'] ?? null) ? $report['lab_detail'] : [];
        $dataQuality = is_array($report['data_quality'] ?? null) ? $report['data_quality'] : [];
        $cohortMatrix = is_array($report['cohort_matrix'] ?? null) ? $report['cohort_matrix'] : [];
        $timePeriods = is_array($report['time_periods'] ?? null) ? $report['time_periods'] : [];
        $reconciliation = is_array($summary['reconciliation'] ?? null) ? $summary['reconciliation'] : [];

        $visitCount = (int) ($summary['visit_count'] ?? 0);
        $hasVisits = $visitCount > 0;

        $topBottleneck = is_array($summary['top_bottleneck'] ?? null) ? $summary['top_bottleneck'] : null;
        $bottleneckValue = '—';
        $bottleneckNote = '—';
        $bottleneckSeverity = null;
        if ($topBottleneck !== null) {
            $bnLabel = trim((string) ($topBottleneck['label'] ?? ''));
            $cnt = (int) ($topBottleneck['count'] ?? 0);
            if ($bnLabel !== '' && $bnLabel !== '-' && $bnLabel !== '—' && $cnt > 0) {
                $bottleneckValue = $bnLabel;
                $avgMin = $this->numericOrNull($topBottleneck['avg_min'] ?? null);
                $parts = [];
                if ($avgMin !== null) {
                    $parts[] = 'เฉลี่ย '.number_format($avgMin, 2).' นาที';
                }
                $parts[] = number_format($cnt).' ราย';
                $bottleneckNote = implode(' | ', $parts);
                $bottleneckSeverity = $this->normalizeSeverity($topBottleneck['severity'] ?? null);
            }
        }

        $peakSlot = is_array($summary['peak_slot'] ?? null) ? $summary['peak_slot'] : null;
        $peakValue = '—';
        $peakNote = '—';
        if ($peakSlot !== null) {
            $slotLabel = trim((string) ($peakSlot['label'] ?? ($peakSlot['slot'] ?? '')));
            $peakCount = (int) ($peakSlot['count'] ?? 0);
            if ($slotLabel !== '' && $slotLabel !== '-' && $slotLabel !== '—' && $peakCount > 0) {
                $peakValue = $slotLabel;
                $peakWait = $this->numericOrNull($peakSlot['avg_wait_min'] ?? null);
                $parts = [number_format($peakCount).' ราย'];
                if ($peakWait !== null) {
                    $parts[] = 'รอเฉลี่ย '.number_format($peakWait, 2).' นาที';
                }
                $peakNote = implode(' | ', $parts);
            }
        }

        $excludedSegments = (int) ($summary['excluded_outlier_segments'] ?? 0);
        $excludedVisits = (int) ($summary['excluded_outlier_visits'] ?? 0);

        $dqFullPct = $this->numericOrNull($dataQuality['full_completeness_pct'] ?? null);
        $dqPasses = (bool) ($dataQuality['passes_80_pct'] ?? false);
        $dqStatus = (string) ($dataQuality['status_label'] ?? '');

        $kpis = [
            ['label' => 'จำนวน Visit ทั้งหมด (หลังคัดกรอง)', 'value' => $visitCount, 'unit' => 'Visit', 'format' => '#,##0', 'note' => isset($summary['valid_timed_visits']) ? ('วิเคราะห์เวลาได้ ' . number_format((int) $summary['valid_timed_visits']) . ' Visit (' . number_format((float) ($summary['timed_coverage_pct'] ?? 0), 1) . '%)') : '', 'severity' => null],
            ['label' => 'จำนวนผู้ป่วยไม่ซ้ำ', 'value' => (int) ($summary['patient_count'] ?? 0), 'unit' => 'คน', 'format' => '#,##0', 'note' => '', 'severity' => null],
            ['label' => 'จำนวนแผนก/จุดบริการที่มีข้อมูล', 'value' => (int) ($summary['department_count'] ?? 0), 'unit' => 'แผนก', 'format' => '#,##0', 'note' => '', 'severity' => null],
            ['label' => 'จำนวน Visit ที่มีรายการแลป', 'value' => (int) ($summary['lab_visit_count'] ?? 0), 'unit' => 'Visit', 'format' => '#,##0', 'note' => '', 'severity' => null],
            ['label' => 'เวลารวมทั้งระบบเฉลี่ย (Mean)', 'value' => $hasVisits ? $this->numericOrNull($summary['avg_total_min'] ?? null) : null, 'unit' => 'นาที', 'format' => '0.00', 'note' => '', 'severity' => null],
            ['label' => 'เวลารวมทั้งระบบมัธยฐาน (Median)', 'value' => $hasVisits ? $this->numericOrNull($summary['median_total_min'] ?? null) : null, 'unit' => 'นาที', 'format' => '0.00', 'note' => '', 'severity' => null],
            ['label' => 'เวลารวมทั้งระบบ P90', 'value' => $hasVisits ? $this->numericOrNull($summary['p90_total_min'] ?? null) : null, 'unit' => 'นาที', 'format' => '0.00', 'note' => '', 'severity' => null],
            ['label' => 'เวลารวมทั้งระบบต่ำสุด (Min)', 'value' => $hasVisits ? $this->numericOrNull($summary['min_total_min'] ?? null) : null, 'unit' => 'นาที', 'format' => '0.00', 'note' => '', 'severity' => null],
            ['label' => 'เวลารวมทั้งระบบสูงสุด (Max)', 'value' => $hasVisits ? $this->numericOrNull($summary['max_total_min'] ?? null) : null, 'unit' => 'นาที', 'format' => '0.00', 'note' => '', 'severity' => null],
            ['label' => 'ระดับดีมาก: ≤ 60 นาที', 'value' => $hasVisits ? $this->numericOrNull($summary['within_60_pct'] ?? null) : null, 'unit' => '', 'format' => '0.00%', 'note' => isset($summary['within_60_count']) ? ((int) $summary['within_60_count'] . ' Visit') : '', 'severity' => null],
            ['label' => 'ระดับดีมาก: 61–90 นาที (รวม ≤90 น.)', 'value' => $hasVisits ? $this->numericOrNull($summary['band_61_90_pct'] ?? null) : null, 'unit' => '', 'format' => '0.00%', 'note' => isset($summary['within_90_pct']) ? ('รวม ≤90 น. = ' . number_format((float) $summary['within_90_pct'], 2) . '%') : '', 'severity' => null],
            ['label' => 'ระดับผ่านเกณฑ์: 91–120 นาที', 'value' => $hasVisits ? $this->numericOrNull($summary['band_91_120_pct'] ?? null) : null, 'unit' => '', 'format' => '0.00%', 'note' => isset($summary['band_91_120_count']) ? ((int) $summary['band_91_120_count'] . ' Visit') : '', 'severity' => null],
            ['label' => 'ผ่านเกณฑ์เป้าหมาย สธ. ≤ 120 นาที', 'value' => $hasVisits ? $this->numericOrNull($summary['within_120_pct'] ?? null) : null, 'unit' => '', 'format' => '0.00%', 'note' => isset($summary['within_120_count']) ? ((int) $summary['within_120_count'] . ' Visit') : '', 'severity' => $hasVisits ? ((($summary['avg_total_min'] ?? 0) <= 120) ? 'ok' : ((($summary['avg_total_min'] ?? 0) <= 150) ? 'warn' : 'critical')) : null],
            ['label' => 'ระดับเฝ้าระวัง: 121–150 นาที', 'value' => $hasVisits ? $this->numericOrNull($summary['band_121_150_pct'] ?? null) : null, 'unit' => '', 'format' => '0.00%', 'note' => isset($summary['band_121_150_count']) ? ((int) $summary['band_121_150_count'] . ' Visit') : '', 'severity' => $hasVisits && ((float) ($summary['band_121_150_pct'] ?? 0) > 0) ? 'warn' : null],
            ['label' => 'ระดับเกินเกณฑ์วิกฤต: > 150 นาที', 'value' => $hasVisits ? $this->numericOrNull($summary['over_150_pct'] ?? null) : null, 'unit' => '', 'format' => '0.00%', 'note' => isset($summary['over_150_count']) ? ((int) $summary['over_150_count'] . ' Visit') : '', 'severity' => $hasVisits && ((float) ($summary['over_150_pct'] ?? 0) > 0) ? 'critical' : null],
            ['label' => 'ความครบถ้วนการลงเวลา (Data Quality เกณฑ์ สธ. ≥ 80%)', 'value' => $hasVisits ? $dqFullPct : null, 'unit' => '', 'format' => '0.00%', 'note' => $dqStatus !== '' ? sprintf('%s | ซักประวัติ %.1f%% · พบแพทย์ %.1f%% · จบบริการ %.1f%%', $dqStatus, (float) ($dataQuality['pct_screen'] ?? 0), (float) ($dataQuality['pct_doctor'] ?? 0), (float) ($dataQuality['pct_exit'] ?? 0)) : '', 'severity' => $hasVisits ? ($dqPasses ? 'ok' : 'warn') : null],
            ['label' => 'คอขวดอันดับ 1', 'value' => $bottleneckValue, 'unit' => '', 'format' => null, 'note' => $bottleneckNote, 'severity' => $bottleneckSeverity],
            ['label' => 'ช่วงเวลาหนาแน่นสูงสุด (Peak Slot)', 'value' => $peakValue, 'unit' => '', 'format' => null, 'note' => $peakNote, 'severity' => null],
            ['label' => 'เคสผิดปกติที่ตัดออก (<1 น. หรือ >8 ชม.)', 'value' => $excludedSegments, 'unit' => 'ช่วง', 'format' => '#,##0', 'note' => "{$excludedVisits} Visit", 'severity' => null],
            ['label' => 'เจาะเลือดประจำปี รพ.สต. ที่ตัดออก (30 เจาะเลือด / spclty 31)', 'value' => (int) ($summary['excluded_annual_blood_visits'] ?? 0), 'unit' => 'Visit', 'format' => '#,##0', 'note' => '', 'severity' => null],
            ['label' => 'จุดบริการ One-Stop ที่ตัดออก (ER/ทันตกรรม/แผนไทย/กายภาพ/ฯลฯ)', 'value' => (int) ($summary['excluded_one_stop_visits'] ?? 0), 'unit' => 'Visit', 'format' => '#,##0', 'note' => '', 'severity' => null],
            ['label' => 'เคสไม่ปกติที่ตัดออก (Admit/ER/ยกเลิก/ไม่รอตรวจ Z532)', 'value' => (int) ($summary['excluded_abnormal_visits'] ?? 0), 'unit' => 'Visit', 'format' => '#,##0', 'note' => '', 'severity' => null],
            ['label' => 'รายการบันทึกย้อนหลังที่ตัดออก (ปิดบิล/จ่ายยาย้อนหลัง/ข้ามวัน)', 'value' => (int) ($reconciliation['excluded_retroactive_events'] ?? ((int) ($summary['excluded_batch_billing_events'] ?? 0) + (int) ($summary['excluded_audit_events'] ?? 0))), 'unit' => 'รายการ', 'format' => '#,##0', 'note' => 'ยังนับ Visit อยู่', 'severity' => null],
            ['label' => 'เคสติดช่วงพักเที่ยง 12:00–13:00 ที่ตัดออก', 'value' => (int) ($summary['excluded_lunch_break_visits'] ?? 0), 'unit' => 'Visit', 'format' => '#,##0', 'note' => '', 'severity' => null],
        ];

        $rawTotalRecon = (int) ($reconciliation['raw_total_visits'] ?? $visitCount);
        $reconColumns = [
            'step' => ['ขั้นตอนการคัดกรองยอด Visit (Visit Reconciliation)', 44, null],
            'count' => ['จำนวน (Visit)', 16, '#,##0'],
            'pct_of_raw' => ['สัดส่วนจากยอดดิบ (%)', 18, '0.00%'],
            'note' => ['หมายเหตุ', 36, null],
        ];
        $pctRaw = static fn (int $n) => $rawTotalRecon > 0 ? round(($n * 100.0) / $rawTotalRecon, 2) : 0.0;
        $reconRows = [
            ['step' => 'ยอด Visit ดิบทั้งหมดจาก ovst (ตามวันที่/กลุ่ม/แผนก)', 'count' => $rawTotalRecon, 'pct_of_raw' => $rawTotalRecon > 0 ? 100.0 : 0.0, 'note' => 'ฐานข้อมูลตั้งต้น 100%'],
            ['step' => 'หัก: จุดบริการ One-Stop Service (ไม่ใช่ OPD หลัก)', 'count' => (int) ($reconciliation['excluded_one_stop'] ?? 0), 'pct_of_raw' => $pctRaw((int) ($reconciliation['excluded_one_stop'] ?? 0)), 'note' => 'ทันตกรรม/แผนไทย/กายภาพ/คลินิกเฉพาะทาง'],
            ['step' => 'หัก: 30 เจาะเลือดประจำปี รพ.สต. (spclty 31)', 'count' => (int) ($reconciliation['excluded_annual_blood'] ?? 0), 'pct_of_raw' => $pctRaw((int) ($reconciliation['excluded_annual_blood'] ?? 0)), 'note' => 'ไม่ผ่านขั้นตอนตรวจปกติ'],
            ['step' => 'หัก: Admit / ER / ยกเลิก Visit / ไม่รอตรวจ (Z532)', 'count' => (int) ($reconciliation['excluded_abnormal_total'] ?? 0), 'pct_of_raw' => $pctRaw((int) ($reconciliation['excluded_abnormal_total'] ?? 0)), 'note' => sprintf('Admit %d | ER %d | ยกเลิก %d | Z532 %d', (int) ($reconciliation['excluded_admit'] ?? 0), (int) ($reconciliation['excluded_er'] ?? 0), (int) ($reconciliation['excluded_cancelled'] ?? 0), (int) ($reconciliation['excluded_left_without_seen'] ?? 0))],
            ['step' => 'หัก: เคสติดช่วงพักเที่ยง 12:00–13:00 น.', 'count' => (int) ($reconciliation['excluded_lunch_break'] ?? 0), 'pct_of_raw' => $pctRaw((int) ($reconciliation['excluded_lunch_break'] ?? 0)), 'note' => 'เปิด Visit หรือรอคอยคาบเกี่ยวพักเที่ยง'],
            ['step' => 'หัก: เวลา < 1 น. หรือ > 8 ชม. (480 น.) / ไม่มีเวลาลงจุด', 'count' => (int) ($reconciliation['excluded_short_or_outlier_visits'] ?? 0), 'pct_of_raw' => $pctRaw((int) ($reconciliation['excluded_short_or_outlier_visits'] ?? 0)), 'note' => 'เกณฑ์ความถูกต้อง สธ. 2570 (1–480 นาที)'],
            ['step' => 'ยอด Visit ที่ใช้คำนวณ KPI จริง (Analyzed Visits)', 'count' => (int) ($reconciliation['analyzed_visits'] ?? ($summary['valid_timed_visits'] ?? 0)), 'pct_of_raw' => $pctRaw((int) ($reconciliation['analyzed_visits'] ?? ($summary['valid_timed_visits'] ?? 0))), 'note' => 'ตัดบันทึกย้อนหลังออก ' . number_format((int) ($reconciliation['excluded_retroactive_events'] ?? 0)) . ' รายการ (ยังนับ Visit อยู่)'],
        ];

        $cohortColumns = [
            'label' => ['กลุ่มผู้ป่วย (4 กลุ่มมาตรฐาน สธ.)', 32, null],
            'visit_count' => ['Visit ทั้งหมด', 14, '#,##0'],
            'valid_visits' => ['วิเคราะห์ได้', 14, '#,##0'],
            'pass_120_pct' => ['ผ่าน ≤120 น. (%)', 16, '0.00%'],
            'avg_total_min' => ['เฉลี่ยรวม (น.)', 14, '0.00'],
            'median_total_min' => ['มัธยฐาน (น.)', 14, '0.00'],
            'avg_wait_screen_min' => ['รอซักประวัติ (น.)', 15, '0.00'],
            'avg_wait_doctor_min' => ['รอพบแพทย์ (น.)', 15, '0.00'],
            'avg_pharmacy_min' => ['ห้องยา (น.)', 13, '0.00'],
            'main_bottleneck' => ['คอขวดหลัก', 18, null],
        ];
        $cohortRows = [];
        foreach ($cohortMatrix as $cg) {
            if (!is_array($cg)) {
                continue;
            }
            $cohortRows[] = [
                'label' => (string) ($cg['label'] ?? '—'),
                'visit_count' => (int) ($cg['visit_count'] ?? 0),
                'valid_visits' => (int) ($cg['valid_visits'] ?? 0),
                'pass_120_pct' => $this->numericOrNull($cg['pass_120_pct'] ?? null),
                'avg_total_min' => $this->numericOrNull($cg['avg_total_min'] ?? null),
                'median_total_min' => $this->numericOrNull($cg['median_total_min'] ?? null),
                'avg_wait_screen_min' => $this->numericOrNull($cg['avg_wait_screen_min'] ?? null),
                'avg_wait_doctor_min' => $this->numericOrNull($cg['avg_wait_doctor_min'] ?? null),
                'avg_pharmacy_min' => $this->numericOrNull($cg['avg_pharmacy_min'] ?? null),
                'main_bottleneck' => (string) ($cg['main_bottleneck'] ?? '—'),
            ];
        }

        $periodColumns = [
            'label' => ['ช่วงเวลาบริการ (5 ช่วงมาตรฐาน)', 34, null],
            'visit_count' => ['Visit ทั้งหมด', 15, '#,##0'],
            'valid_visits' => ['วิเคราะห์ได้', 15, '#,##0'],
            'pass_120_pct' => ['ผ่าน ≤120 น. (%)', 16, '0.00%'],
            'avg_total_min' => ['เฉลี่ยรวม (น.)', 15, '0.00'],
            'median_total_min' => ['มัธยฐาน (น.)', 15, '0.00'],
        ];
        $periodRows = [];
        foreach ($timePeriods as $tp) {
            if (!is_array($tp)) {
                continue;
            }
            $periodRows[] = [
                'label' => (string) ($tp['label'] ?? '—'),
                'visit_count' => (int) ($tp['visit_count'] ?? 0),
                'valid_visits' => (int) ($tp['valid_visits'] ?? 0),
                'pass_120_pct' => $this->numericOrNull($tp['pass_120_pct'] ?? null),
                'avg_total_min' => $this->numericOrNull($tp['avg_total_min'] ?? null),
                'median_total_min' => $this->numericOrNull($tp['median_total_min'] ?? null),
            ];
        }

        $stageColumns = [
            'label' => ['ขั้นตอน', 38, null],
            'category_label' => ['ประเภท', 17, null],
            'visit_count' => ['จำนวน Visit', 14, '#,##0'],
            'avg_min' => ['ค่าเฉลี่ย (น.)', 15, '0.00'],
            'median_min' => ['มัธยฐาน (น.)', 15, '0.00'],
            'p90_min' => ['P90 (น.)', 13, '0.00'],
            'min_min' => ['ต่ำสุด (น.)', 13, '0.00'],
            'max_min' => ['สูงสุด (น.)', 13, '0.00'],
            'severity' => ['สถานะคอขวด', 15, 'severity'],
        ];

        $stageRows = [];
        foreach ($stages as $stage) {
            if (!is_array($stage)) {
                continue;
            }
            $count = (int) ($stage['visit_count'] ?? 0);
            $stageRows[] = [
                'key' => (string) ($stage['key'] ?? ''),
                'label' => (string) ($stage['label'] ?? ($stage['key'] ?? '—')),
                'category_label' => $this->stageCategoryLabel((string) ($stage['category'] ?? '')),
                'visit_count' => $count,
                'avg_min' => $count > 0 ? $this->numericOrNull($stage['avg_min'] ?? null) : null,
                'median_min' => $count > 0 ? $this->numericOrNull($stage['median_min'] ?? null) : null,
                'p90_min' => $count > 0 ? $this->numericOrNull($stage['p90_min'] ?? null) : null,
                'min_min' => $count > 0 ? $this->numericOrNull($stage['min_min'] ?? null) : null,
                'max_min' => $count > 0 ? $this->numericOrNull($stage['max_min'] ?? null) : null,
                'severity' => $count > 0 ? $this->normalizeSeverity($stage['severity'] ?? null) : null,
            ];
        }

        $labColumns = [
            'phase' => ['ช่วงระยะเวลาห้องแลป (3 ระยะ)', 38, null],
            'count' => ['จำนวนรายการ/Visit', 18, '#,##0'],
            'avg_min' => ['ค่าเฉลี่ย (น.)', 15, '0.00'],
            'median_min' => ['มัธยฐาน (น.)', 15, '0.00'],
            'p90_min' => ['P90 (น.)', 13, '0.00'],
            'severity' => ['สถานะคอขวด', 15, 'severity'],
        ];

        $labPhases = [
            'wait_receive' => '1. รอรับสิ่งส่งตรวจ (Order → Receive)',
            'process_report' => '2. วิเคราะห์และรายงานผล (Receive → Report)',
            'total_turnaround' => '3. เวลารวมห้องแลปทั้งหมด (Order → Report)',
        ];

        $labRows = [];
        foreach ($labPhases as $key => $phaseLabel) {
            $phase = is_array($labDetail[$key] ?? null) ? $labDetail[$key] : [];
            $cnt = (int) ($phase['count'] ?? 0);
            $labRows[] = [
                'key' => $key,
                'phase' => $phaseLabel,
                'count' => $cnt,
                'avg_min' => $cnt > 0 ? $this->numericOrNull($phase['avg_min'] ?? null) : null,
                'median_min' => $cnt > 0 ? $this->numericOrNull($phase['median_min'] ?? null) : null,
                'p90_min' => $cnt > 0 ? $this->numericOrNull($phase['p90_min'] ?? null) : null,
                'severity' => $cnt > 0 ? $this->normalizeSeverity($phase['severity'] ?? null) : null,
            ];
        }

        return [
            'title' => self::SHEET_OVERVIEW,
            'report_title' => 'ของขวัญปีใหม่ 2570 ระยะเวลารอคอยไม่เกิน 2 ชั่วโมง ตามนโยบาย สธ. (ภาพรวมและขั้นตอน)',
            'metadata' => $metadata,
            'kpis' => $kpis,
            'reconciliation' => [
                'columns' => $reconColumns,
                'rows' => $reconRows,
            ],
            'cohort_matrix' => [
                'columns' => $cohortColumns,
                'rows' => $cohortRows,
            ],
            'time_periods' => [
                'columns' => $periodColumns,
                'rows' => $periodRows,
            ],
            'stages' => [
                'columns' => $stageColumns,
                'rows' => $stageRows,
            ],
            'lab_summary' => [
                'visit_count' => (int) ($labDetail['visit_count'] ?? 0),
                'order_count' => (int) ($labDetail['order_count'] ?? 0),
                'columns' => $labColumns,
                'rows' => $labRows,
            ],
        ];
    }

    /**
     * @param array<string, mixed> $report
     * @param list<string> $metadata
     * @return array<string, mixed>
     */
    private function buildDepartmentsSheetData(array $report, array $metadata): array
    {
        $departments = is_array($report['departments'] ?? null) ? $report['departments'] : [];

        $columns = [
            'depcode' => ['รหัส', 10, null],
            'department' => ['ชื่อแผนก', 32, null],
            'group_label' => ['กลุ่มบริการ', 22, null],
            'visit_count' => ['จำนวน Visit', 13, '#,##0'],
            'avg_wait_in_min' => ['รอเข้าจุด เฉลี่ย (น.)', 15, '0.00'],
            'median_wait_in_min' => ['รอเข้าจุด Med (น.)', 15, '0.00'],
            'p90_wait_in_min' => ['รอเข้าจุด P90 (น.)', 15, '0.00'],
            'avg_service_min' => ['ให้บริการ เฉลี่ย (น.)', 15, '0.00'],
            'median_service_min' => ['ให้บริการ Med (น.)', 15, '0.00'],
            'p90_service_min' => ['ให้บริการ P90 (น.)', 15, '0.00'],
            'avg_total_visit_min' => ['เวลารวม Visit เฉลี่ย (น.)', 17, '0.00'],
            'median_total_visit_min' => ['เวลารวม Visit Med (น.)', 17, '0.00'],
            'p90_total_visit_min' => ['เวลารวม Visit P90 (น.)', 17, '0.00'],
            'within_120_pct' => ['ผ่านเป้า ≤120 น. (%)', 16, '0.00%'],
            'peak_slot_display' => ['ช่วงพีค', 18, null],
            'severity' => ['สถานะ', 14, 'severity'],
        ];

        $rows = [];
        foreach ($departments as $dept) {
            if (!is_array($dept)) {
                continue;
            }
            $groupLabel = trim((string) ($dept['group_label'] ?? ''));
            if ($groupLabel === '') {
                $groupLabel = $this->departmentGroupLabel((string) ($dept['group'] ?? ''));
            }
            $peakSlot = trim((string) ($dept['peak_slot'] ?? ''));
            $peakCount = (int) ($dept['peak_count'] ?? 0);
            $peakDisplay = ($peakSlot !== '' && $peakSlot !== '-' && $peakSlot !== '—')
                ? ($peakCount > 0 ? "{$peakSlot} ({$peakCount})" : $peakSlot)
                : '—';

            $rows[] = [
                'depcode' => (string) ($dept['depcode'] ?? '—'),
                'department' => (string) ($dept['department'] ?? 'ไม่ระบุแผนก'),
                'group_label' => $groupLabel,
                'visit_count' => (int) ($dept['visit_count'] ?? 0),
                'avg_wait_in_min' => $this->numericOrNull($dept['avg_wait_in_min'] ?? null),
                'median_wait_in_min' => $this->numericOrNull($dept['median_wait_in_min'] ?? null),
                'p90_wait_in_min' => $this->numericOrNull($dept['p90_wait_in_min'] ?? null),
                'avg_service_min' => $this->numericOrNull($dept['avg_service_min'] ?? null),
                'median_service_min' => $this->numericOrNull($dept['median_service_min'] ?? null),
                'p90_service_min' => $this->numericOrNull($dept['p90_service_min'] ?? null),
                'avg_total_visit_min' => $this->numericOrNull($dept['avg_total_visit_min'] ?? null),
                'median_total_visit_min' => $this->numericOrNull($dept['median_total_visit_min'] ?? null),
                'p90_total_visit_min' => $this->numericOrNull($dept['p90_total_visit_min'] ?? null),
                'within_120_pct' => $this->numericOrNull($dept['within_120_pct'] ?? null),
                'peak_slot_display' => $peakDisplay,
                'severity' => $this->normalizeSeverity($dept['severity'] ?? null),
            ];
        }

        return [
            'title' => self::SHEET_DEPARTMENTS,
            'report_title' => 'สรุประยะเวลารอคอยรายจุดบริการผู้ป่วยนอก (OPD)',
            'metadata' => $metadata,
            'columns' => $columns,
            'rows' => $rows,
        ];
    }

    /**
     * @param array<string, mixed> $report
     * @param list<string> $metadata
     * @return array<string, mixed>
     */
    private function buildMindMapSheetData(array $report, array $metadata): array
    {
        $mindmap = is_array($report['mindmap'] ?? null) ? $report['mindmap'] : [];
        $nodes = is_array($mindmap['nodes'] ?? null) ? $mindmap['nodes'] : [];
        $edges = is_array($mindmap['edges'] ?? null) ? $mindmap['edges'] : [];

        $nodeLabels = [];
        foreach ($nodes as $node) {
            if (!is_array($node)) {
                continue;
            }
            $id = (string) ($node['id'] ?? '');
            if ($id !== '') {
                $label = trim((string) ($node['label'] ?? ''));
                $nodeLabels[$id] = $label !== '' ? $label : $id;
            }
        }

        $columns = [
            'from_label' => ['จากจุด', 28, null],
            'to_label' => ['ไปจุด', 28, null],
            'label' => ['คำอธิบาย', 34, null],
            'transition_count' => ['จำนวนผู้ป่วย', 15, '#,##0'],
            'share_pct' => ['สัดส่วน (%)', 14, '0.00%'],
            'avg_wait_min' => ['เวลารอเฉลี่ย (น.)', 16, '0.00'],
            'median_wait_min' => ['เวลารอ Med (น.)', 16, '0.00'],
            'p90_wait_min' => ['เวลารอ P90 (น.)', 16, '0.00'],
            'severity' => ['สถานะคอขวด', 15, 'severity'],
        ];

        $rows = [];
        foreach ($edges as $edge) {
            if (!is_array($edge)) {
                continue;
            }
            $fromId = (string) ($edge['from'] ?? '');
            $toId = (string) ($edge['to'] ?? '');
            $fromLabel = $nodeLabels[$fromId] ?? ($fromId !== '' ? $fromId : '—');
            $toLabel = $nodeLabels[$toId] ?? ($toId !== '' ? $toId : '—');
            $description = trim((string) ($edge['label'] ?? ''));
            if ($description === '') {
                $description = "{$fromLabel} → {$toLabel}";
            }

            $rows[] = [
                'from_id' => $fromId,
                'to_id' => $toId,
                'from_label' => $fromLabel,
                'to_label' => $toLabel,
                'label' => $description,
                'transition_count' => (int) ($edge['transition_count'] ?? 0),
                'share_pct' => $this->numericOrNull($edge['share_pct'] ?? null),
                'avg_wait_min' => $this->numericOrNull($edge['avg_wait_min'] ?? null),
                'median_wait_min' => $this->numericOrNull($edge['median_wait_min'] ?? null),
                'p90_wait_min' => $this->numericOrNull($edge['p90_wait_min'] ?? null),
                'severity' => $this->normalizeSeverity($edge['severity'] ?? null),
            ];
        }

        return [
            'title' => self::SHEET_MINDMAP,
            'report_title' => 'เส้นทางรอยต่อและเวลารอระหว่างจุดบริการ (Mind Map)',
            'metadata' => $metadata,
            'columns' => $columns,
            'rows' => $rows,
        ];
    }

    /**
     * @param array<string, mixed> $report
     * @param list<string> $metadata
     * @return array<string, mixed>
     */
    private function buildDensitySheetData(array $report, array $metadata): array
    {
        $density = is_array($report['density'] ?? null) ? $report['density'] : [];
        $bucketMinutes = (int) ($density['bucket_minutes'] ?? ($report['filters']['bucket_minutes'] ?? 60));
        if ($bucketMinutes <= 0) {
            $bucketMinutes = 60;
        }

        $slots = [];
        foreach ((is_array($density['slots'] ?? null) ? $density['slots'] : []) as $slot) {
            $slotStr = trim((string) $slot);
            if ($slotStr !== '') {
                $slots[] = $slotStr;
            }
        }

        $hospitalWaveRaw = is_array($density['hospital_wave'] ?? null) ? $density['hospital_wave'] : [];
        $waveBySlot = [];
        foreach ($hospitalWaveRaw as $key => $entry) {
            if (!is_array($entry)) {
                continue;
            }
            $slotKey = trim((string) ($entry['slot'] ?? (is_string($key) ? $key : '')));
            if ($slotKey !== '') {
                $waveBySlot[$slotKey] = $entry;
                if (!in_array($slotKey, $slots, true)) {
                    $slots[] = $slotKey;
                }
            }
        }

        $deptRows = is_array($density['rows'] ?? null) ? $density['rows'] : [];

        $countColumns = [
            'depcode' => ['รหัส', 10, null],
            'department' => ['แผนก / จุดบริการ', 32, null],
            'total' => ['รวมทั้งหมด', 13, '#,##0'],
            'peak_slot' => ['ช่วงพีค', 15, null],
        ];
        $waitColumns = [
            'depcode' => ['รหัส', 10, null],
            'department' => ['แผนก / จุดบริการ', 32, null],
            'overall_avg_wait' => ['เฉลี่ยรวม (น.)', 14, '0.00'],
            'peak_slot' => ['ช่วงพีค', 15, null],
        ];

        foreach ($slots as $slot) {
            $slotColKey = 'slot_'.$slot;
            $countColumns[$slotColKey] = [$slot, 11, '#,##0'];
            $waitColumns[$slotColKey] = [$slot, 11, '0.00'];
        }

        // First data row: ภาพรวมโรงพยาบาล (hospital_wave)
        $waveTotal = 0;
        $wavePeakSlot = '—';
        $wavePeakCount = -1;
        $waveWaitWeightedSum = 0.0;
        $waveWaitWeight = 0;
        $waveWaitSimpleSum = 0.0;
        $waveWaitSimpleCount = 0;

        $waveCountRow = [
            'is_hospital_wave' => true,
            'depcode' => 'ALL',
            'department' => 'ภาพรวมโรงพยาบาล (Hospital Wave)',
            'total' => 0,
            'peak_slot' => '—',
        ];
        $waveWaitRow = [
            'is_hospital_wave' => true,
            'depcode' => 'ALL',
            'department' => 'ภาพรวมโรงพยาบาล (Hospital Wave)',
            'overall_avg_wait' => null,
            'peak_slot' => '—',
        ];

        foreach ($slots as $slot) {
            $slotColKey = 'slot_'.$slot;
            $entry = $waveBySlot[$slot] ?? null;
            $countVal = 0;
            $waitVal = null;
            if (is_array($entry)) {
                $countVal = isset($entry['visit_count'])
                    ? (int) $entry['visit_count']
                    : (int) ($entry['event_count'] ?? 0);
                $waitVal = $this->numericOrNull($entry['avg_wait_min'] ?? null);
            }

            $waveCountRow[$slotColKey] = $countVal;
            $waveWaitRow[$slotColKey] = $waitVal;

            $waveTotal += $countVal;
            if ($countVal > $wavePeakCount && $countVal > 0) {
                $wavePeakCount = $countVal;
                $wavePeakSlot = $slot;
            }
            if ($waitVal !== null) {
                $waveWaitSimpleSum += $waitVal;
                $waveWaitSimpleCount++;
                if ($countVal > 0) {
                    $waveWaitWeightedSum += $waitVal * $countVal;
                    $waveWaitWeight += $countVal;
                }
            }
        }

        $waveCountRow['total'] = $waveTotal;
        $waveCountRow['peak_slot'] = $wavePeakSlot;
        $waveWaitRow['peak_slot'] = $wavePeakSlot;
        if ($waveWaitWeight > 0) {
            $waveWaitRow['overall_avg_wait'] = round($waveWaitWeightedSum / $waveWaitWeight, 2);
        } elseif ($waveWaitSimpleCount > 0) {
            $waveWaitRow['overall_avg_wait'] = round($waveWaitSimpleSum / $waveWaitSimpleCount, 2);
        }

        $countRows = [$waveCountRow];
        $waitRows = [$waveWaitRow];

        foreach ($deptRows as $row) {
            if (!is_array($row)) {
                continue;
            }
            $cells = is_array($row['cells'] ?? null) ? $row['cells'] : [];
            $depcode = (string) ($row['depcode'] ?? '—');
            $department = (string) ($row['department'] ?? 'ไม่ระบุแผนก');
            $peakSlot = trim((string) ($row['peak_slot'] ?? ''));
            $peakSlotDisplay = ($peakSlot !== '' && $peakSlot !== '-' && $peakSlot !== '—') ? $peakSlot : '—';

            $cRow = [
                'is_hospital_wave' => false,
                'depcode' => $depcode,
                'department' => $department,
                'total' => 0,
                'peak_slot' => $peakSlotDisplay,
            ];
            $wRow = [
                'is_hospital_wave' => false,
                'depcode' => $depcode,
                'department' => $department,
                'overall_avg_wait' => null,
                'peak_slot' => $peakSlotDisplay,
            ];

            $rowSum = 0;
            $weightedSum = 0.0;
            $weightTotal = 0;
            $simpleSum = 0.0;
            $simpleCount = 0;

            foreach ($slots as $slot) {
                $slotColKey = 'slot_'.$slot;
                $cell = is_array($cells[$slot] ?? null) ? $cells[$slot] : null;
                $cnt = $cell !== null ? (int) ($cell['count'] ?? 0) : 0;
                $avgWait = $cell !== null ? $this->numericOrNull($cell['avg_wait_min'] ?? null) : null;

                $cRow[$slotColKey] = $cnt;
                $wRow[$slotColKey] = $avgWait;

                $rowSum += $cnt;
                if ($avgWait !== null) {
                    $simpleSum += $avgWait;
                    $simpleCount++;
                    if ($cnt > 0) {
                        $weightedSum += $avgWait * $cnt;
                        $weightTotal += $cnt;
                    }
                }
            }

            $cRow['total'] = isset($row['total_events']) ? (int) $row['total_events'] : $rowSum;
            if ($weightTotal > 0) {
                $wRow['overall_avg_wait'] = round($weightedSum / $weightTotal, 2);
            } elseif ($simpleCount > 0) {
                $wRow['overall_avg_wait'] = round($simpleSum / $simpleCount, 2);
            }

            $countRows[] = $cRow;
            $waitRows[] = $wRow;
        }

        return [
            'title' => self::SHEET_DENSITY,
            'report_title' => "ความหนาแน่นและเวลารอคอยเฉลี่ยรายช่วงเวลา (ราย {$bucketMinutes} นาที)",
            'metadata' => $metadata,
            'bucket_minutes' => $bucketMinutes,
            'slots' => $slots,
            'count_table' => [
                'title' => 'ตารางที่ 1: จำนวนผู้รับบริการ / เหตุการณ์รายช่วงเวลา (ครั้ง)',
                'columns' => $countColumns,
                'rows' => $countRows,
            ],
            'wait_table' => [
                'title' => 'ตารางที่ 2: เวลารอคอยเฉลี่ยรายช่วงเวลา (นาที)',
                'columns' => $waitColumns,
                'rows' => $waitRows,
            ],
        ];
    }

    /**
     * @param array<string, mixed> $data
     */
    private function renderOverviewSheet(Worksheet $sheet, array $data): void
    {
        $stageColumns = $data['stages']['columns'];
        $cohortColumns = $data['cohort_matrix']['columns'] ?? [];
        $maxCols = max(count($stageColumns), count($cohortColumns));
        $lastCol = Coordinate::stringFromColumnIndex($maxCols);
        $row = $this->writeTitle($sheet, $data['report_title'], $data['metadata'], $lastCol) + 1;

        // Apply column widths from the widest table
        $widthSource = count($cohortColumns) >= count($stageColumns) ? $cohortColumns : $stageColumns;
        $colIdx = 0;
        foreach ($widthSource as [$label, $width, $format]) {
            $letter = Coordinate::stringFromColumnIndex(++$colIdx);
            $sheet->getColumnDimension($letter)->setWidth($width);
        }

        // Section 1: Executive KPI Block
        $this->writeSectionBanner($sheet, $row++, 'ส่วนที่ 1: สรุปตัวชี้วัดหลัก (Executive KPI)', $lastCol);
        $sheet->setCellValueExplicit("A{$row}", 'ตัวชี้วัดหลัก', DataType::TYPE_STRING);
        $sheet->setCellValueExplicit("B{$row}", 'ค่า', DataType::TYPE_STRING);
        $sheet->setCellValueExplicit("C{$row}", 'หน่วย', DataType::TYPE_STRING);
        $sheet->mergeCells("D{$row}:{$lastCol}{$row}");
        $sheet->setCellValueExplicit("D{$row}", 'รายละเอียด / สถานะ', DataType::TYPE_STRING);
        $this->styleHeader($sheet, $row++, $lastCol);

        $kpiStartRow = $row;
        foreach ($data['kpis'] as $idx => $kpi) {
            $sheet->setCellValueExplicit("A{$row}", (string) $kpi['label'], DataType::TYPE_STRING);
            $value = $kpi['value'];
            $format = $kpi['format'];
            if ($format !== null && $value !== null) {
                $this->writeNumber($sheet, "B{$row}", $value, $format);
                $sheet->getStyle("B{$row}")->getNumberFormat()->setFormatCode($format);
                $sheet->getStyle("B{$row}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_RIGHT);
            } else {
                $text = ($value === null || $value === '') ? '—' : (string) $value;
                $sheet->setCellValueExplicit("B{$row}", $text, DataType::TYPE_STRING);
            }

            $sheet->setCellValueExplicit("C{$row}", (string) ($kpi['unit'] ?? ''), DataType::TYPE_STRING);
            $sheet->mergeCells("D{$row}:{$lastCol}{$row}");
            $note = (string) ($kpi['note'] ?? '');
            $severity = $kpi['severity'] ?? null;
            if ($severity !== null) {
                $sevInfo = self::SEVERITY_STYLES[$severity] ?? self::DEFAULT_SEVERITY_STYLE;
                $displayNote = $note !== '' ? "{$sevInfo['label']} ({$note})" : $sevInfo['label'];
                $sheet->setCellValueExplicit("D{$row}", $displayNote, DataType::TYPE_STRING);
                $this->styleSeverityRange($sheet, "D{$row}:{$lastCol}{$row}", $severity, false);
            } else {
                $sheet->setCellValueExplicit("D{$row}", $note, DataType::TYPE_STRING);
            }

            if ($idx % 2 === 1) {
                $this->styleZebraRow($sheet, $row, $severity === null ? $lastCol : 'C');
            }
            $row++;
        }
        $this->applyTableBorders($sheet, "A{$kpiStartRow}:{$lastCol}".($row - 1));
        $row++;

        // Section 2: Visit Reconciliation Waterfall
        $recon = $data['reconciliation'] ?? ['columns' => [], 'rows' => []];
        $this->writeSectionBanner($sheet, $row++, 'ส่วนที่ 2: สรุปการคัดกรองยอด Visit (Visit Reconciliation)', $lastCol);
        $row = $this->renderColumnTable($sheet, $row, $recon['columns'], $recon['rows'], false, 'ไม่มีข้อมูลการคัดกรอง');
        $row++;

        // Section 3: Executive 4-Group Cohort Matrix
        $cohort = $data['cohort_matrix'] ?? ['columns' => [], 'rows' => []];
        $this->writeSectionBanner($sheet, $row++, 'ส่วนที่ 3: ตารางสรุปผู้บริหาร 4 กลุ่มผู้ป่วย (Walk-in / ผู้ป่วยนัด × Lab/X-Ray)', $lastCol);
        $row = $this->renderColumnTable($sheet, $row, $cohort['columns'], $cohort['rows'], false, 'ไม่มีข้อมูลกลุ่มผู้ป่วยในช่วงที่เลือก');
        $row++;

        // Section 4: 5 Time-Period Summary
        $periods = $data['time_periods'] ?? ['columns' => [], 'rows' => []];
        $this->writeSectionBanner($sheet, $row++, 'ส่วนที่ 4: สรุป 5 ช่วงเวลาบริการ (MOPH 2570)', $lastCol);
        $row = $this->renderColumnTable($sheet, $row, $periods['columns'], $periods['rows'], false, 'ไม่มีข้อมูลช่วงเวลาในช่วงที่เลือก');
        $row++;

        // Section 5: Full 15-Stage OPD Table
        $this->writeSectionBanner($sheet, $row++, 'ส่วนที่ 5: ระยะเวลารอคอยและให้บริการรายขั้นตอน OPD (15 ขั้นตอน)', $lastCol);
        $row = $this->renderColumnTable($sheet, $row, $stageColumns, $data['stages']['rows'], false, 'ไม่มีข้อมูลขั้นตอนในช่วงที่เลือก');
        $row++;

        // Section 6: Lab 3-Phase Summary
        $labSummary = $data['lab_summary'];
        $labTitle = sprintf(
            'ส่วนที่ 6: สรุประยะเวลาห้องปฏิบัติการ (Lab 3 ระยะ) — %s Visit | %s ใบสั่งแลป',
            number_format((int) $labSummary['visit_count']),
            number_format((int) $labSummary['order_count'])
        );
        $this->writeSectionBanner($sheet, $row++, $labTitle, $lastCol);
        $this->renderColumnTable($sheet, $row, $labSummary['columns'], $labSummary['rows'], false, 'ไม่มีข้อมูลห้องแลปในช่วงที่เลือก');

        $sheet->freezePane('A'.(count($data['metadata']) + 2));
        $this->configurePageSetup($sheet);
    }

    /**
     * @param array<string, mixed> $data
     */
    private function renderTableSheet(Worksheet $sheet, array $data, string $freezeCol): void
    {
        $columns = $data['columns'];
        $rows = $data['rows'];
        $lastCol = Coordinate::stringFromColumnIndex(count($columns));
        $headerRow = $this->writeTitle($sheet, $data['report_title'], $data['metadata'], $lastCol) + 1;

        $colIdx = 0;
        foreach ($columns as [$label, $width, $format]) {
            $letter = Coordinate::stringFromColumnIndex(++$colIdx);
            $sheet->getColumnDimension($letter)->setWidth($width);
        }

        $nextRow = $this->renderColumnTable($sheet, $headerRow, $columns, $rows, true, 'ไม่มีข้อมูลในช่วงที่เลือก');
        $firstDataRow = $headerRow + 1;
        $sheet->freezePane($freezeCol.$firstDataRow);
        if ($rows !== []) {
            $sheet->setAutoFilter("A{$headerRow}:{$lastCol}".($nextRow - 1));
        }
        $this->configurePageSetup($sheet);
    }

    /**
     * @param array<string, mixed> $data
     * @param array<string, mixed> $sla
     */
    private function renderDensitySheet(Worksheet $sheet, array $data, array $sla): void
    {
        $countTable = $data['count_table'];
        $waitTable = $data['wait_table'];
        $columns = $countTable['columns'];
        $lastCol = Coordinate::stringFromColumnIndex(count($columns));

        $row = $this->writeTitle($sheet, $data['report_title'], $data['metadata'], $lastCol) + 1;

        $colIdx = 0;
        foreach ($columns as [$label, $width, $format]) {
            $letter = Coordinate::stringFromColumnIndex(++$colIdx);
            $sheet->getColumnDimension($letter)->setWidth($width);
        }

        // Table 1: Count per slot
        $this->writeSectionBanner($sheet, $row++, $countTable['title'], $lastCol);
        $table1HeaderRow = $row;
        $row = $this->renderDensitySubTable($sheet, $row, $countTable['columns'], $countTable['rows'], false, $sla);
        $row += 1;

        // Table 2: Average wait (min) per slot
        $this->writeSectionBanner($sheet, $row++, $waitTable['title'], $lastCol);
        $this->renderDensitySubTable($sheet, $row, $waitTable['columns'], $waitTable['rows'], true, $sla);

        $sheet->freezePane('C'.($table1HeaderRow + 1));
        $this->configurePageSetup($sheet);
    }

    /**
     * @param array<string, array{0: string, 1: int, 2: ?string}> $columns
     * @param list<array<string, mixed>> $rows
     */
    private function renderColumnTable(
        Worksheet $sheet,
        int $headerRow,
        array $columns,
        array $rows,
        bool $setWidths,
        string $emptyMessage
    ): int {
        $lastCol = Coordinate::stringFromColumnIndex(count($columns));
        $colIdx = 0;
        foreach ($columns as [$label, $width, $format]) {
            $letter = Coordinate::stringFromColumnIndex(++$colIdx);
            if ($setWidths) {
                $sheet->getColumnDimension($letter)->setWidth($width);
            }
            $sheet->setCellValueExplicit($letter.$headerRow, $label, DataType::TYPE_STRING);
        }
        $this->styleHeader($sheet, $headerRow, $lastCol);

        $firstDataRow = $headerRow + 1;
        if ($rows === []) {
            $sheet->mergeCells("A{$firstDataRow}:{$lastCol}{$firstDataRow}");
            $sheet->setCellValueExplicit("A{$firstDataRow}", $emptyMessage, DataType::TYPE_STRING);
            $sheet->getStyle("A{$firstDataRow}:{$lastCol}{$firstDataRow}")->applyFromArray([
                'font' => ['italic' => true, 'color' => ['rgb' => '64748B']],
                'alignment' => ['horizontal' => Alignment::HORIZONTAL_CENTER, 'vertical' => Alignment::VERTICAL_CENTER],
            ]);
            $sheet->getRowDimension($firstDataRow)->setRowHeight(24);
            $this->applyTableBorders($sheet, "A{$firstDataRow}:{$lastCol}{$firstDataRow}");

            return $firstDataRow + 1;
        }

        $lastRow = $headerRow + count($rows);
        foreach ($rows as $offset => $values) {
            $currentRow = $firstDataRow + $offset;
            if ($offset % 2 === 1) {
                $this->styleZebraRow($sheet, $currentRow, $lastCol);
            }
            $colIdx = 0;
            foreach ($columns as $key => [$label, $width, $format]) {
                $letter = Coordinate::stringFromColumnIndex(++$colIdx);
                $cell = $letter.$currentRow;
                $value = $values[$key] ?? null;

                if ($format === 'severity') {
                    $this->writeSeverityCell($sheet, $cell, $this->normalizeSeverity($value));
                    continue;
                }

                if ($value === null || $value === '') {
                    $sheet->setCellValueExplicit($cell, '—', DataType::TYPE_STRING);
                    $sheet->getStyle($cell)->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
                    continue;
                }

                if ($format === null) {
                    $sheet->setCellValueExplicit($cell, (string) $value, DataType::TYPE_STRING);
                } else {
                    $this->writeNumber($sheet, $cell, $value, $format);
                    $sheet->getStyle($cell)->getNumberFormat()->setFormatCode($format);
                    $sheet->getStyle($cell)->getAlignment()->setHorizontal(Alignment::HORIZONTAL_RIGHT);
                }
            }
        }

        $this->applyTableBorders($sheet, "A{$firstDataRow}:{$lastCol}{$lastRow}");

        return $lastRow + 1;
    }

    /**
     * @param array<string, array{0: string, 1: int, 2: ?string}> $columns
     * @param list<array<string, mixed>> $rows
     * @param array<string, mixed> $sla
     */
    private function renderDensitySubTable(
        Worksheet $sheet,
        int $headerRow,
        array $columns,
        array $rows,
        bool $colorWaitCells,
        array $sla
    ): int {
        $lastCol = Coordinate::stringFromColumnIndex(count($columns));
        $colIdx = 0;
        foreach ($columns as [$label, $width, $format]) {
            $letter = Coordinate::stringFromColumnIndex(++$colIdx);
            $sheet->setCellValueExplicit($letter.$headerRow, $label, DataType::TYPE_STRING);
        }
        $this->styleHeader($sheet, $headerRow, $lastCol);

        $waitSla = is_array($sla['wait_between_points'] ?? null) ? $sla['wait_between_points'] : [];
        $okLimit = (float) ($waitSla['ok'] ?? 15);
        $warnLimit = (float) ($waitSla['warn'] ?? 30);

        $firstDataRow = $headerRow + 1;
        $lastRow = $headerRow + count($rows);

        foreach ($rows as $offset => $values) {
            $currentRow = $firstDataRow + $offset;
            $isWave = (bool) ($values['is_hospital_wave'] ?? false);

            if ($isWave) {
                $sheet->getStyle("A{$currentRow}:{$lastCol}{$currentRow}")->applyFromArray([
                    'font' => ['bold' => true, 'color' => ['rgb' => '0F2A5F']],
                    'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => 'EFF6FF']],
                ]);
            } elseif ($offset % 2 === 0) {
                $this->styleZebraRow($sheet, $currentRow, $lastCol);
            }

            $colIdx = 0;
            foreach ($columns as $key => [$label, $width, $format]) {
                $letter = Coordinate::stringFromColumnIndex(++$colIdx);
                $cell = $letter.$currentRow;
                $value = $values[$key] ?? null;

                if ($value === null || $value === '') {
                    $sheet->setCellValueExplicit($cell, '—', DataType::TYPE_STRING);
                    $sheet->getStyle($cell)->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
                    continue;
                }

                if ($format === null) {
                    $sheet->setCellValueExplicit($cell, (string) $value, DataType::TYPE_STRING);
                } else {
                    $this->writeNumber($sheet, $cell, $value, $format);
                    $sheet->getStyle($cell)->getNumberFormat()->setFormatCode($format);
                    $sheet->getStyle($cell)->getAlignment()->setHorizontal(Alignment::HORIZONTAL_RIGHT);

                    if ($colorWaitCells && str_starts_with($key, 'slot_')) {
                        $num = (float) $value;
                        $sev = $num <= $okLimit ? 'ok' : ($num <= $warnLimit ? 'warn' : 'critical');
                        $style = self::SEVERITY_STYLES[$sev];
                        $sheet->getStyle($cell)->applyFromArray([
                            'font' => ['bold' => $isWave, 'color' => ['rgb' => $style['font']]],
                            'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => $style['fill']]],
                        ]);
                    }
                }
            }
        }

        if ($rows !== []) {
            $this->applyTableBorders($sheet, "A{$firstDataRow}:{$lastCol}{$lastRow}");
        }

        return $lastRow + 1;
    }

    /**
     * @param list<string> $metadata
     */
    private function writeTitle(Worksheet $sheet, string $title, array $metadata, string $lastColumn): int
    {
        $lines = [$title, ...$metadata];
        foreach ($lines as $index => $text) {
            $row = $index + 1;
            $sheet->mergeCells("A{$row}:{$lastColumn}{$row}");
            $sheet->setCellValueExplicit("A{$row}", $text, DataType::TYPE_STRING);
        }
        $sheet->getStyle('A1')->getFont()->setBold(true)->setSize(14)->getColor()->setRGB('0F2A5F');
        $sheet->getRowDimension(1)->setRowHeight(26);
        for ($r = 2; $r <= count($lines); $r++) {
            $sheet->getStyle("A{$r}")->getFont()->setSize(9)->getColor()->setRGB('334155');
            $sheet->getRowDimension($r)->setRowHeight(18);
        }

        return count($lines);
    }

    private function writeSectionBanner(Worksheet $sheet, int $row, string $title, string $lastColumn): void
    {
        $sheet->mergeCells("A{$row}:{$lastColumn}{$row}");
        $sheet->setCellValueExplicit("A{$row}", $title, DataType::TYPE_STRING);
        $sheet->getRowDimension($row)->setRowHeight(24);
        $sheet->getStyle("A{$row}:{$lastColumn}{$row}")->applyFromArray([
            'font' => ['bold' => true, 'size' => 11, 'color' => ['rgb' => '0F2A5F']],
            'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => 'DBEAFE']],
            'alignment' => ['vertical' => Alignment::VERTICAL_CENTER],
        ]);
    }

    private function styleHeader(Worksheet $sheet, int $row, string $lastColumn): void
    {
        $sheet->getRowDimension($row)->setRowHeight(30);
        $sheet->getStyle("A{$row}:{$lastColumn}{$row}")->applyFromArray([
            'font' => ['bold' => true, 'color' => ['rgb' => 'FFFFFF']],
            'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => '1E3A8A']],
            'alignment' => [
                'horizontal' => Alignment::HORIZONTAL_CENTER,
                'vertical' => Alignment::VERTICAL_CENTER,
                'wrapText' => true,
            ],
        ]);
    }

    private function styleZebraRow(Worksheet $sheet, int $row, string $lastColumn): void
    {
        $sheet->getStyle("A{$row}:{$lastColumn}{$row}")->applyFromArray([
            'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => 'F8FAFC']],
        ]);
    }

    private function applyTableBorders(Worksheet $sheet, string $range): void
    {
        $sheet->getStyle($range)->applyFromArray([
            'borders' => [
                'allBorders' => [
                    'borderStyle' => Border::BORDER_THIN,
                    'color' => ['rgb' => 'CBD5E1'],
                ],
            ],
            'alignment' => [
                'vertical' => Alignment::VERTICAL_CENTER,
            ],
        ]);
    }

    private function writeSeverityCell(Worksheet $sheet, string $cell, ?string $severity): void
    {
        $style = $severity !== null && isset(self::SEVERITY_STYLES[$severity])
            ? self::SEVERITY_STYLES[$severity]
            : self::DEFAULT_SEVERITY_STYLE;

        $sheet->setCellValueExplicit($cell, $style['label'], DataType::TYPE_STRING);
        $this->styleSeverityRange($sheet, $cell, $severity, true);
    }

    private function styleSeverityRange(Worksheet $sheet, string $range, ?string $severity, bool $center): void
    {
        $style = $severity !== null && isset(self::SEVERITY_STYLES[$severity])
            ? self::SEVERITY_STYLES[$severity]
            : self::DEFAULT_SEVERITY_STYLE;

        $sheet->getStyle($range)->applyFromArray([
            'font' => ['bold' => true, 'color' => ['rgb' => $style['font']]],
            'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => $style['fill']]],
            'alignment' => [
                'horizontal' => $center ? Alignment::HORIZONTAL_CENTER : Alignment::HORIZONTAL_LEFT,
                'vertical' => Alignment::VERTICAL_CENTER,
            ],
        ]);
    }

    private function writeNumber(Worksheet $sheet, string $cell, mixed $value, string $format): void
    {
        $number = str_ends_with($format, '%') ? (float) $value / 100 : (float) $value;
        $sheet->setCellValueExplicit($cell, $number, DataType::TYPE_NUMERIC);
    }

    private function configurePageSetup(Worksheet $sheet): void
    {
        $pageSetup = $sheet->getPageSetup();
        $pageSetup->setOrientation(PageSetup::ORIENTATION_LANDSCAPE);
        $pageSetup->setPaperSize(PageSetup::PAPERSIZE_A4);
        $pageSetup->setFitToPage(true);
        $pageSetup->setFitToWidth(1);
        $pageSetup->setFitToHeight(0);
        $sheet->setShowGridlines(true);
    }

    private function thaiDate(?string $date): string
    {
        if ($date === null || trim($date) === '') {
            return '—';
        }

        try {
            $dt = new DateTimeImmutable($date, new DateTimeZone('Asia/Bangkok'));

            return $dt->format('d/m/').((int) $dt->format('Y') + 543);
        } catch (\Throwable) {
            return $date;
        }
    }

    private function stageCategoryLabel(string $category): string
    {
        return match ($category) {
            'wait' => 'รอระหว่างจุด',
            'service' => 'เวลาให้บริการ',
            'lab' => 'ห้องแลป',
            'one_stop' => 'One-Stop',
            'total' => 'เวลารวม',
            default => $category !== '' ? $category : '—',
        };
    }

    private function departmentGroupLabel(string $group): string
    {
        return match ($group) {
            'main_opd' => 'OPD หลัก',
            'pharmacy' => 'ห้องยา',
            'finance' => 'การเงิน',
            'ancillary' => 'บริการสนับสนุน',
            'one_stop' => 'One-Stop / คลินิกเฉพาะทาง',
            default => $group !== '' ? $group : 'จุดบริการอื่นๆ',
        };
    }

    private function normalizeSeverity(mixed $severity): ?string
    {
        if (!is_string($severity)) {
            return null;
        }
        $normalized = strtolower(trim($severity));

        return isset(self::SEVERITY_STYLES[$normalized]) ? $normalized : null;
    }

    private function numericOrNull(mixed $value): ?float
    {
        if ($value === null || $value === '' || !is_numeric($value)) {
            return null;
        }

        return (float) $value;
    }

    private function stringOrNull(mixed $value): ?string
    {
        if (!is_string($value)) {
            return null;
        }
        $trimmed = trim($value);

        return $trimmed === '' ? null : $trimmed;
    }
}
