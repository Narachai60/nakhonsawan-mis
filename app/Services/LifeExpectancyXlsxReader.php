<?php

namespace App\Services;

use Illuminate\Validation\ValidationException;

/** Read template cell values only. No styles, drawings, formula evaluation or external relationships. */
class LifeExpectancyXlsxReader
{
    private const SHEETS = ['ข้อมูลรายปี', 'ประชากรและการตาย', 'เกิดตายรายเดือน', 'สถานะสุขภาพ'];
    private const XML_NAMESPACES = ['http://schemas.openxmlformats.org/spreadsheetml/2006/main', 'http://purl.oclc.org/ooxml/spreadsheetml/main'];

    public function read(string $path): array
    {
        if (!class_exists(\ZipArchive::class)) $this->fail('เซิร์ฟเวอร์ยังไม่เปิด PHP extension zip กรุณาให้ผู้ดูแลเปิดสำหรับ PHP ที่ใช้หน้าเว็บ');
        if (!class_exists(\DOMDocument::class)) $this->fail('เซิร์ฟเวอร์ยังไม่เปิด PHP extension dom/xml กรุณาให้ผู้ดูแลเปิดสำหรับ PHP ที่ใช้หน้าเว็บ');
        $zip = new \ZipArchive;
        if ($zip->open($path) !== true) $this->fail('เปิดไฟล์ .xlsx ไม่ได้ ไฟล์อาจเสียหายหรือไม่ใช่ Excel ชนิด .xlsx');
        try {
            if ($zip->numFiles > 1000) $this->fail('ไฟล์มีรายการภายในมากเกินกำหนด');
            $bytes = 0; $names = [];
            for ($i = 0; $i < $zip->numFiles; $i++) {
                $stat = $zip->statIndex($i);
                if (!$stat || isset($names[$stat['name']])) $this->fail('โครงสร้างไฟล์ Excel มีรายการซ้ำหรือไม่สมบูรณ์');
                $names[$stat['name']] = true; $bytes += $stat['size'];
                if ($bytes > 20000000) $this->fail('ไฟล์หลังคลายขนาดใหญ่เกิน 20 MB');
            }
            $rootRelations = $this->relations($zip, '_rels/.rels'); $workbookPath = null;
            foreach ($rootRelations as $relation) if (str_ends_with($relation['type'], '/officeDocument')) {
                if ($workbookPath !== null) $this->fail('ไฟล์มีสมุดงานหลักซ้ำ');
                $workbookPath = $this->target('', $relation);
            }
            if ($workbookPath === null) $this->fail('ไม่พบสมุดงาน Excel ภายในไฟล์ กรุณาใช้เทมเพลต .xlsx');
            $base = dirname($workbookPath); if ($base === '.') $base = '';
            $relations = $this->relations($zip, ($base === '' ? '' : $base.'/').'_rels/'.basename($workbookPath).'.rels');
            $strings = [];
            foreach ($relations as $relation) if (str_ends_with($relation['type'], '/sharedStrings')) {
                $doc = $this->xml($zip, $this->target($base, $relation));
                if ($doc->documentElement->localName !== 'sst') $this->fail('โครงสร้างข้อความใน Excel ไม่ถูกต้อง');
                $xpath = new \DOMXPath($doc);
                foreach ($xpath->query('/*[local-name()="sst"]/*[local-name()="si"]') as $item) {
                    if (count($strings) >= 50000) $this->fail('ไฟล์มีข้อความมากเกินขนาดเทมเพลต');
                    $strings[] = $this->text($item);
                }
            }
            $doc = $this->xml($zip, $workbookPath);
            if ($doc->documentElement->localName !== 'workbook' || !in_array($doc->documentElement->namespaceURI, self::XML_NAMESPACES, true)) $this->fail('รูปแบบสมุดงานไม่รองรับ กรุณาบันทึกเป็น .xlsx จากเทมเพลต');
            $xpath = new \DOMXPath($doc); $sheets = [];
            foreach ($xpath->query('/*[local-name()="workbook"]/*[local-name()="sheets"]/*[local-name()="sheet"]') as $item) {
                $name = $item->getAttribute('name');
                if (!in_array($name, self::SHEETS, true)) continue;
                if (isset($sheets[$name])) $this->fail('มีชื่อชีตเทมเพลตซ้ำ');
                $ids = $xpath->query('@*[local-name()="id"]', $item);
                $id = $ids->length === 1 ? $ids->item(0)->nodeValue : '';
                $relation = $relations[$id] ?? null;
                if (!$relation || !str_ends_with($relation['type'], '/worksheet')) $this->fail('ไม่พบข้อมูลของชีตเทมเพลต กรุณาบันทึกไฟล์ .xlsx ใหม่');
                $sheets[$name] = $this->sheet($zip, $this->target($base, $relation), $name, $strings);
            }
            return $sheets;
        } catch (ValidationException $e) {
            throw $e;
        } catch (\Throwable $e) {
            // Diagnostics identify the failing code without recording uploaded cell contents or filenames.
            \Illuminate\Support\Facades\Log::warning('LE-XLSX-READ', ['exception_class' => get_class($e), 'file' => basename($e->getFile()), 'line' => $e->getLine(), 'php' => PHP_VERSION]);
            $this->fail('ตัวนำเข้าพบข้อผิดพลาด กรุณาแจ้งผู้ดูแลพร้อมรหัส LE-XLSX-READ เพื่อตรวจบันทึกระบบ');
        } finally { $zip->close(); }
    }

    private function relations(\ZipArchive $zip, string $path): array
    {
        $doc = $this->xml($zip, $path); $xpath = new \DOMXPath($doc); $result = [];
        if ($doc->documentElement->localName !== 'Relationships') $this->fail('โครงสร้างการเชื่อมชีต Excel ไม่ถูกต้อง');
        foreach ($xpath->query('/*[local-name()="Relationships"]/*[local-name()="Relationship"]') as $item) {
            $id = $item->getAttribute('Id');
            if ($id === '' || isset($result[$id])) $this->fail('รหัสเชื่อมชีต Excel ไม่ถูกต้องหรือซ้ำ');
            $result[$id] = ['type' => $item->getAttribute('Type'), 'target' => $item->getAttribute('Target'), 'external' => strcasecmp($item->getAttribute('TargetMode'), 'External') === 0];
        }
        return $result;
    }

    private function target(string $base, array $relation): string
    {
        $target = rawurldecode($relation['target']);
        if ($relation['external'] || $target === '' || strpbrk($target, "\\:\0?#") !== false) $this->fail('ไฟล์เทมเพลตต้องเก็บข้อมูลภายใน .xlsx ไม่เชื่อมข้อมูลภายนอก');
        $path = str_starts_with($target, '/') ? substr($target, 1) : ($base === '' ? '' : $base.'/').$target;
        $parts = [];
        foreach (explode('/', $path) as $part) {
            if ($part === '' || $part === '.') continue;
            if ($part === '..') { if (!$parts) $this->fail('ตำแหน่งชีต Excel อยู่นอกสมุดงาน'); array_pop($parts); }
            else $parts[] = $part;
        }
        if (!$parts) $this->fail('ไม่พบตำแหน่งชีต Excel');
        return implode('/', $parts);
    }

    private function xml(\ZipArchive $zip, string $path): \DOMDocument
    {
        $xml = $zip->getFromName($path);
        if ($xml === false || $xml === '') $this->fail('โครงสร้างไฟล์ Excel ไม่ครบ กรุณาบันทึกเป็น .xlsx ใหม่จากเทมเพลต');
        if (strlen($xml) > 2000000) $this->fail('ข้อมูลภายในชีต Excel ใหญ่เกินขนาดเทมเพลต (XML สูงสุด 2 MB ต่อส่วน)');
        $previous = libxml_use_internal_errors(true);
        try {
            $doc = new \DOMDocument; $doc->resolveExternals = false; $doc->substituteEntities = false; $doc->validateOnParse = false;
            if (!$doc->loadXML($xml, LIBXML_NONET | LIBXML_COMPACT) || $doc->doctype !== null) $this->fail('โครงสร้าง XML ใน Excel ไม่ถูกต้องหรือมี DTD ที่ไม่รองรับ');
            return $doc;
        } finally { libxml_clear_errors(); libxml_use_internal_errors($previous); }
    }

    private function text(\DOMNode $node): string
    {
        $xpath = new \DOMXPath($node->ownerDocument); $text = '';
        // Rich-text runs are concatenated; phonetic annotations are not cell values.
        foreach ($xpath->query('./*[local-name()="t"] | ./*[local-name()="r"]/*[local-name()="t"]', $node) as $part) $text .= $part->textContent;
        return $text;
    }

    private function sheet(\ZipArchive $zip, string $path, string $name, array $strings): array
    {
        $doc = $this->xml($zip, $path);
        if ($doc->documentElement->localName !== 'worksheet' || !in_array($doc->documentElement->namespaceURI, self::XML_NAMESPACES, true)) $this->fail('รูปแบบชีต Excel ไม่ถูกต้อง');
        $xpath = new \DOMXPath($doc); $result = ['title' => $name, 'last_row' => 0, 'cells' => []]; $seen = []; $count = 0;
        foreach ($xpath->query('/*[local-name()="worksheet"]/*[local-name()="sheetData"]/*[local-name()="row"]/*[local-name()="c"]') as $cell) {
            if (++$count > 10000) $this->fail('ชีตมีจำนวนเซลล์มากเกินขนาดเทมเพลต');
            $address = $cell->getAttribute('r');
            if (!preg_match('/^[A-Z]{1,3}([1-9][0-9]{0,6})$/D', $address, $match) || (int) $match[1] > 1048576 || isset($seen[$address])) $this->fail('ตำแหน่งเซลล์ใน Excel ไม่ถูกต้องหรือซ้ำ');
            $seen[$address] = true;
            $type = $cell->getAttribute('t'); $formula = false; $raw = null; $inline = null;
            foreach ($cell->childNodes as $child) {
                if ($child->localName === 'f') $formula = true;
                if ($child->localName === 'v') $raw = $child->textContent;
                if ($child->localName === 'is') $inline = $child;
            }
            $value = $raw;
            if ($type === 's' && $raw !== null) {
                if (!ctype_digit($raw) || !array_key_exists((int) $raw, $strings)) $this->fail('ดัชนีข้อความใน Excel ไม่ถูกต้อง');
                $value = $strings[(int) $raw];
            } elseif ($type === 'inlineStr') $value = $inline ? $this->text($inline) : null;
            elseif (($type === '' || $type === 'n') && $raw !== null && is_numeric($raw)) {
                $number = (float) $raw;
                $value = is_finite($number) && floor($number) === $number && abs($number) < PHP_INT_MAX ? (int) $number : $number;
            }
            if (!$formula && ($value === null || $value === '')) continue;
            $result['last_row'] = max($result['last_row'], (int) $match[1]);
            if ($result['last_row'] > 1000) $this->fail('มีแถวข้อมูลมากเกินขนาดเทมเพลต (สูงสุด 1,000 แถวต่อชีต)');
            $result['cells'][$address] = ['value' => $value, 'formula' => $formula, 'error' => $type === 'e', 'boolean' => $type === 'b'];
        }
        return $result;
    }

    private function fail(string $message): void { throw ValidationException::withMessages(['workbook' => $message]); }
}
