<?php

namespace App\Services;

use Carbon\CarbonImmutable;
use DOMDocument;
use DOMElement;
use DOMXPath;
use UnexpectedValueException;

class CmiReportParser
{
    private const MONTHS = ['ม.ค.' => 1, 'ก.พ.' => 2, 'มี.ค.' => 3, 'เม.ย.' => 4, 'พ.ค.' => 5, 'มิ.ย.' => 6,
        'ก.ค.' => 7, 'ส.ค.' => 8, 'ก.ย.' => 9, 'ต.ค.' => 10, 'พ.ย.' => 11, 'ธ.ค.' => 12];
    private const FIELDS = [1 => 'submitted', 2 => 'isolate_hrc', 3 => 'ungroupable', 4 => 'zero_rw', 5 => 'calculated',
        6 => 'bed_days', 7 => 'occupancy', 8 => 'adjrw', 9 => 'cmi', 10 => 'target', 11 => 'or_count',
        12 => 'or_cmi', 13 => 'non_or_count', 14 => 'non_or_cmi'];
    private const INTEGER_FIELDS = ['submitted', 'isolate_hrc', 'ungroupable', 'zero_rw', 'calculated', 'bed_days', 'or_count', 'non_or_count'];

    public function parse(string $html, int $fiscalYear, string $hospitalCode): array
    {
        if ($html === '' || strlen($html) > 2 * 1024 * 1024) $this->invalid();
        $doc = new DOMDocument;
        $previous = libxml_use_internal_errors(true);
        try {
            $loaded = $doc->loadHTML('<?xml encoding="utf-8"?>'.$html, LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING);
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($previous);
        }
        if (!$loaded) $this->invalid();
        $xp = new DOMXPath($doc);
        $heading = '';
        foreach ($xp->query('//h4') as $node) {
            $text = $this->text($node->textContent);
            if (str_contains($text, 'สรุปผลการส่งข้อมูล')) $heading = $text;
        }
        if (!preg_match('/\('.preg_quote($hospitalCode, '/').'\)/u', $heading)) $this->invalid();
        $publicText = '';
        foreach ($xp->query('//text()[not(ancestor::script) and not(ancestor::style)]') as $node) $publicText .= ' '.$node->textContent;
        $publicText = $this->text($publicText);
        if (!preg_match('/ระดับบริการ:\s*([A-Za-z0-9]+)\s*จำนวนเตียง\s*([\d,]+)\s*เตียง/u', $publicText, $meta)) $this->invalid();
        $table = $xp->query('//table[contains(concat(" ", normalize-space(@class), " "), " kv-grid-table ")]');
        if ($table->length !== 1) $this->invalid();
        $table = $table->item(0);
        // Validate semantics, not just the number/order of cells, before importing a changed source page.
        foreach ([1 => 'ส่ง', 5 => 'คำนวณ', 6 => 'รวม', 7 => 'ครองเตียง', 8 => 'AdjRW', 9 => 'CMI', 10 => 'เกณฑ์', 15 => 'ส่งข้อมูล'] as $seq => $name) {
            $header = $xp->query('.//thead//th[@data-col-seq="'.$seq.'"]', $table);
            if ($header->length !== 1 || $this->text($header->item(0)->textContent) !== $name) $this->invalid();
        }
        $months = [];
        $latest = null;
        $latestLabel = null;
        foreach ($xp->query('./tbody[not(contains(@class,"kv-page-summary-container"))]/tr', $table) as $tr) {
            if ($xp->query('./td/div[contains(@class,"empty")]', $tr)->length) continue;
            $cells = [];
            foreach ($xp->query('./td', $tr) as $cell) {
                $seq = $cell->getAttribute('data-col-seq');
                if (!ctype_digit($seq) || isset($cells[(int) $seq])) $this->invalid();
                $cells[(int) $seq] = $this->text($cell->textContent);
            }
            if (count($cells) !== 16 || array_diff(range(0, 15), array_keys($cells))) $this->invalid();
            [$month, $year, $label] = $this->month($cells[0], $fiscalYear);
            $key = sprintf('%04d-%02d', $year, $month);
            if (isset($months[$key])) $this->invalid();
            $submittedAt = $this->timestamp($cells[15]);
            $months[$key] = ['key' => $key, 'month' => $month, 'year' => $year, 'label' => $label,
                'order' => ($month + 2) % 12, 'submitted_at' => $submittedAt, 'submitted_label' => $cells[15]] + $this->metrics($cells);
            if ($submittedAt !== null && ($latest === null || $submittedAt > $latest)) {
                $latest = $submittedAt;
                $latestLabel = $cells[15];
            }
        }
        $totals = null;
        if ($months) {
            $footer = $xp->query('./tbody[contains(@class,"kv-page-summary-container")]/tr', $table);
            if ($footer->length !== 1) $this->invalid();
            $cells = [];
            foreach ($xp->query('./td', $footer->item(0)) as $cell) $cells[] = $this->text($cell->textContent);
            if (count($cells) !== 16 || $cells[0] !== 'รวม') $this->invalid();
            $totals = $this->metrics($cells);
            foreach (self::INTEGER_FIELDS as $field) {
                if (array_sum(array_column($months, $field)) !== $totals[$field]) $this->invalid();
            }
            $adjrwValues = array_column($months, 'adjrw');
            if (!in_array(null, $adjrwValues, true) && $totals['adjrw'] !== null && abs(array_sum($adjrwValues) - $totals['adjrw']) > count($months) * .011) $this->invalid();
        } else {
            if (!$xp->query('.//div[contains(@class,"empty")]', $table)->length) $this->invalid();
        }
        uasort($months, fn ($a, $b) => $a['order'] <=> $b['order']);
        preg_match('/DRG\s+Grouper\s+Version\s+([\d.]+)/i', $publicText, $grouper);
        return [
            'hospital' => ['code' => $hospitalCode, 'name' => config('cmi.hospital_name', 'โรงพยาบาลแม่วงก์'), 'level' => $meta[1], 'beds' => (int) str_replace(',', '', $meta[2])],
            'fiscal_year' => $fiscalYear, 'period_start' => ($fiscalYear - 544).'-10-01', 'period_end' => ($fiscalYear - 543).'-09-30',
            'has_data' => count($months) > 0, 'months' => array_values($months), 'totals' => $totals,
            'source' => ['name' => 'CMI@MoPH', 'url' => CmiSource::INDEX_URL,
                'latest_submission_at' => $latest, 'latest_submission_label' => $latestLabel, 'grouper_version' => $grouper[1] ?? null],
        ];
    }

    private function metrics(array $cells): array
    {
        $result = [];
        foreach (self::FIELDS as $seq => $field) {
            $value = $cells[$seq];
            $integer = in_array($field, self::INTEGER_FIELDS, true);
            if (!$integer && in_array($value, ['', '-', '–', '—', 'N/A'], true)) { $result[$field] = null; continue; }
            if (!preg_match('/^(?:\d+|\d{1,3}(?:,\d{3})+)(?:\.\d+)?$/D', $value)) $this->invalid();
            $number = str_replace(',', '', $value);
            if ($integer && str_contains($number, '.')) $this->invalid();
            if (!is_finite((float) $number) || (float) $number > PHP_INT_MAX) $this->invalid();
            $result[$field] = $integer ? (int) $number : (float) $number;
        }
        return $result;
    }

    private function month(string $text, int $fy): array
    {
        foreach (self::MONTHS as $label => $month) {
            if (preg_match('/^'.preg_quote($label, '/').'\s*(\d{2}|\d{4})$/u', $text, $match)) {
                $yearBe = $fy - ($month >= 10 ? 1 : 0);
                if ((int) $match[1] !== ($yearBe % 100) && (int) $match[1] !== $yearBe) $this->invalid();
                return [$month, $yearBe - 543, $label.' '.$yearBe];
            }
        }
        $this->invalid();
    }

    private function timestamp(string $value): ?string
    {
        if (in_array($value, ['', '-', '–', '—'], true)) return null;
        if (!preg_match('/^(\d{1,2})\s+(\S+)\s+(\d{4})\s+\((\d{2}):(\d{2})\)$/u', $value, $m) || !isset(self::MONTHS[$m[2]])) $this->invalid();
        $year = (int) $m[3] - 543;
        $month = self::MONTHS[$m[2]];
        if (!checkdate($month, (int) $m[1], $year) || (int) $m[4] > 23 || (int) $m[5] > 59) $this->invalid();
        return CarbonImmutable::create($year, $month, (int) $m[1], (int) $m[4], (int) $m[5], 0, 'Asia/Bangkok')->toIso8601String();
    }

    private function text(string $text): string
    {
        $text = preg_replace('/&nbsp;?/u', ' ', $text);
        return trim(preg_replace('/[\s\x{00a0}]+/u', ' ', html_entity_decode($text, ENT_QUOTES | ENT_HTML5, 'UTF-8')));
    }

    private function invalid(): void
    {
        throw new UnexpectedValueException('CMI source report structure or aggregate validation failed.');
    }
}
