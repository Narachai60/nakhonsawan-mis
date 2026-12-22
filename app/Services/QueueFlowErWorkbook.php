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

class QueueFlowErWorkbook
{
    public const SHEET_OVERVIEW = 'ภาพรวมและ20-70-30';
    public const SHEET_ESI = 'สรุประดับESI1-5';
    public const SHEET_FAST_TRACK = 'FastTrackและObserve';
    public const SHEET_DENSITY = 'ความหนาแน่นเวรและชั่วโมง';

    private const SEVERITY_STYLES = [
        'ok' => ['fill' => 'DCFCE7', 'font' => '166534', 'label' => 'ปกติ'],
        'pass' => ['fill' => 'DCFCE7', 'font' => '166534', 'label' => 'ผ่านเกณฑ์'],
        'warn' => ['fill' => 'FEF3C7', 'font' => '92400E', 'label' => 'เฝ้าระวัง'],
        'critical' => ['fill' => 'FEE2E2', 'font' => '991B1B', 'label' => 'คอขวด'],
        'info' => ['fill' => 'DBEAFE', 'font' => '1E40AF', 'label' => 'ข้อมูล'],
        'neutral' => ['fill' => 'F1F5F9', 'font' => '475569', 'label' => '—'],
    ];

    private const DEFAULT_SEVERITY_STYLE = [
        'fill' => 'F1F5F9',
        'font' => '475569',
        'label' => '—',
    ];

    private const ESI_BADGE_STYLES = [
        1 => ['fill' => 'FEE2E2', 'font' => '991B1B'],
        2 => ['fill' => 'FCE7F3', 'font' => '9D174D'],
        3 => ['fill' => 'FEF9C3', 'font' => '854D0E'],
        4 => ['fill' => 'DCFCE7', 'font' => '166534'],
        5 => ['fill' => 'F1F5F9', 'font' => '334155'],
        0 => ['fill' => 'E2E8F0', 'font' => '475569'],
    ];

    /**
     * Build structured data for all 4 Thai ER worksheets.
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
            'esi' => $this->buildEsiSheetData($report, $metadata),
            'fast_track' => $this->buildFastTrackSheetData($report, $metadata),
            'density' => $this->buildDensitySheetData($report, $metadata),
        ];
    }

    /**
     * Write the 4-sheet Thai ER Excel workbook to $path.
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

            $esiSheet = $book->createSheet();
            $esiSheet->setTitle($sheets['esi']['title']);
            $this->renderEsiSheet($esiSheet, $sheets['esi']);

            $fastTrackSheet = $book->createSheet();
            $fastTrackSheet->setTitle($sheets['fast_track']['title']);
            $this->renderFastTrackSheet($fastTrackSheet, $sheets['fast_track']);

            $densitySheet = $book->createSheet();
            $densitySheet->setTitle($sheets['density']['title']);
            $this->renderDensitySheet($densitySheet, $sheets['density']);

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
        $schema = is_array($report['schema'] ?? null) ? $report['schema'] : [];

        $start = $this->thaiDate($this->stringOrNull($filters['start_date'] ?? null));
        $end = $this->thaiDate($this->stringOrNull($filters['end_date'] ?? null));
        $range = ($start !== '—' || $end !== '—') ? "{$start} ถึง {$end}" : 'ไม่ระบุช่วงวันที่';

        $esiScope = match ((string) ($filters['esi_scope'] ?? 'all')) {
            'urgent_1_3' => 'เฉพาะ ESI 1–3 (ฉุกเฉินจริง)',
            'observe' => 'เฉพาะเคสสังเกตอาการ (Observe ≤ 4 ชม.)',
            '1' => 'เฉพาะ ESI 1 วิกฤต (สีแดง)',
            '2' => 'เฉพาะ ESI 2 ฉุกเฉินเร่งด่วน (สีชมพู/ส้ม)',
            '3' => 'เฉพาะ ESI 3 เร่งด่วน (สีเหลือง)',
            '4' => 'เฉพาะ ESI 4 ไม่รุนแรง (สีเขียว)',
            '5' => 'เฉพาะ ESI 5 ไม่ฉุกเฉิน (สีขาว)',
            default => 'ทั้งหมด (ESI 1–5 + ไม่ระบุ)',
        };

        $shiftLabel = match ((string) ($filters['shift'] ?? 'all')) {
            'morning' => 'เวรเช้า (08:00–16:00)',
            'afternoon' => 'เวรบ่าย (16:00–00:00)',
            'night' => 'เวรดึก (00:00–08:00)',
            default => 'ทุกเวร (ตลอด 24 ชม.)',
        };

        $dispositionLabel = match ((string) ($filters['disposition'] ?? 'all')) {
            'home' => 'กลับบ้าน',
            'admit' => 'Admit (รับไว้รักษา)',
            'refer' => 'Refer (ส่งต่อ)',
            'other' => 'อื่นๆ',
            default => 'ทุกสถานะจำหน่าย',
        };

        $useFallback = array_key_exists('use_fallback', $filters)
            ? (bool) $filters['use_fallback']
            : true;
        $fallbackText = $useFallback
            ? 'เปิดใช้เวลาสำรอง ovst_service_time (OPD-ER) เฉพาะช่อง er_regist ที่ว่าง'
            : 'ปิดเวลาสำรอง (ใช้เฉพาะเวลาบันทึกจริงจาก er_regist)';

        $optSchema = is_array($schema['available_optional_fields'] ?? null)
            ? $schema['available_optional_fields']
            : $schema;
        $schemaParts = [];
        if (array_key_exists('triage_datetime', $optSchema)) {
            $schemaParts[] = 'Triage: '.($optSchema['triage_datetime'] ? 'พร้อม' : 'ไม่มีคอลัมน์');
        }
        if (array_key_exists('disposition_decision_datetime', $optSchema)) {
            $schemaParts[] = 'Decision: '.($optSchema['disposition_decision_datetime'] ? 'พร้อม' : 'fallback finish_time');
        }
        if (array_key_exists('ovst_service_time_fallback', $optSchema)) {
            $schemaParts[] = 'ovst_service_time: '.($optSchema['ovst_service_time_fallback'] ? 'พร้อม' : 'ไม่พบตาราง');
        }
        $schemaSummary = $schemaParts !== [] ? implode(' · ', $schemaParts) : 'ตรวจสอบโครงสร้างอัตโนมัติ (HOSxP XE v4)';

        $updatedAt = $this->stringOrNull($report['updated_at'] ?? ($filters['updated_at'] ?? null));
        $updatedLine = $updatedAt !== null ? "อัปเดตข้อมูล {$updatedAt} น." : 'อัปเดตข้อมูล —';

        return [
            $this->sanitizeText("ขอบเขตข้อมูล: ห้องฉุกเฉิน ER อุ่นใจ ปีใหม่ 2570 (≤ 2 ชั่วโมง) | ช่วงวันที่ {$range}"),
            $this->sanitizeText("ระดับ ESI: {$esiScope} | เวร: {$shiftLabel} | สถานะจำหน่าย: {$dispositionLabel}"),
            $this->sanitizeText("โหมดเวลาสำรอง: {$fallbackText} | โครงสร้าง: {$schemaSummary} | {$updatedLine}"),
        ];
    }

    /**
     * @param array<string, mixed> $report
     * @param list<string> $metadata
     * @return array<string, mixed>
     */
    private function buildOverviewSheetData(array $report, array $metadata): array
    {
        $kpi = is_array($report['kpi'] ?? null) ? $report['kpi'] : [];
        $criteria = is_array($report['criteria'] ?? null) ? $report['criteria'] : [];
        $goal = is_array($report['goal_20_70_30'] ?? null) ? $report['goal_20_70_30'] : [];
        $sources = is_array($report['sources'] ?? null) ? $report['sources'] : [];

        $formula = is_array($criteria['formula_20_70_30'] ?? null) ? $criteria['formula_20_70_30'] : [];
        $targetTriage = (int) ($criteria['triage_target_minutes'] ?? 4);
        $targetDoctor = (int) ($formula['door_to_doctor'] ?? 20);
        $targetTreatment = (int) ($formula['treatment'] ?? 70);
        $targetDisposition = (int) ($formula['disposition'] ?? 30);
        $targetLos = (int) ($formula['total_los'] ?? 120);
        $targetObserve = (int) ($criteria['observe_target_minutes'] ?? 240);

        $totalVisits = (int) ($kpi['total_visits'] ?? ($kpi['visit_count'] ?? 0));
        $uniquePatients = (int) ($kpi['unique_patients'] ?? ($kpi['patient_count'] ?? 0));
        $hasVisits = $totalVisits > 0;

        $triage = is_array($kpi['triage_4m'] ?? null) ? $kpi['triage_4m'] : [];
        $doctor = is_array($kpi['door_to_doctor'] ?? null) ? $kpi['door_to_doctor'] : [];
        $treatment = is_array($kpi['treatment'] ?? null) ? $kpi['treatment'] : [];
        $disposition = is_array($kpi['disposition'] ?? null) ? $kpi['disposition'] : [];
        $totalLos = is_array($kpi['total_los'] ?? null) ? $kpi['total_los'] : [];
        $observe = is_array($kpi['observe'] ?? null) ? $kpi['observe'] : [];
        $dispSplit = is_array($kpi['dispositions'] ?? null) ? $kpi['dispositions'] : [];
        $completeness = is_array($kpi['data_completeness'] ?? null) ? $kpi['data_completeness'] : [];

        $triagePassPct = $this->numericOrNull($triage['pass_pct'] ?? ($kpi['triage_pass_pct'] ?? null));
        $doctorAvg = $this->numericOrNull($doctor['avg_min'] ?? ($kpi['avg_door_to_doctor_min'] ?? null));
        $doctorPassPct = $this->numericOrNull($doctor['pass_pct'] ?? ($kpi['door_to_doctor_pass_pct'] ?? null));
        $treatmentAvg = $this->numericOrNull($treatment['avg_min'] ?? ($kpi['avg_treatment_min'] ?? null));
        $treatmentPassPct = $this->numericOrNull($treatment['pass_pct'] ?? ($kpi['treatment_pass_pct'] ?? null));
        $dispAvg = $this->numericOrNull($disposition['avg_min'] ?? ($kpi['avg_disposition_min'] ?? null));
        $dispPassPct = $this->numericOrNull($disposition['pass_pct'] ?? ($kpi['disposition_pass_pct'] ?? null));
        $losPassPct = $this->numericOrNull($totalLos['pass_pct'] ?? ($kpi['pass_120_pct'] ?? null));
        $losAvg = $this->numericOrNull($totalLos['avg_min'] ?? ($kpi['avg_total_los_min'] ?? null));
        $obsPassPct = $this->numericOrNull($observe['pass_pct'] ?? ($kpi['observe_pass_pct'] ?? null));

        $admitCount = (int) ($dispSplit['admit_count'] ?? ($kpi['admit_count'] ?? 0));
        $admitPct = $this->numericOrNull($dispSplit['admit_pct'] ?? ($kpi['admit_pct'] ?? ($hasVisits ? round($admitCount * 100 / $totalVisits, 2) : null)));
        $referCount = (int) ($dispSplit['refer_count'] ?? ($kpi['refer_count'] ?? 0));
        $referPct = $this->numericOrNull($dispSplit['refer_pct'] ?? ($kpi['refer_pct'] ?? ($hasVisits ? round($referCount * 100 / $totalVisits, 2) : null)));
        $homeCount = (int) ($dispSplit['home_count'] ?? ($kpi['home_count'] ?? 0));
        $homePct = $this->numericOrNull($dispSplit['home_pct'] ?? ($kpi['home_pct'] ?? ($hasVisits ? round($homeCount * 100 / $totalVisits, 2) : null)));
        $otherCount = (int) ($dispSplit['other_count'] ?? ($kpi['other_count'] ?? 0));

        $fallbackDoctor = (int) ($completeness['fallback_doctor_count'] ?? ($kpi['fallback_doctor_count'] ?? ($doctor['fallback_count'] ?? 0)));
        $fallbackLeave = (int) ($completeness['fallback_leave_count'] ?? ($kpi['fallback_leave_count'] ?? ($totalLos['fallback_count'] ?? 0)));

        $kpis = [
            [
                'label' => 'จำนวนผู้รับบริการ ER ทั้งหมด (Total ER Visits)',
                'value' => $totalVisits,
                'unit' => 'Visit',
                'format' => '#,##0',
                'note' => $this->sanitizeText(sprintf('ผู้ป่วยไม่ซ้ำ %s คน', number_format($uniquePatients))),
                'severity' => null,
            ],
            [
                'label' => 'จำนวนผู้ป่วยไม่ซ้ำ (Unique Patients)',
                'value' => $uniquePatients,
                'unit' => 'คน',
                'format' => '#,##0',
                'note' => $this->sanitizeText('นับจาก COUNT(DISTINCT) ฝั่งฐานข้อมูล (PDPA Zero-PII)'),
                'severity' => null,
            ],
            [
                'label' => "คัดแยก Triage ≤ {$targetTriage} นาที (% ผ่านเกณฑ์)",
                'value' => $hasVisits ? $triagePassPct : null,
                'unit' => '',
                'format' => '0.00%',
                'note' => $this->sanitizeText($this->buildMetricNote($triage, 'mean/med/p90')),
                'severity' => $hasVisits ? $this->pctSeverity($triagePassPct) : null,
            ],
            [
                'label' => "เข้าประตู → พบแพทย์ Door-to-Doctor (เป้า ≤ {$targetDoctor} น.)",
                'value' => $hasVisits ? $doctorAvg : null,
                'unit' => 'นาที',
                'format' => '0.00',
                'note' => $this->sanitizeText($this->buildStageKpiNote($doctor, $targetDoctor, $fallbackDoctor)),
                'severity' => $hasVisits ? $this->timeSeverity($doctorAvg, $targetDoctor, $targetDoctor * 1.5) : null,
            ],
            [
                'label' => "ตรวจรักษา/รอผล Treatment (เป้า ≤ {$targetTreatment} น.)",
                'value' => $hasVisits ? $treatmentAvg : null,
                'unit' => 'นาที',
                'format' => '0.00',
                'note' => $this->sanitizeText($this->buildStageKpiNote($treatment, $targetTreatment, 0)),
                'severity' => $hasVisits ? $this->timeSeverity($treatmentAvg, $targetTreatment, $targetTreatment * 1.3) : null,
            ],
            [
                'label' => "ตัดสินใจ/จำหน่าย Disposition (เป้า ≤ {$targetDisposition} น.)",
                'value' => $hasVisits ? $dispAvg : null,
                'unit' => 'นาที',
                'format' => '0.00',
                'note' => $this->sanitizeText($this->buildStageKpiNote($disposition, $targetDisposition, 0)),
                'severity' => $hasVisits ? $this->timeSeverity($dispAvg, $targetDisposition, $targetDisposition * 1.5) : null,
            ],
            [
                'label' => "ผ่านเกณฑ์เวลารวม ER LOS ≤ {$targetLos} นาที",
                'value' => $hasVisits ? $losPassPct : null,
                'unit' => '',
                'format' => '0.00%',
                'note' => $this->sanitizeText($this->buildLosKpiNote($totalLos, $fallbackLeave)),
                'severity' => $hasVisits ? $this->pctSeverity($losPassPct) : null,
            ],
            [
                'label' => 'เวลารวมเฉลี่ย ER LOS (Mean)',
                'value' => $hasVisits ? $losAvg : null,
                'unit' => 'นาที',
                'format' => '0.00',
                'note' => $this->sanitizeText($this->buildMetricNote($totalLos, 'med/p90')),
                'severity' => $hasVisits ? $this->timeSeverity($losAvg, $targetLos, 180) : null,
            ],
            [
                'label' => "สังเกตอาการ Observe ≤ {$targetObserve} นาที (4 ชม.)",
                'value' => $obsPassPct,
                'unit' => '',
                'format' => '0.00%',
                'note' => $this->sanitizeText($this->buildObserveKpiNote($observe)),
                'severity' => $obsPassPct !== null ? $this->pctSeverity($obsPassPct) : null,
            ],
            [
                'label' => 'อัตรา Admit (รับไว้รักษาใน รพ.)',
                'value' => $hasVisits ? $admitPct : null,
                'unit' => '',
                'format' => '0.00%',
                'note' => $this->sanitizeText(number_format($admitCount).' Visit'),
                'severity' => null,
            ],
            [
                'label' => 'อัตรา Refer (ส่งต่อสถานพยาบาลอื่น)',
                'value' => $hasVisits ? $referPct : null,
                'unit' => '',
                'format' => '0.00%',
                'note' => $this->sanitizeText(number_format($referCount).' Visit'),
                'severity' => null,
            ],
            [
                'label' => 'อัตรากลับบ้าน (Home Discharge)',
                'value' => $hasVisits ? $homePct : null,
                'unit' => '',
                'format' => '0.00%',
                'note' => $this->sanitizeText(number_format($homeCount).' Visit | อื่นๆ '.number_format($otherCount).' Visit'),
                'severity' => null,
            ],
        ];

        // Formula 20-70-30 table
        $formulaColumns = [
            'label' => ['ช่วงขั้นตอนสูตร 20-70-30', 36, null],
            'target_min' => ['เป้า สธ. (น.)', 13, '#,##0'],
            'recorded_count' => ['มีข้อมูล', 12, '#,##0'],
            'missing_count' => ['ขาดเวลา', 12, '#,##0'],
            'avg_min' => ['เฉลี่ย (น.)', 13, '0.00'],
            'median_min' => ['มัธยฐาน (น.)', 13, '0.00'],
            'p90_min' => ['P90 (น.)', 12, '0.00'],
            'pass_pct' => ['ผ่านเกณฑ์ (%)', 15, '0.00%'],
            'severity' => ['สถานะ', 13, 'severity'],
        ];
        $formulaRows = $this->buildFormula207030Rows($goal, $kpi, $targetDoctor, $targetTreatment, $targetDisposition, $targetLos);

        // LOS distribution bands
        $bandColumns = [
            'label' => ['ช่วงเวลารวม ER LOS', 28, null],
            'count' => ['จำนวน Visit', 15, '#,##0'],
            'share_pct' => ['สัดส่วน (%)', 15, '0.00%'],
            'note' => ['ความหมายเทียบเกณฑ์ ≤ 120 น.', 42, null],
        ];
        $bandRows = $this->buildLosBandRows($goal);

        // Data completeness table
        $completenessColumns = [
            'label' => ['ฟิลด์ / แหล่งเวลา', 36, null],
            'recorded_count' => ['มีบันทึก', 13, '#,##0'],
            'missing_count' => ['ขาดบันทึก', 13, '#,##0'],
            'completeness_pct' => ['ความครบถ้วน (%)', 17, '0.00%'],
            'fallback_count' => ['ใช้ Fallback (ราย)', 18, '#,##0'],
            'source_note' => ['หมายเหตุ / แหล่งข้อมูล', 38, null],
        ];
        $completenessRows = $this->buildCompletenessRows($completeness, $kpi, $totalVisits);

        // Policy source references
        $sourceColumns = [
            'name' => ['หน่วยงาน / แหล่งอ้างอิง', 32, null],
            'description' => ['สาระสำคัญเกณฑ์อ้างอิง', 48, null],
            'url' => ['ลิงก์อ้างอิง', 46, null],
        ];
        $sourceRows = $this->buildSourceRows($sources);

        return [
            'title' => self::SHEET_OVERVIEW,
            'report_title' => 'ห้องฉุกเฉิน ER อุ่นใจ ปีใหม่ 2570 (≤ 2 ชั่วโมง) — ภาพรวมและสูตร 20-70-30',
            'metadata' => $metadata,
            'kpis' => $kpis,
            'formula_20_70_30' => [
                'columns' => $formulaColumns,
                'rows' => $formulaRows,
            ],
            'los_bands' => [
                'columns' => $bandColumns,
                'rows' => $bandRows,
            ],
            'data_completeness' => [
                'columns' => $completenessColumns,
                'rows' => $completenessRows,
            ],
            'sources' => [
                'columns' => $sourceColumns,
                'rows' => $sourceRows,
            ],
        ];
    }

    /**
     * @param array<string, mixed> $report
     * @param list<string> $metadata
     * @return array<string, mixed>
     */
    private function buildEsiSheetData(array $report, array $metadata): array
    {
        $rawList = is_array($report['esi_breakdown'] ?? null) ? $report['esi_breakdown'] : [];

        $columns = [
            'esi_label' => ['ระดับความรุนแรง (ESI)', 28, null],
            'visit_count' => ['จำนวน Visit', 13, '#,##0'],
            'share_pct' => ['สัดส่วน (%)', 13, '0.00%'],
            'target_wait_min' => ['เป้า ER อุ่นใจ (น.)', 16, '#,##0'],
            'legacy_wait_min' => ['เป้าเดิม MOPH (น.)', 16, '#,##0'],
            'wait_recorded' => ['รอแพทย์ มีข้อมูล', 14, '#,##0'],
            'wait_missing' => ['รอแพทย์ ขาดเวลา', 14, '#,##0'],
            'wait_pass_pct' => ['ผ่านเป้ารอแพทย์ (%)', 17, '0.00%'],
            'avg_wait_min' => ['รอแพทย์ เฉลี่ย (น.)', 15, '0.00'],
            'median_wait_min' => ['รอแพทย์ Med (น.)', 15, '0.00'],
            'p90_wait_min' => ['รอแพทย์ P90 (น.)', 15, '0.00'],
            'los_recorded' => ['LOS มีข้อมูล', 13, '#,##0'],
            'los_missing' => ['LOS ขาดเวลา', 13, '#,##0'],
            'pass_120_pct' => ['LOS ≤120 น. (%)', 15, '0.00%'],
            'avg_los_min' => ['LOS เฉลี่ย (น.)', 14, '0.00'],
            'median_los_min' => ['LOS Med (น.)', 14, '0.00'],
            'p90_los_min' => ['LOS P90 (น.)', 14, '0.00'],
            'admit_count' => ['Admit', 10, '#,##0'],
            'refer_count' => ['Refer', 10, '#,##0'],
            'severity' => ['สถานะ', 13, 'severity'],
        ];

        $defaultTargets = [
            1 => ['label' => 'ระดับ 1 วิกฤต (สีแดง)', 'wait_min' => 0, 'legacy_wait_min' => 4],
            2 => ['label' => 'ระดับ 2 ฉุกเฉินเร่งด่วน (สีชมพู/ส้ม)', 'wait_min' => 10, 'legacy_wait_min' => 10],
            3 => ['label' => 'ระดับ 3 เร่งด่วน (สีเหลือง)', 'wait_min' => 20, 'legacy_wait_min' => 30],
            4 => ['label' => 'ระดับ 4 ไม่รุนแรง (สีเขียว)', 'wait_min' => 60, 'legacy_wait_min' => 60],
            5 => ['label' => 'ระดับ 5 ไม่ฉุกเฉิน (สีขาว)', 'wait_min' => 120, 'legacy_wait_min' => 120],
            0 => ['label' => 'ไม่ระบุระดับ ESI', 'wait_min' => null, 'legacy_wait_min' => null],
        ];

        $indexed = [];
        foreach ($rawList as $key => $item) {
            if (!is_array($item)) {
                continue;
            }
            $level = (int) ($item['esi_level'] ?? ($item['level'] ?? (is_numeric($key) ? $key : 0)));
            if ($level < 0 || $level > 5) {
                $level = 0;
            }
            $indexed[$level] = $item;
        }

        $rows = [];
        foreach ([1, 2, 3, 4, 5, 0] as $level) {
            $item = $indexed[$level] ?? [];
            $def = $defaultTargets[$level];
            $visitCount = (int) ($item['visit_count'] ?? 0);
            $waitRecorded = (int) ($item['wait_count'] ?? 0);
            $waitMissing = (int) ($item['wait_missing_count'] ?? max(0, $visitCount - $waitRecorded));
            $losRecorded = (int) ($item['los_count'] ?? 0);
            $losMissing = (int) ($item['los_missing_count'] ?? max(0, $visitCount - $losRecorded));

            $label = $this->stringOrNull($item['label'] ?? null) ?? $def['label'];
            $targetWait = array_key_exists('wait_target_min', $item)
                ? $this->numericOrNull($item['wait_target_min'])
                : ($def['wait_min'] !== null ? (float) $def['wait_min'] : null);
            $legacyWait = array_key_exists('legacy_wait_target_min', $item)
                ? $this->numericOrNull($item['legacy_wait_target_min'])
                : ($def['legacy_wait_min'] !== null ? (float) $def['legacy_wait_min'] : null);

            $waitPassPct = $waitRecorded > 0 ? $this->numericOrNull($item['wait_pass_pct'] ?? null) : null;
            $pass120Pct = $losRecorded > 0 ? $this->numericOrNull($item['los_pass_120_pct'] ?? null) : null;

            $severity = $this->normalizeSeverity($item['severity'] ?? null);
            if ($severity === null && $waitRecorded > 0 && $waitPassPct !== null) {
                $severity = $this->pctSeverity($waitPassPct);
            }

            $rows[] = [
                'esi_level' => $level,
                'esi_label' => $this->sanitizeText($label),
                'visit_count' => $visitCount,
                'share_pct' => $this->numericOrNull($item['share_pct'] ?? null),
                'target_wait_min' => $targetWait,
                'legacy_wait_min' => $legacyWait,
                'wait_recorded' => $waitRecorded,
                'wait_missing' => $waitMissing,
                'wait_pass_pct' => $waitPassPct,
                'avg_wait_min' => $waitRecorded > 0 ? $this->numericOrNull($item['wait_avg_min'] ?? null) : null,
                'median_wait_min' => $waitRecorded > 0 ? $this->numericOrNull($item['wait_median_min'] ?? null) : null,
                'p90_wait_min' => $waitRecorded > 0 ? $this->numericOrNull($item['wait_p90_min'] ?? null) : null,
                'los_recorded' => $losRecorded,
                'los_missing' => $losMissing,
                'pass_120_pct' => $pass120Pct,
                'avg_los_min' => $losRecorded > 0 ? $this->numericOrNull($item['los_avg_min'] ?? null) : null,
                'median_los_min' => $losRecorded > 0 ? $this->numericOrNull($item['los_median_min'] ?? null) : null,
                'p90_los_min' => $losRecorded > 0 ? $this->numericOrNull($item['los_p90_min'] ?? null) : null,
                'admit_count' => (int) ($item['admit_count'] ?? 0),
                'refer_count' => (int) ($item['refer_count'] ?? 0),
                'severity' => $severity,
            ];
        }

        return [
            'title' => self::SHEET_ESI,
            'report_title' => 'สรุประยะเวลารอพบแพทย์และ ER LOS รายระดับความรุนแรง (ESI 1–5)',
            'metadata' => $metadata,
            'columns' => $columns,
            'rows' => $rows,
            'footnote' => $this->sanitizeText('หมายเหตุ: ระดับ 3 (สีเหลือง) เกณฑ์ ER อุ่นใจ ปีใหม่ 2570 กำหนดรอพบแพทย์ ≤ 20 นาที (เทียบเกณฑ์ MOPH ED Triage เดิม ≤ 30 นาที)'),
        ];
    }

    /**
     * @param array<string, mixed> $report
     * @param list<string> $metadata
     * @return array<string, mixed>
     */
    private function buildFastTrackSheetData(array $report, array $metadata): array
    {
        $fastTrack = is_array($report['fast_track'] ?? null) ? $report['fast_track'] : [];
        $kpi = is_array($report['kpi'] ?? null) ? $report['kpi'] : [];
        $observe = is_array($kpi['observe'] ?? null) ? $kpi['observe'] : (is_array($fastTrack['observe'] ?? null) ? $fastTrack['observe'] : []);
        $insights = is_array($report['rule_insights'] ?? null) ? $report['rule_insights'] : [];

        $ftColumns = [
            'group_label' => ['กลุ่มโรค Fast Track', 22, null],
            'label' => ['ตัวชี้วัด', 34, null],
            'target_display' => ['เกณฑ์เป้าหมาย', 18, null],
            'recorded_count' => ['จำนวนที่บันทึก', 15, '#,##0'],
            'pass_pct' => ['ผ่านเกณฑ์ (%)', 14, '0.00%'],
            'avg_min' => ['เฉลี่ย (น.)', 13, '0.00'],
            'median_min' => ['Med (น.)', 13, '0.00'],
            'p90_min' => ['P90 (น.)', 13, '0.00'],
            'status' => ['สถานะ', 22, null],
        ];

        $ftRows = $this->buildFastTrackRows($fastTrack);

        $targetObserve = (int) ($report['criteria']['observe_target_minutes'] ?? 240);
        $obsTotal = (int) ($observe['total_count'] ?? 0);
        $obsRecorded = (int) ($observe['count'] ?? 0);
        $obsMissing = (int) ($observe['missing_count'] ?? max(0, $obsTotal - $obsRecorded));
        $obsWithin = (int) ($observe['pass_count'] ?? 0);
        $obsOver = (int) ($observe['over_count'] ?? max(0, $obsRecorded - $obsWithin));
        $obsPassPct = $obsRecorded > 0 ? $this->numericOrNull($observe['pass_pct'] ?? null) : null;

        $observeRows = [
            ['label' => 'จำนวนเคส Observe ทั้งหมด', 'value' => $obsTotal, 'unit' => 'Visit', 'format' => '#,##0', 'note' => $this->sanitizeText("เกณฑ์มาตรฐาน ≤ {$targetObserve} นาที (4 ชั่วโมง)")],
            ['label' => 'เคสที่มีบันทึกเวลารวมครบ', 'value' => $obsRecorded, 'unit' => 'Visit', 'format' => '#,##0', 'note' => $this->sanitizeText('ขาดบันทึกเวลา '.number_format($obsMissing).' Visit')],
            ['label' => "ผ่านเกณฑ์ Observe ≤ {$targetObserve} นาที", 'value' => $obsPassPct, 'unit' => '', 'format' => '0.00%', 'note' => $this->sanitizeText(number_format($obsWithin).' Visit')],
            ['label' => "เกินเกณฑ์ Observe > {$targetObserve} นาที", 'value' => $obsOver, 'unit' => 'Visit', 'format' => '#,##0', 'note' => $obsRecorded > 0 ? $this->sanitizeText(number_format($obsOver * 100 / $obsRecorded, 2).'% ของเคสที่มีบันทึก') : '—'],
            ['label' => 'เวลารวมเฉลี่ย Observe (Mean)', 'value' => $obsRecorded > 0 ? $this->numericOrNull($observe['avg_min'] ?? null) : null, 'unit' => 'นาที', 'format' => '0.00', 'note' => '—'],
            ['label' => 'เวลารวมมัธยฐาน Observe (Median)', 'value' => $obsRecorded > 0 ? $this->numericOrNull($observe['median_min'] ?? null) : null, 'unit' => 'นาที', 'format' => '0.00', 'note' => '—'],
            ['label' => 'เวลารวม Observe P90', 'value' => $obsRecorded > 0 ? $this->numericOrNull($observe['p90_min'] ?? null) : null, 'unit' => 'นาที', 'format' => '0.00', 'note' => '—'],
        ];

        $insightColumns = [
            'severity' => ['ระดับ', 13, 'severity'],
            'title' => ['ประเด็น / คอขวดที่พบ', 34, null],
            'detail' => ['รายละเอียดและตัวเลขที่วัดได้', 44, null],
            'recommendation' => ['ข้อเสนอแนะเชิงปฏิบัติ', 40, null],
        ];
        $insightRows = [];
        foreach ($insights as $ins) {
            if (!is_array($ins)) {
                continue;
            }
            $sev = $this->normalizeSeverity($ins['severity'] ?? ($ins['level'] ?? 'info')) ?? 'info';
            $insightRows[] = [
                'severity' => $sev,
                'title' => $this->sanitizeText((string) ($ins['title'] ?? ($ins['label'] ?? '—'))),
                'detail' => $this->sanitizeText((string) ($ins['detail'] ?? ($ins['message'] ?? ($ins['description'] ?? '—')))),
                'recommendation' => $this->sanitizeText((string) ($ins['recommendation'] ?? ($ins['action'] ?? '—'))),
            ];
        }

        return [
            'title' => self::SHEET_FAST_TRACK,
            'report_title' => 'ตัวชี้วัด Fast Track (Stroke / STEMI / Sepsis), Observe ≤ 4 ชม. และบทวิเคราะห์คอขวด',
            'metadata' => $metadata,
            'fast_track' => [
                'columns' => $ftColumns,
                'rows' => $ftRows,
            ],
            'observe' => [
                'rows' => $observeRows,
                'severity' => $obsPassPct !== null ? $this->pctSeverity($obsPassPct) : null,
            ],
            'insights' => [
                'columns' => $insightColumns,
                'rows' => $insightRows,
            ],
        ];
    }

    /**
     * @param array<string, mixed> $report
     * @param list<string> $metadata
     * @return array<string, mixed>
     */
    private function buildDensitySheetData(array $report, array $metadata): array
    {
        $rawShifts = is_array($report['shifts'] ?? null) ? $report['shifts'] : [];
        $heatmap = is_array($report['hourly_heatmap'] ?? null) ? $report['hourly_heatmap'] : [];

        $shiftColumns = [
            'label' => ['เวรปฏิบัติงาน', 26, null],
            'hours' => ['ช่วงเวลา', 15, null],
            'visit_count' => ['จำนวน Visit', 13, '#,##0'],
            'share_pct' => ['สัดส่วน (%)', 13, '0.00%'],
            'esi_1_3_count' => ['ESI 1–3', 11, '#,##0'],
            'avg_wait_min' => ['รอแพทย์ เฉลี่ย (น.)', 16, '0.00'],
            'median_wait_min' => ['รอแพทย์ Med (น.)', 15, '0.00'],
            'p90_wait_min' => ['รอแพทย์ P90 (น.)', 15, '0.00'],
            'avg_los_min' => ['LOS เฉลี่ย (น.)', 14, '0.00'],
            'median_los_min' => ['LOS Med (น.)', 14, '0.00'],
            'pass_120_pct' => ['LOS ≤120 น. (%)', 15, '0.00%'],
            'admit_count' => ['Admit', 10, '#,##0'],
            'refer_count' => ['Refer', 10, '#,##0'],
            'severity' => ['สถานะ', 13, 'severity'],
        ];

        $shiftDefaults = [
            'morning' => ['label' => 'เวรเช้า (08:00–16:00)', 'hours' => '08:00–16:00'],
            'afternoon' => ['label' => 'เวรบ่าย (16:00–00:00)', 'hours' => '16:00–00:00'],
            'night' => ['label' => 'เวรดึก (00:00–08:00)', 'hours' => '00:00–08:00'],
        ];

        $shiftByKey = [];
        foreach ($rawShifts as $k => $item) {
            if (!is_array($item)) {
                continue;
            }
            $key = (string) ($item['key'] ?? ($item['shift'] ?? (is_string($k) ? $k : '')));
            if ($key !== '') {
                $shiftByKey[$key] = $item;
            }
        }

        $shiftRows = [];
        foreach ($shiftDefaults as $key => $def) {
            $item = $shiftByKey[$key] ?? [];
            $count = (int) ($item['visit_count'] ?? 0);
            $passPct = $count > 0 ? $this->numericOrNull($item['los_pass_120_pct'] ?? null) : null;
            $sev = $this->normalizeSeverity($item['severity'] ?? null);
            if ($sev === null && $count > 0 && $passPct !== null) {
                $sev = $this->pctSeverity($passPct);
            }

            $shiftRows[] = [
                'key' => $key,
                'label' => $this->sanitizeText((string) ($item['label'] ?? $def['label'])),
                'hours' => $this->sanitizeText((string) ($item['hours'] ?? $def['hours'])),
                'visit_count' => $count,
                'share_pct' => $this->numericOrNull($item['share_pct'] ?? null),
                'esi_1_3_count' => (int) ($item['urgent_1_3_count'] ?? 0),
                'avg_wait_min' => $count > 0 ? $this->numericOrNull($item['wait_avg_min'] ?? null) : null,
                'median_wait_min' => $count > 0 ? $this->numericOrNull($item['wait_median_min'] ?? null) : null,
                'p90_wait_min' => $count > 0 ? $this->numericOrNull($item['wait_p90_min'] ?? null) : null,
                'avg_los_min' => $count > 0 ? $this->numericOrNull($item['los_avg_min'] ?? null) : null,
                'median_los_min' => $count > 0 ? $this->numericOrNull($item['los_median_min'] ?? null) : null,
                'pass_120_pct' => $passPct,
                'admit_count' => (int) ($item['admit_count'] ?? 0),
                'refer_count' => (int) ($item['refer_count'] ?? 0),
                'severity' => $sev,
            ];
        }

        // 24-hour density table (00:00–23:00)
        $hourColumns = [
            'hour_label' => ['ช่วงชั่วโมง', 16, null],
            'visit_count' => ['จำนวน Visit', 15, '#,##0'],
            'esi_1_3_count' => ['ESI 1–3', 13, '#,##0'],
            'avg_wait_min' => ['Door-to-Doctor เฉลี่ย (น.)', 22, '0.00'],
            'avg_los_min' => ['ER LOS เฉลี่ย (น.)', 18, '0.00'],
            'pass_120_pct' => ['ผ่าน ≤120 น. (%)', 17, '0.00%'],
            'severity' => ['สถานะ', 14, 'severity'],
        ];

        $rawHours = is_array($heatmap['hours'] ?? null)
            ? $heatmap['hours']
            : (is_array($heatmap['rows'] ?? null) ? $heatmap['rows'] : []);

        $hourByIdx = [];
        foreach ($rawHours as $k => $entry) {
            if (!is_array($entry)) {
                continue;
            }
            $h = isset($entry['hour']) ? (int) $entry['hour'] : (is_numeric($k) ? (int) $k : -1);
            if ($h >= 0 && $h <= 23) {
                $hourByIdx[$h] = $entry;
            }
        }

        $peakHourVal = is_array($heatmap['peak_hour'] ?? null)
            ? (int) ($heatmap['peak_hour']['hour'] ?? -1)
            : (isset($heatmap['peak_hour']) && is_numeric($heatmap['peak_hour']) ? (int) $heatmap['peak_hour'] : -1);

        $hourRows = [];
        for ($h = 0; $h < 24; $h++) {
            $entry = $hourByIdx[$h] ?? [];
            $label = sprintf('%02d:00–%02d:59', $h, $h);
            $count = (int) ($entry['visit_count'] ?? 0);
            $avgWait = $count > 0 ? $this->numericOrNull($entry['wait_avg_min'] ?? null) : null;
            $avgLos = $count > 0 ? $this->numericOrNull($entry['los_avg_min'] ?? null) : null;
            $pass120 = $count > 0 ? $this->numericOrNull($entry['los_pass_120_pct'] ?? null) : null;
            $sev = $this->normalizeSeverity($entry['severity'] ?? null);
            if ($sev === null && $count > 0 && $avgLos !== null) {
                $sev = $this->timeSeverity($avgLos, 120, 180);
            }

            $hourRows[] = [
                'hour' => $h,
                'is_peak' => ($h === $peakHourVal && $count > 0),
                'hour_label' => $this->sanitizeText($label),
                'visit_count' => $count,
                'esi_1_3_count' => (int) ($entry['urgent_1_3_count'] ?? 0),
                'avg_wait_min' => $avgWait,
                'avg_los_min' => $avgLos,
                'pass_120_pct' => $pass120,
                'severity' => $sev,
            ];
        }

        return [
            'title' => self::SHEET_DENSITY,
            'report_title' => 'ความหนาแน่นและระยะเวลารอคอยแยกตามเวร (เช้า/บ่าย/ดึก) และรายชั่วโมง (00:00–23:00)',
            'metadata' => $metadata,
            'peak_hour' => $peakHourVal,
            'shifts' => [
                'columns' => $shiftColumns,
                'rows' => $shiftRows,
            ],
            'hours' => [
                'columns' => $hourColumns,
                'rows' => $hourRows,
            ],
        ];
    }

    /**
     * @param array<string, mixed> $goal
     * @param array<string, mixed> $kpi
     * @return list<array<string, mixed>>
     */
    private function buildFormula207030Rows(
        array $goal,
        array $kpi,
        int $targetDoctor,
        int $targetTreatment,
        int $targetDisposition,
        int $targetLos
    ): array {
        $segments = is_array($goal['segments'] ?? null) ? $goal['segments'] : [];
        $byKey = [];
        foreach ($segments as $k => $seg) {
            if (!is_array($seg)) {
                continue;
            }
            $key = (string) ($seg['key'] ?? (is_string($k) ? $k : ''));
            if ($key !== '') {
                $byKey[$key] = $seg;
            }
        }

        $defs = [
            ['key' => 'door_to_doctor', 'label' => '1. เข้าประตู → พบแพทย์ (Door-to-Doctor)', 'target' => $targetDoctor, 'kpi_key' => 'door_to_doctor'],
            ['key' => 'treatment', 'label' => '2. ตรวจรักษา / รอผลตรวจ (Treatment)', 'target' => $targetTreatment, 'kpi_key' => 'treatment'],
            ['key' => 'disposition', 'label' => '3. ตัดสินใจ / จำหน่าย (Disposition)', 'target' => $targetDisposition, 'kpi_key' => 'disposition'],
            ['key' => 'total_los', 'label' => 'รวมทั้งหมด (Total ER LOS)', 'target' => $targetLos, 'kpi_key' => 'total_los'],
        ];

        $rows = [];
        foreach ($defs as $def) {
            $seg = $byKey[$def['key']] ?? (is_array($kpi[$def['kpi_key']] ?? null) ? $kpi[$def['kpi_key']] : []);
            $recorded = (int) ($seg['recorded_count'] ?? ($seg['count'] ?? ($seg['samples'] ?? 0)));
            $missing = (int) ($seg['missing_count'] ?? ($seg['missing'] ?? 0));
            $target = (float) ($seg['target_min'] ?? $def['target']);
            $avg = $recorded > 0 ? $this->numericOrNull($seg['avg_min'] ?? null) : null;
            $med = $recorded > 0 ? $this->numericOrNull($seg['median_min'] ?? null) : null;
            $p90 = $recorded > 0 ? $this->numericOrNull($seg['p90_min'] ?? null) : null;
            $passPct = $recorded > 0 ? $this->numericOrNull($seg['pass_pct'] ?? null) : null;
            $sev = $this->normalizeSeverity($seg['severity'] ?? null);
            if ($sev === null && $recorded > 0 && $avg !== null) {
                $sev = $this->timeSeverity($avg, $target, $target * 1.4);
            }

            $rows[] = [
                'key' => $def['key'],
                'label' => $this->sanitizeText((string) ($seg['label'] ?? $def['label'])),
                'target_min' => $target,
                'recorded_count' => $recorded,
                'missing_count' => $missing,
                'avg_min' => $avg,
                'median_min' => $med,
                'p90_min' => $p90,
                'pass_pct' => $passPct,
                'severity' => $sev,
            ];
        }

        // Optional fallback doctor_to_leave summary if present
        if (isset($byKey['doctor_to_leave'])) {
            $seg = $byKey['doctor_to_leave'];
            $recorded = (int) ($seg['recorded_count'] ?? ($seg['count'] ?? 0));
            $rows[] = [
                'key' => 'doctor_to_leave',
                'label' => $this->sanitizeText((string) ($seg['label'] ?? 'เสริม: พบแพทย์ → ออกจาก ER (กรณีไม่มีเวลา Decision)')),
                'target_min' => (float) ($seg['target_min'] ?? ($targetTreatment + $targetDisposition)),
                'recorded_count' => $recorded,
                'missing_count' => (int) ($seg['missing_count'] ?? ($seg['missing'] ?? 0)),
                'avg_min' => $recorded > 0 ? $this->numericOrNull($seg['avg_min'] ?? null) : null,
                'median_min' => $recorded > 0 ? $this->numericOrNull($seg['median_min'] ?? null) : null,
                'p90_min' => $recorded > 0 ? $this->numericOrNull($seg['p90_min'] ?? null) : null,
                'pass_pct' => $recorded > 0 ? $this->numericOrNull($seg['pass_pct'] ?? null) : null,
                'severity' => $this->normalizeSeverity($seg['severity'] ?? null),
            ];
        }

        return $rows;
    }

    /**
     * @param array<string, mixed> $goal
     * @return list<array<string, mixed>>
     */
    private function buildLosBandRows(array $goal): array
    {
        $rawBands = is_array($goal['los_bands'] ?? null) ? $goal['los_bands'] : [];
        $defaultBands = [
            ['key' => '0_30', 'label' => '≤ 30 นาที', 'note' => 'รวดเร็วมาก (ดีเยี่ยม)'],
            ['key' => '31_60', 'label' => '31–60 นาที', 'note' => 'ดีมาก (ต่ำกว่าเกณฑ์ครึ่งหนึ่ง)'],
            ['key' => '61_90', 'label' => '61–90 นาที', 'note' => 'ดี (อยู่ในช่วง 20+70 น.)'],
            ['key' => '91_120', 'label' => '91–120 นาที', 'note' => 'ผ่านเกณฑ์ ER อุ่นใจ ≤ 2 ชม.'],
            ['key' => '121_180', 'label' => '121–180 นาที', 'note' => 'เกินเกณฑ์ (2–3 ชม. — เฝ้าระวัง)'],
            ['key' => '181_240', 'label' => '181–240 นาที', 'note' => 'เกินเกณฑ์ (3–4 ชม. — ใกล้เพดาน Observe)'],
            ['key' => 'over_240', 'label' => '> 240 นาที', 'note' => 'เกิน 4 ชม. (วิกฤต / ตรวจสอบสาเหตุ)'],
        ];

        $byKey = [];
        $byIndex = [];
        foreach ($rawBands as $k => $band) {
            if (!is_array($band)) {
                continue;
            }
            $key = (string) ($band['key'] ?? (is_string($k) ? $k : ''));
            if ($key !== '') {
                $byKey[$key] = $band;
            }
            $byIndex[] = $band;
        }

        $total = 0;
        foreach ($byIndex as $band) {
            $total += (int) ($band['count'] ?? ($band['visit_count'] ?? 0));
        }

        $rows = [];
        foreach ($defaultBands as $idx => $def) {
            $band = $byKey[$def['key']] ?? ($byIndex[$idx] ?? []);
            $cnt = (int) ($band['count'] ?? ($band['visit_count'] ?? 0));
            $pct = $this->numericOrNull($band['share_pct'] ?? ($band['pct'] ?? null));
            if ($pct === null && $total > 0) {
                $pct = round($cnt * 100 / $total, 2);
            }

            $rows[] = [
                'label' => $this->sanitizeText((string) ($band['label'] ?? $def['label'])),
                'count' => $cnt,
                'share_pct' => $pct,
                'note' => $this->sanitizeText((string) ($band['note'] ?? $def['note'])),
            ];
        }

        return $rows;
    }

    /**
     * @param array<string, mixed> $completeness
     * @param array<string, mixed> $kpi
     * @return list<array<string, mixed>>
     */
    private function buildCompletenessRows(array $completeness, array $kpi, int $totalVisits): array
    {
        $defs = [
            ['key' => 'arrival_at', 'label' => 'เวลาเข้าประตู ER (arrival_at)', 'source_note' => 'er_regist.enter_er_time / fallback ovst'],
            ['key' => 'triage', 'label' => 'เวลาคัดแยก (Triage)', 'source_note' => 'er_regist.time_to_triage_second / triage_datetime'],
            ['key' => 'doctor_at', 'label' => 'เวลาพบแพทย์ (doctor_at)', 'source_note' => 'er_regist.doctor_tx_time / fallback ovst_service_time'],
            ['key' => 'decision_at', 'label' => 'เวลาตัดสินใจจำหน่าย (decision_at)', 'source_note' => 'disposition_decision_datetime / finish_time'],
            ['key' => 'leave_at', 'label' => 'เวลาออกจาก ER (leave_at)', 'source_note' => 'leave_datetime / finish_time / fallback ovst_service_time'],
            ['key' => 'esi', 'label' => 'ระดับความเร่งด่วน (ESI)', 'source_note' => 'er_regist.er_emergency_type'],
        ];

        $items = is_array($completeness['fields'] ?? null) ? $completeness['fields'] : [];
        $byKey = [];
        foreach ($items as $k => $item) {
            if (!is_array($item)) {
                continue;
            }
            $key = (string) ($item['key'] ?? (is_string($k) ? $k : ''));
            if ($key !== '') {
                $byKey[$key] = $item;
            }
        }

        $rows = [];
        foreach ($defs as $def) {
            $item = $byKey[$def['key']] ?? [];
            $recorded = isset($item['recorded']) ? (int) $item['recorded'] : 0;
            $missing = isset($item['missing']) ? (int) $item['missing'] : max(0, $totalVisits - $recorded);
            $pct = $this->numericOrNull($item['pct'] ?? null);
            if ($pct === null && $totalVisits > 0 && ($recorded > 0 || array_key_exists('recorded', $item))) {
                $pct = round($recorded * 100 / $totalVisits, 1);
            }
            $fallback = (int) ($item['fallback_count'] ?? 0);
            $note = $this->stringOrNull($item['source_note'] ?? ($item['note'] ?? null)) ?? $def['source_note'];

            $rows[] = [
                'key' => $def['key'],
                'label' => $this->sanitizeText($def['label']),
                'recorded_count' => $recorded,
                'missing_count' => $missing,
                'completeness_pct' => $pct,
                'fallback_count' => $fallback,
                'source_note' => $this->sanitizeText($note),
            ];
        }

        // Overall completeness row if reported
        if (array_key_exists('overall_pct', $completeness)) {
            $overallPct = $this->numericOrNull($completeness['overall_pct']);
            $rows[] = [
                'label' => $this->sanitizeText('ภาพรวมความครบถ้วนการบันทึกเวลา (Overall)'),
                'recorded_count' => (int) ($kpi['total_los']['count'] ?? 0),
                'missing_count' => (int) ($kpi['total_los']['missing_count'] ?? 0),
                'completeness_pct' => $overallPct,
                'fallback_count' => (int) ($completeness['fallback_visits'] ?? ((int) ($completeness['fallback_doctor_count'] ?? 0) + (int) ($completeness['fallback_leave_count'] ?? 0))),
                'source_note' => $this->sanitizeText('เกณฑ์มาตรฐานความสมบูรณ์ข้อมูล ≥ 80%'),
            ];
        }

        return $rows;
    }

    /**
     * @param array<int|string, mixed> $sources
     * @return list<array<string, string>>
     */
    private function buildSourceRows(array $sources): array
    {
        if ($sources === []) {
            $sources = [
                ['name' => 'กระทรวงสาธารณสุข (MOPH)', 'description' => 'นโยบายของขวัญปีใหม่ 2570 "ER อุ่นใจ ปีใหม่ 2570" สูตร 20-70-30 ≤ 2 ชม.', 'url' => 'https://www.moph.go.th'],
                ['name' => 'ศูนย์ต่อต้านข่าวปลอม ประเทศไทย (Anti-Fake News Center)', 'description' => 'ยืนยันรายละเอียดเกณฑ์ Triage 4 นาที และระยะเวลารอคอย ER รายระดับ', 'url' => 'https://www.antifakenewscenter.com'],
                ['name' => 'กรมการแพทย์ (DMS)', 'description' => 'คู่มือ MOPH ED Triage และมาตรฐาน Fast Track (Stroke / STEMI / Sepsis)', 'url' => 'https://www.dms.go.th'],
                ['name' => 'สถาบันการแพทย์ฉุกเฉินแห่งชาติ (สพฉ. / NIEMS)', 'description' => 'เกณฑ์คัดแยกผู้ป่วยฉุกเฉินและการส่งต่อ', 'url' => 'https://www.niems.go.th'],
            ];
        }

        $rows = [];
        foreach ($sources as $src) {
            if (!is_array($src)) {
                continue;
            }
            $desc = trim((string) ($src['description'] ?? ($src['title'] ?? '')));
            $note = trim((string) ($src['note'] ?? ''));
            if ($note !== '' && $note !== $desc) {
                $desc = $desc !== '' ? "{$desc} — {$note}" : $note;
            }
            $rows[] = [
                'name' => $this->sanitizeText((string) ($src['publisher'] ?? ($src['name'] ?? ($src['title'] ?? '—')))),
                'description' => $this->sanitizeText($desc !== '' ? $desc : '—'),
                'url' => $this->sanitizeText((string) ($src['url'] ?? '—')),
            ];
        }

        return $rows;
    }

    /**
     * @param array<string, mixed> $fastTrack
     * @return list<array<string, mixed>>
     */
    private function buildFastTrackRows(array $fastTrack): array
    {
        $expected = [
            ['key' => 'stroke_ct', 'group_label' => 'Stroke Fast Track', 'label' => 'Door-to-CT (สแกนสมอง)', 'target' => '≤ 25 นาที'],
            ['key' => 'stroke_needle', 'group_label' => 'Stroke Fast Track', 'label' => 'Door-to-Needle (IV rt-PA)', 'target' => '< 60 นาที'],
            ['key' => 'stemi_ekg', 'group_label' => 'STEMI Fast Track', 'label' => 'Door-to-EKG (คลื่นไฟฟ้าหัวใจ)', 'target' => '≤ 10 นาที'],
            ['key' => 'stemi_balloon', 'group_label' => 'STEMI Fast Track', 'label' => 'Door-to-Balloon', 'target' => '< 90 นาที'],
            ['key' => 'sepsis_door_abx', 'group_label' => 'Sepsis 1-Hour Bundle', 'label' => 'Door-to-Antibiotic', 'target' => '≤ 60 นาที'],
            ['key' => 'sepsis_rec_abx', 'group_label' => 'Sepsis 1-Hour Bundle', 'label' => 'Recognition-to-Antibiotic', 'target' => '≤ 60 นาที'],
        ];

        $rawMetrics = is_array($fastTrack['metrics'] ?? null) ? $fastTrack['metrics'] : $fastTrack;
        $lookup = [];
        foreach ($rawMetrics as $k => $entry) {
            if (!is_array($entry)) {
                continue;
            }
            $id = (string) ($entry['key'] ?? (is_string($k) ? $k : ''));
            if ($id !== '') {
                $lookup[$id] = $entry;
            }
        }

        $rows = [];
        foreach ($expected as $def) {
            $m = $lookup[$def['key']] ?? [];
            $recorded = (int) ($m['recorded_count'] ?? 0);
            $passPct = $recorded > 0 ? $this->numericOrNull($m['pass_pct'] ?? null) : null;
            $avg = $recorded > 0 ? $this->numericOrNull($m['avg_min'] ?? null) : null;
            $med = $recorded > 0 ? $this->numericOrNull($m['median_min'] ?? null) : null;
            $p90 = $recorded > 0 ? $this->numericOrNull($m['p90_min'] ?? null) : null;

            $targetDisplay = $def['target'];
            if (isset($m['target_min']) && is_numeric($m['target_min'])) {
                $op = (($m['comparator'] ?? 'lte') === 'lt') ? '<' : '≤';
                $targetDisplay = sprintf('%s %d นาที', $op, (int) $m['target_min']);
            }

            if ($recorded <= 0) {
                $status = 'ยังไม่พบบันทึก';
                $sev = 'neutral';
            } else {
                $rawStatus = (string) ($m['status'] ?? '');
                $sev = $this->normalizeSeverity($m['severity'] ?? ($rawStatus === 'no_data' ? 'neutral' : $rawStatus)) ?? $this->pctSeverity($passPct);
                $status = $this->stringOrNull($m['status_label'] ?? null) ?? match ($sev) {
                    'ok', 'pass' => 'ผ่านเกณฑ์',
                    'warn' => 'เฝ้าระวัง',
                    'critical' => 'ต่ำกว่าเกณฑ์',
                    default => 'มีข้อมูลบันทึก',
                };
            }

            $rows[] = [
                'group_label' => $this->sanitizeText((string) ($m['group_label'] ?? $def['group_label'])),
                'label' => $this->sanitizeText((string) ($m['label'] ?? $def['label'])),
                'target_display' => $this->sanitizeText($targetDisplay),
                'recorded_count' => $recorded,
                'pass_pct' => $passPct,
                'avg_min' => $avg,
                'median_min' => $med,
                'p90_min' => $p90,
                'status' => $this->sanitizeText($status),
                'severity' => $sev,
            ];
        }

        return $rows;
    }

    /**
     * @param array<string, mixed> $data
     */
    private function renderOverviewSheet(Worksheet $sheet, array $data): void
    {
        $maxCols = max(
            count($data['formula_20_70_30']['columns']),
            count($data['data_completeness']['columns']),
            6
        );
        $lastCol = Coordinate::stringFromColumnIndex($maxCols);
        $row = $this->writeTitle($sheet, $data['report_title'], $data['metadata'], $lastCol) + 1;

        $colIdx = 0;
        foreach ($data['formula_20_70_30']['columns'] as [$label, $width, $format]) {
            $letter = Coordinate::stringFromColumnIndex(++$colIdx);
            $sheet->getColumnDimension($letter)->setWidth($width);
        }

        // Section 1: Key ER KPIs
        $this->writeSectionBanner($sheet, $row++, 'ส่วนที่ 1: สรุปตัวชี้วัดหลักห้องฉุกเฉิน (ER อุ่นใจ ปีใหม่ 2570)', $lastCol);
        $this->writeText($sheet, "A{$row}", 'ตัวชี้วัดหลัก');
        $this->writeText($sheet, "B{$row}", 'ค่า');
        $this->writeText($sheet, "C{$row}", 'หน่วย');
        $sheet->mergeCells("D{$row}:{$lastCol}{$row}");
        $this->writeText($sheet, "D{$row}", 'รายละเอียด / สถานะ');
        $this->styleHeader($sheet, $row++, $lastCol);

        $kpiStartRow = $row;
        foreach ($data['kpis'] as $idx => $kpi) {
            $this->writeText($sheet, "A{$row}", (string) $kpi['label']);
            $value = $kpi['value'];
            $format = $kpi['format'];
            if ($format !== null && $value !== null) {
                $this->writeNumber($sheet, "B{$row}", $value, $format);
                $sheet->getStyle("B{$row}")->getNumberFormat()->setFormatCode($format);
                $sheet->getStyle("B{$row}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_RIGHT);
            } else {
                $this->writeText($sheet, "B{$row}", ($value === null || $value === '') ? '—' : (string) $value);
                $sheet->getStyle("B{$row}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
            }

            $this->writeText($sheet, "C{$row}", (string) ($kpi['unit'] ?? ''));
            $sheet->mergeCells("D{$row}:{$lastCol}{$row}");
            $note = (string) ($kpi['note'] ?? '');
            $severity = $kpi['severity'] ?? null;
            if ($severity !== null) {
                $sevInfo = self::SEVERITY_STYLES[$severity] ?? self::DEFAULT_SEVERITY_STYLE;
                $displayNote = $note !== '' && $note !== '—' ? "{$sevInfo['label']} ({$note})" : $sevInfo['label'];
                $this->writeText($sheet, "D{$row}", $displayNote);
                $this->styleSeverityRange($sheet, "D{$row}:{$lastCol}{$row}", $severity, false);
            } else {
                $this->writeText($sheet, "D{$row}", $note !== '' ? $note : '—');
            }

            if ($idx % 2 === 1) {
                $this->styleZebraRow($sheet, $row, $severity === null ? $lastCol : 'C');
            }
            $row++;
        }
        $this->applyTableBorders($sheet, "A{$kpiStartRow}:{$lastCol}".($row - 1));
        $row++;

        // Section 2: Formula 20-70-30
        $this->writeSectionBanner($sheet, $row++, 'ส่วนที่ 2: ตารางวิเคราะห์สูตร 20-70-30 (เป้าหมายรวม ≤ 120 นาที)', $lastCol);
        $row = $this->renderColumnTable($sheet, $row, $data['formula_20_70_30']['columns'], $data['formula_20_70_30']['rows'], 'ไม่มีข้อมูลสูตร 20-70-30');
        $row++;

        // Section 3: LOS Distribution Bands
        $this->writeSectionBanner($sheet, $row++, 'ส่วนที่ 3: การกระจายตัวของเวลารวม ER LOS (≤30 ถึง >240 นาที)', $lastCol);
        $row = $this->renderColumnTable($sheet, $row, $data['los_bands']['columns'], $data['los_bands']['rows'], 'ไม่มีข้อมูลการกระจายเวลา');
        $row++;

        // Section 4: Data Completeness
        $this->writeSectionBanner($sheet, $row++, 'ส่วนที่ 4: ความครบถ้วนการบันทึกเวลาและการใช้ Fallback (ovst_service_time)', $lastCol);
        $row = $this->renderColumnTable($sheet, $row, $data['data_completeness']['columns'], $data['data_completeness']['rows'], 'ไม่มีข้อมูลความครบถ้วน');
        $row++;

        // Section 5: Policy References
        $this->writeSectionBanner($sheet, $row++, 'ส่วนที่ 5: แหล่งอ้างอิงนโยบายและเกณฑ์มาตรฐานทางการ', $lastCol);
        $this->renderColumnTable($sheet, $row, $data['sources']['columns'], $data['sources']['rows'], 'ไม่มีรายการแหล่งอ้างอิง');

        $sheet->freezePane('A'.(count($data['metadata']) + 2));
        $this->configurePageSetup($sheet);
    }

    /**
     * @param array<string, mixed> $data
     */
    private function renderEsiSheet(Worksheet $sheet, array $data): void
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

        $nextRow = $this->renderColumnTable($sheet, $headerRow, $columns, $rows, 'ไม่มีข้อมูลระดับ ESI ในช่วงที่เลือก');

        // Apply subtle ESI color badges on column A
        $firstDataRow = $headerRow + 1;
        foreach ($rows as $offset => $values) {
            $r = $firstDataRow + $offset;
            $level = (int) ($values['esi_level'] ?? 0);
            $badge = self::ESI_BADGE_STYLES[$level] ?? self::ESI_BADGE_STYLES[0];
            $sheet->getStyle("A{$r}")->applyFromArray([
                'font' => ['bold' => true, 'color' => ['rgb' => $badge['font']]],
                'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => $badge['fill']]],
            ]);
        }

        if (!empty($data['footnote'])) {
            $sheet->mergeCells("A{$nextRow}:{$lastCol}{$nextRow}");
            $this->writeText($sheet, "A{$nextRow}", (string) $data['footnote']);
            $sheet->getStyle("A{$nextRow}")->getFont()->setItalic(true)->setSize(9)->getColor()->setRGB('475569');
            $sheet->getRowDimension($nextRow)->setRowHeight(20);
        }

        $sheet->freezePane("B{$firstDataRow}");
        if ($rows !== []) {
            $sheet->setAutoFilter("A{$headerRow}:{$lastCol}".($nextRow - 1));
        }
        $this->configurePageSetup($sheet);
    }

    /**
     * @param array<string, mixed> $data
     */
    private function renderFastTrackSheet(Worksheet $sheet, array $data): void
    {
        $ftColumns = $data['fast_track']['columns'];
        $lastCol = Coordinate::stringFromColumnIndex(count($ftColumns));
        $row = $this->writeTitle($sheet, $data['report_title'], $data['metadata'], $lastCol) + 1;

        $colIdx = 0;
        foreach ($ftColumns as [$label, $width, $format]) {
            $letter = Coordinate::stringFromColumnIndex(++$colIdx);
            $sheet->getColumnDimension($letter)->setWidth($width);
        }

        // Section 1: Fast Track Metrics
        $this->writeSectionBanner($sheet, $row++, 'ส่วนที่ 1: ตัวชี้วัด Fast Track (Stroke / STEMI / Sepsis)', $lastCol);
        $ftHeaderRow = $row;
        $row = $this->renderColumnTable($sheet, $row, $ftColumns, $data['fast_track']['rows'], 'ยังไม่พบบันทึก Fast Track ในช่วงที่เลือก');

        // Color-code the status column (last column)
        foreach ($data['fast_track']['rows'] as $offset => $values) {
            $r = $ftHeaderRow + 1 + $offset;
            $sev = $this->normalizeSeverity($values['severity'] ?? null) ?? 'neutral';
            $this->styleSeverityRange($sheet, "{$lastCol}{$r}", $sev, true);
        }
        $row++;

        // Section 2: Observe ≤ 240 min Summary
        $this->writeSectionBanner($sheet, $row++, 'ส่วนที่ 2: สรุปกลุ่มสังเกตอาการ Observe (เป้า ≤ 240 นาที / 4 ชั่วโมง)', $lastCol);
        $this->writeText($sheet, "A{$row}", 'ตัวชี้วัด Observe');
        $this->writeText($sheet, "B{$row}", 'ค่า');
        $this->writeText($sheet, "C{$row}", 'หน่วย');
        $sheet->mergeCells("D{$row}:{$lastCol}{$row}");
        $this->writeText($sheet, "D{$row}", 'หมายเหตุ');
        $this->styleHeader($sheet, $row++, $lastCol);

        $obsStart = $row;
        foreach ($data['observe']['rows'] as $idx => $item) {
            $this->writeText($sheet, "A{$row}", (string) $item['label']);
            if ($item['value'] !== null) {
                $this->writeNumber($sheet, "B{$row}", $item['value'], $item['format']);
                $sheet->getStyle("B{$row}")->getNumberFormat()->setFormatCode($item['format']);
                $sheet->getStyle("B{$row}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_RIGHT);
            } else {
                $this->writeText($sheet, "B{$row}", '—');
                $sheet->getStyle("B{$row}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
            }
            $this->writeText($sheet, "C{$row}", (string) ($item['unit'] ?? ''));
            $sheet->mergeCells("D{$row}:{$lastCol}{$row}");
            $this->writeText($sheet, "D{$row}", (string) ($item['note'] ?? '—'));
            if ($idx % 2 === 1) {
                $this->styleZebraRow($sheet, $row, $lastCol);
            }
            $row++;
        }
        $this->applyTableBorders($sheet, "A{$obsStart}:{$lastCol}".($row - 1));
        $row++;

        // Section 3: Rule-Based ER Bottleneck Insights
        $this->writeSectionBanner($sheet, $row++, 'ส่วนที่ 3: บทวิเคราะห์คอขวดและข้อเสนอแนะอัตโนมัติ (Rule-Based ER Insights)', $lastCol);
        $this->renderColumnTable($sheet, $row, $data['insights']['columns'], $data['insights']['rows'], 'ไม่พบประเด็นคอขวดสำคัญในช่วงวันที่เลือก');

        $sheet->freezePane('A'.(count($data['metadata']) + 2));
        $this->configurePageSetup($sheet);
    }

    /**
     * @param array<string, mixed> $data
     */
    private function renderDensitySheet(Worksheet $sheet, array $data): void
    {
        $shiftColumns = $data['shifts']['columns'];
        $lastCol = Coordinate::stringFromColumnIndex(count($shiftColumns));
        $row = $this->writeTitle($sheet, $data['report_title'], $data['metadata'], $lastCol) + 1;

        $colIdx = 0;
        foreach ($shiftColumns as [$label, $width, $format]) {
            $letter = Coordinate::stringFromColumnIndex(++$colIdx);
            $sheet->getColumnDimension($letter)->setWidth($width);
        }

        // Table 1: 3 Shifts summary
        $this->writeSectionBanner($sheet, $row++, 'ตารางที่ 1: สรุปภาระงานและระยะเวลารอคอยแยกตามเวร (เช้า / บ่าย / ดึก)', $lastCol);
        $shiftHeaderRow = $row;
        $row = $this->renderColumnTable($sheet, $row, $shiftColumns, $data['shifts']['rows'], 'ไม่มีข้อมูลเวรในช่วงที่เลือก');
        $row++;

        // Table 2: 24-Hour Density
        $this->writeSectionBanner($sheet, $row++, 'ตารางที่ 2: ความหนาแน่นและเวลารอคอยรายชั่วโมง (00:00–23:00 น.)', $lastCol);
        $hourHeaderRow = $row;
        $this->renderColumnTable($sheet, $row, $data['hours']['columns'], $data['hours']['rows'], 'ไม่มีข้อมูลรายชั่วโมงในช่วงที่เลือก');

        // Highlight peak hour row softly
        foreach ($data['hours']['rows'] as $offset => $values) {
            if (!empty($values['is_peak'])) {
                $r = $hourHeaderRow + 1 + $offset;
                $sheet->getStyle("A{$r}:F{$r}")->applyFromArray([
                    'font' => ['bold' => true, 'color' => ['rgb' => '0F2A5F']],
                    'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => 'EFF6FF']],
                ]);
            }
        }

        $sheet->freezePane('B'.($shiftHeaderRow + 1));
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
        string $emptyMessage
    ): int {
        $lastCol = Coordinate::stringFromColumnIndex(count($columns));
        $colIdx = 0;
        foreach ($columns as [$label, $width, $format]) {
            $letter = Coordinate::stringFromColumnIndex(++$colIdx);
            $this->writeText($sheet, $letter.$headerRow, $label);
        }
        $this->styleHeader($sheet, $headerRow, $lastCol);

        $firstDataRow = $headerRow + 1;
        if ($rows === []) {
            $sheet->mergeCells("A{$firstDataRow}:{$lastCol}{$firstDataRow}");
            $this->writeText($sheet, "A{$firstDataRow}", $emptyMessage);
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
                    $this->writeText($sheet, $cell, '—');
                    $sheet->getStyle($cell)->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
                    continue;
                }

                if ($format === null) {
                    $this->writeText($sheet, $cell, (string) $value);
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
     * @param list<string> $metadata
     */
    private function writeTitle(Worksheet $sheet, string $title, array $metadata, string $lastColumn): int
    {
        $lines = [$title, ...$metadata];
        foreach ($lines as $index => $text) {
            $row = $index + 1;
            $sheet->mergeCells("A{$row}:{$lastColumn}{$row}");
            $this->writeText($sheet, "A{$row}", $text);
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
        $this->writeText($sheet, "A{$row}", $title);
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

        $this->writeText($sheet, $cell, $style['label']);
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

    /**
     * Always emit text cells explicitly as TYPE_STRING with formula-injection prefix hardening.
     */
    private function writeText(Worksheet $sheet, string $cell, string $value): void
    {
        $sheet->setCellValueExplicit($cell, $this->sanitizeText($value), DataType::TYPE_STRING);
    }

    private function writeNumber(Worksheet $sheet, string $cell, mixed $value, string $format): void
    {
        $number = str_ends_with($format, '%') ? (float) $value / 100 : (float) $value;
        $sheet->setCellValueExplicit($cell, $number, DataType::TYPE_NUMERIC);
    }

    /**
     * Neutralize Excel formula injection prefixes (=, +, -, @, leading tab/CR) in text values.
     */
    private function sanitizeText(string $value): string
    {
        if ($value === '' || $value === '-') {
            return $value;
        }
        if (str_starts_with($value, "'")) {
            return $value;
        }
        if (preg_match('/^[\t\r ]*[=+\-@]/', $value) === 1) {
            return "'".$value;
        }

        return $value;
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

    /**
     * @param array<string, mixed> $metric
     */
    private function buildMetricNote(array $metric, string $mode): string
    {
        $parts = [];
        if (str_contains($mode, 'mean') && ($avg = $this->numericOrNull($metric['avg_min'] ?? null)) !== null) {
            $parts[] = 'เฉลี่ย '.number_format($avg, 2).' น.';
        }
        if (str_contains($mode, 'med') && ($med = $this->numericOrNull($metric['median_min'] ?? null)) !== null) {
            $parts[] = 'Med '.number_format($med, 2).' น.';
        }
        if (str_contains($mode, 'p90') && ($p90 = $this->numericOrNull($metric['p90_min'] ?? null)) !== null) {
            $parts[] = 'P90 '.number_format($p90, 2).' น.';
        }
        if (($missing = (int) ($metric['missing_count'] ?? 0)) > 0) {
            $parts[] = 'ขาดเวลา '.number_format($missing).' ราย';
        }

        return $parts !== [] ? implode(' | ', $parts) : '—';
    }

    /**
     * @param array<string, mixed> $metric
     */
    private function buildStageKpiNote(array $metric, int $targetMin, int $fallbackCount): string
    {
        $parts = [];
        if (($passPct = $this->numericOrNull($metric['pass_pct'] ?? null)) !== null) {
            $parts[] = sprintf('ผ่าน ≤%d น. %.2f%%', $targetMin, $passPct);
        }
        if (($med = $this->numericOrNull($metric['median_min'] ?? null)) !== null) {
            $parts[] = 'Med '.number_format($med, 2).' น.';
        }
        if (($p90 = $this->numericOrNull($metric['p90_min'] ?? null)) !== null) {
            $parts[] = 'P90 '.number_format($p90, 2).' น.';
        }
        if ($fallbackCount > 0) {
            $parts[] = 'Fallback '.number_format($fallbackCount).' ราย';
        }
        if (($missing = (int) ($metric['missing_count'] ?? 0)) > 0) {
            $parts[] = 'ขาดเวลา '.number_format($missing).' ราย';
        }

        return $parts !== [] ? implode(' | ', $parts) : '—';
    }

    /**
     * @param array<string, mixed> $totalLos
     */
    private function buildLosKpiNote(array $totalLos, int $fallbackLeave): string
    {
        $parts = [];
        if (isset($totalLos['pass_count'])) {
            $parts[] = 'ผ่าน '.number_format((int) $totalLos['pass_count']).' ราย';
        }
        if (isset($totalLos['over_count'])) {
            $parts[] = 'เกิน 120 น. '.number_format((int) $totalLos['over_count']).' ราย';
        }
        if ($fallbackLeave > 0) {
            $parts[] = 'Fallback '.number_format($fallbackLeave).' ราย';
        }
        if (($missing = (int) ($totalLos['missing_count'] ?? 0)) > 0) {
            $parts[] = 'ขาดเวลา '.number_format($missing).' ราย';
        }

        return $parts !== [] ? implode(' | ', $parts) : '—';
    }

    /**
     * @param array<string, mixed> $observe
     */
    private function buildObserveKpiNote(array $observe): string
    {
        $total = (int) ($observe['total_count'] ?? 0);
        if ($total <= 0) {
            return 'ไม่มีเคส Observe ในช่วงที่เลือก';
        }
        $parts = ['รวม '.number_format($total).' Visit'];
        if (isset($observe['over_count'])) {
            $parts[] = 'เกิน 4 ชม. '.number_format((int) $observe['over_count']).' ราย';
        }
        if (($missing = (int) ($observe['missing_count'] ?? 0)) > 0) {
            $parts[] = 'ขาดเวลา '.number_format($missing).' ราย';
        }

        return implode(' | ', $parts);
    }

    private function pctSeverity(?float $pct): ?string
    {
        if ($pct === null) {
            return null;
        }
        if ($pct >= 80.0) {
            return 'ok';
        }
        if ($pct >= 60.0) {
            return 'warn';
        }

        return 'critical';
    }

    private function timeSeverity(?float $avgMin, float $okLimit, float $warnLimit): ?string
    {
        if ($avgMin === null) {
            return null;
        }
        if ($avgMin <= $okLimit) {
            return 'ok';
        }
        if ($avgMin <= $warnLimit) {
            return 'warn';
        }

        return 'critical';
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
