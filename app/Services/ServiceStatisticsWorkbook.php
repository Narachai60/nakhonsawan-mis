<?php

namespace App\Services;

use Carbon\CarbonImmutable;
use DateTimeImmutable;
use DateTimeZone;
use DOMDocument;
use DOMElement;
use DOMXPath;
use RuntimeException;
use ZipArchive;

class ServiceStatisticsWorkbook
{
    private const NS = 'http://schemas.openxmlformats.org/spreadsheetml/2006/main';

    public function write(array $payload, string $path): void
    {
        $template = config('service_statistics.template', resource_path('templates/service-statistics-v1.xlsx'));
        if (!is_file($template) || !copy($template, $path)) {
            throw new RuntimeException('Service statistics Excel template unavailable.');
        }
        $zip = new ZipArchive;
        if ($zip->open($path) !== true) {
            throw new RuntimeException('Cannot open service statistics workbook.');
        }
        try {
            $t = $payload['data']['totals'];
            $snapshot = CarbonImmutable::parse($payload['generated_at'])->setTimezone('Asia/Bangkok')->format('Y-m-d H:i:s');
            [$doc, $xpath] = $this->sheet($zip, 1);
            $values = [
                'B4' => $this->excelDate($payload['start_date']), 'B5' => $this->excelDate($payload['end_date']),
                'B6' => $snapshot, 'B7' => $payload['data']['days'],
                'B10' => $t['opd_visits'], 'B11' => $t['opd_persons'], 'B12' => $t['ipd_visits'],
                'B13' => $t['ipd_persons'], 'B14' => $t['combined_persons'], 'B15' => $t['overlap_persons'],
                'B16' => $t['combined_visits'], 'B27' => $t['missing_hn'],
            ];
            foreach ($values as $address => $value) {
                $cell = $xpath->query('//s:sheetData/s:row/s:c[@r="'.$address.'"]')->item(0);
                if (!$cell instanceof DOMElement) throw new RuntimeException('Statistics template cell missing.');
                $this->setCell($cell, $value);
            }
            $this->saveSheet($zip, $doc, 1);

            foreach (['quarter' => 2, 'month' => 3, 'year' => 4] as $grain => $id) {
                [$doc, $xpath] = $this->sheet($zip, $id);
                $sheetData = $xpath->query('//s:sheetData')->item(0);
                $pattern = $xpath->query('//s:row[@r="7"]')->item(0)->cloneNode(true);
                $totalPattern = $xpath->query('//s:row[@r="8"]')->item(0)->cloneNode(true);
                $notePattern = $xpath->query('//s:row[@r="10"]')->item(0)->cloneNode(true);
                foreach (iterator_to_array($sheetData->childNodes) as $row) {
                    if ($row instanceof DOMElement && (int) $row->getAttribute('r') >= 7) $sheetData->removeChild($row);
                }
                $r = 7;
                foreach ($payload['data']['series'][$grain] as $item) {
                    $label = $grain === 'quarter' ? 'Q'.$item['q'].' / '.$item['fy_be']
                        : ($grain === 'year' ? 'ปีงบฯ '.$item['fy_be'] : substr($item['period_start'], 0, 7));
                    $row = $this->row($pattern, $r++, [
                        $item['fy_be'], $grain === 'quarter' ? $item['q'] : null, $label,
                        $this->excelDate($item['covered_start']), $this->excelDate($item['covered_end']), $item['partial'] ? 'ใช่' : 'ไม่',
                        $item['opd_persons'], $item['opd_visits'], $item['ipd_persons'], $item['ipd_visits'], $item['combined_persons'],
                    ]);
                    $sheetData->appendChild($row);
                }
                $lastDataRow = $r - 1;
                $sheetData->appendChild($this->row($totalPattern, $r++, [
                    'รวมทั้งช่วงวันที่', null, 'นับคนไม่ซ้ำทั้งช่วง', $this->excelDate($payload['start_date']), $this->excelDate($payload['end_date']), null,
                    $t['opd_persons'], $t['opd_visits'], $t['ipd_persons'], $t['ipd_visits'], $t['combined_persons'],
                ]));
                $sheetData->appendChild($this->row($notePattern, ++$r, ['ยอดคนรวมคำนวณแยกจากทั้งช่วงวันที่ ไม่ใช่ผลบวกคนรายช่วง']));
                foreach (['B3' => $this->excelDate($payload['start_date']), 'E3' => $this->excelDate($payload['end_date']), 'B4' => $snapshot] as $address => $value) {
                    $this->setCell($xpath->query('//s:c[@r="'.$address.'"]')->item(0), $value);
                }
                $dimension = $xpath->query('//s:dimension')->item(0);
                if ($dimension) $dimension->setAttribute('ref', 'A1:K'.$r);
                $filter = $doc->createElementNS(self::NS, 'autoFilter');
                $filter->setAttribute('ref', 'A6:K'.$lastDataRow);
                $sheetData->parentNode->insertBefore($filter, $sheetData->nextSibling);
                $this->saveSheet($zip, $doc, $id);
            }
        } finally {
            $zip->close();
        }
    }

    private function sheet(ZipArchive $zip, int $id): array
    {
        $xml = $zip->getFromName('xl/worksheets/sheet'.$id.'.xml');
        $doc = new DOMDocument;
        if ($xml === false || !$doc->loadXML($xml, LIBXML_NONET)) {
            throw new RuntimeException('Invalid statistics workbook template.');
        }
        $xpath = new DOMXPath($doc);
        $xpath->registerNamespace('s', self::NS);
        return [$doc, $xpath];
    }

    private function row(DOMElement $pattern, int $number, array $values): DOMElement
    {
        $row = $pattern->cloneNode(true);
        $row->setAttribute('r', (string) $number);
        foreach ($row->getElementsByTagNameNS(self::NS, 'c') as $cell) {
            $col = preg_replace('/\d+/', '', $cell->getAttribute('r'));
            $cell->setAttribute('r', $col.$number);
            $index = 0;
            foreach (str_split($col) as $letter) $index = $index * 26 + ord($letter) - 64;
            $this->setCell($cell, $values[$index - 1] ?? null);
        }
        return $row;
    }

    private function setCell(DOMElement $cell, $value): void
    {
        while ($cell->firstChild) $cell->removeChild($cell->firstChild);
        $cell->removeAttribute('t');
        if ($value === null) return;
        $doc = $cell->ownerDocument;
        if (is_int($value) || is_float($value)) {
            $cell->setAttribute('t', 'n');
            $cell->appendChild($doc->createElementNS(self::NS, 'v', (string) $value));
        } else {
            // Literal text cells prevent Excel from interpreting text as a formula.
            $cell->setAttribute('t', 'inlineStr');
            $text = $doc->createElementNS(self::NS, 't');
            $text->setAttribute('xml:space', 'preserve');
            $text->appendChild($doc->createTextNode((string) $value));
            $inline = $doc->createElementNS(self::NS, 'is');
            $inline->appendChild($text);
            $cell->appendChild($inline);
        }
    }

    private function excelDate(string $value): int
    {
        $timezone = new DateTimeZone('UTC');
        $date = new DateTimeImmutable($value, $timezone);
        $epoch = new DateTimeImmutable('1899-12-31', $timezone);
        // Excel's date system includes the fictitious 1900-02-29.
        return (int) $epoch->diff($date)->format('%r%a') + ($value >= '1900-03-01' ? 1 : 0);
    }

    private function saveSheet(ZipArchive $zip, DOMDocument $doc, int $id): void
    {
        if (!$zip->addFromString('xl/worksheets/sheet'.$id.'.xml', $doc->saveXML())) {
            throw new RuntimeException('Cannot write service statistics worksheet.');
        }
    }
}
