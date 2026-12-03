<?php

namespace App\Services;

use Carbon\Carbon;
use RuntimeException;
use SimpleXMLElement;
use ZipArchive;

class SheetsXlsxReader
{
    /**
     * Read all sheets from an .xlsx file into [sheetName => list<array<string, mixed>>].
     *
     * @return array<string, list<array<string, mixed>>>
     */
    public function read(string $path): array
    {
        if (! is_file($path)) {
            throw new RuntimeException("File tidak ditemukan: {$path}");
        }

        $zip = new ZipArchive;
        if ($zip->open($path) !== true) {
            throw new RuntimeException("Gagal membuka file XLSX: {$path}");
        }

        try {
            $sharedStrings = $this->readSharedStrings($zip);
            $sheetPaths = $this->resolveSheetPaths($zip);

            $result = [];
            foreach ($sheetPaths as $sheetName => $xmlPath) {
                $xml = $zip->getFromName($xmlPath);
                if ($xml === false) {
                    continue;
                }
                $result[$sheetName] = $this->parseWorksheet($xml, $sharedStrings);
            }

            return $result;
        } finally {
            $zip->close();
        }
    }

    /**
     * Read raw rows (header + rows as indexed arrays) for column-based sheets like Pengaturan.
     *
     * @return array<string, list<list<mixed>>>
     */
    public function readRaw(string $path): array
    {
        if (! is_file($path)) {
            throw new RuntimeException("File tidak ditemukan: {$path}");
        }

        $zip = new ZipArchive;
        if ($zip->open($path) !== true) {
            throw new RuntimeException("Gagal membuka file XLSX: {$path}");
        }

        try {
            $sharedStrings = $this->readSharedStrings($zip);
            $sheetPaths = $this->resolveSheetPaths($zip);

            $result = [];
            foreach ($sheetPaths as $sheetName => $xmlPath) {
                $xml = $zip->getFromName($xmlPath);
                if ($xml === false) {
                    continue;
                }
                $result[$sheetName] = $this->parseWorksheetRaw($xml, $sharedStrings);
            }

            return $result;
        } finally {
            $zip->close();
        }
    }

    public static function parseDate(mixed $value): ?string
    {
        if ($value === null || $value === '') {
            return null;
        }

        if (is_numeric($value)) {
            $serial = (float) $value;
            if ($serial > 20000 && $serial < 80000) {
                // Excel epoch: 1899-12-30
                return Carbon::create(1899, 12, 30, 0, 0, 0, 'Asia/Jakarta')
                    ->addDays((int) floor($serial))
                    ->toDateString();
            }
        }

        $str = trim((string) $value);
        if ($str === '' || $str === '-') {
            return null;
        }

        if (preg_match('/^(\d{4})-(\d{2})-(\d{2})/', $str, $m)) {
            return "{$m[1]}-{$m[2]}-{$m[3]}";
        }

        if (preg_match('/^(\d{1,2})[\/\-](\d{1,2})[\/\-](\d{4})$/', $str, $m)) {
            return sprintf('%04d-%02d-%02d', (int) $m[3], (int) $m[2], (int) $m[1]);
        }

        try {
            return Carbon::parse($str, 'Asia/Jakarta')->toDateString();
        } catch (\Throwable) {
            return null;
        }
    }

    public static function parseInt(mixed $value): int
    {
        if ($value === null || $value === '') {
            return 0;
        }
        if (is_int($value) || is_float($value)) {
            return (int) round($value);
        }

        $trimmed = trim((string) $value);
        if ($trimmed === '' || $trimmed === '-') {
            return 0;
        }

        // Standard numeric strings including Excel scientific notation (e.g. 1.47E+7, 5369447.0)
        if (is_numeric($trimmed)) {
            return (int) round((float) $trimmed);
        }

        $clean = preg_replace('/[^\d\-,.]/', '', $trimmed) ?? '';
        if ($clean === '' || $clean === '-') {
            return 0;
        }

        // Indonesian thousands separator format like 1.500.000
        if (preg_match('/^-?\d{1,3}(\.\d{3})+$/', $clean)) {
            $clean = str_replace('.', '', $clean);
        } elseif (str_contains($clean, ',') && ! str_contains($clean, '.')) {
            $clean = str_replace(',', '.', $clean);
        }

        return (int) round((float) $clean);
    }

    public static function parseFloat(mixed $value): float
    {
        if ($value === null || $value === '') {
            return 0.0;
        }
        if (is_int($value) || is_float($value)) {
            return (float) $value;
        }

        $trimmed = trim((string) $value);
        if ($trimmed === '' || $trimmed === '-') {
            return 0.0;
        }

        if (is_numeric($trimmed)) {
            return (float) $trimmed;
        }

        $clean = preg_replace('/[^\d\-,.]/', '', $trimmed) ?? '';
        if ($clean === '' || $clean === '-') {
            return 0.0;
        }

        if (preg_match('/^-?\d{1,3}(\.\d{3})+(,\d+)?$/', $clean)) {
            $clean = str_replace('.', '', $clean);
            $clean = str_replace(',', '.', $clean);
        } elseif (str_contains($clean, ',') && ! str_contains($clean, '.')) {
            $clean = str_replace(',', '.', $clean);
        }

        return (float) $clean;
    }

    /**
     * @return list<string>
     */
    private function readSharedStrings(ZipArchive $zip): array
    {
        $xml = $zip->getFromName('xl/sharedStrings.xml');
        if ($xml === false) {
            return [];
        }

        $doc = new SimpleXMLElement($xml);
        $strings = [];
        foreach ($doc->si as $si) {
            if (isset($si->t)) {
                $strings[] = (string) $si->t;
            } else {
                $text = '';
                foreach ($si->r as $run) {
                    $text .= (string) $run->t;
                }
                $strings[] = $text;
            }
        }

        return $strings;
    }

    /**
     * @return array<string, string>
     */
    private function resolveSheetPaths(ZipArchive $zip): array
    {
        $wbXml = $zip->getFromName('xl/workbook.xml');
        $relsXml = $zip->getFromName('xl/_rels/workbook.xml.rels');

        if ($wbXml === false || $relsXml === false) {
            throw new RuntimeException('Struktur file XLSX tidak valid (workbook.xml tidak ditemukan).');
        }

        $relsDoc = new SimpleXMLElement($relsXml);
        $relMap = [];
        foreach ($relsDoc->Relationship as $rel) {
            $id = (string) $rel['Id'];
            $target = ltrim((string) $rel['Target'], '/');
            if (! str_starts_with($target, 'xl/')) {
                $target = 'xl/'.$target;
            }
            $relMap[$id] = $target;
        }

        $wbDoc = new SimpleXMLElement($wbXml);
        $wbDoc->registerXPathNamespace('r', 'http://schemas.openxmlformats.org/officeDocument/2006/relationships');
        $paths = [];
        foreach ($wbDoc->sheets->sheet as $sheet) {
            $name = (string) $sheet['name'];
            $rAttrs = $sheet->attributes('http://schemas.openxmlformats.org/officeDocument/2006/relationships');
            $rid = (string) ($rAttrs['id'] ?? '');
            if (isset($relMap[$rid])) {
                $paths[$name] = $relMap[$rid];
            }
        }

        return $paths;
    }

    /**
     * @param  list<string>  $sharedStrings
     * @return list<array<string, mixed>>
     */
    private function parseWorksheet(string $xml, array $sharedStrings): array
    {
        $raw = $this->parseWorksheetRaw($xml, $sharedStrings);
        if (count($raw) < 2) {
            return [];
        }

        $headers = array_map(fn ($h) => trim((string) $h), $raw[0]);
        $rows = [];

        for ($i = 1; $i < count($raw); $i++) {
            $row = $raw[$i];
            $assoc = [];
            $hasValue = false;
            foreach ($headers as $idx => $key) {
                if ($key === '') {
                    continue;
                }
                $val = $row[$idx] ?? '';
                if ($val !== '' && $val !== null) {
                    $hasValue = true;
                }
                $assoc[$key] = $val;
            }
            if ($hasValue) {
                $rows[] = $assoc;
            }
        }

        return $rows;
    }

    /**
     * @param  list<string>  $sharedStrings
     * @return list<list<mixed>>
     */
    private function parseWorksheetRaw(string $xml, array $sharedStrings): array
    {
        $doc = new SimpleXMLElement($xml);
        if (! isset($doc->sheetData->row)) {
            return [];
        }

        $rows = [];
        foreach ($doc->sheetData->row as $rowNode) {
            $cells = [];
            $maxCol = -1;
            foreach ($rowNode->c as $c) {
                $ref = (string) $c['r'];
                $colIdx = $this->colRefToIndex($ref);
                $maxCol = max($maxCol, $colIdx);
                $type = (string) $c['t'];

                if ($type === 's') {
                    $idx = (int) ((string) $c->v);
                    $val = $sharedStrings[$idx] ?? '';
                } elseif ($type === 'inlineStr') {
                    $val = isset($c->is->t) ? (string) $c->is->t : '';
                } elseif ($type === 'b') {
                    $val = ((string) $c->v) === '1' ? 'TRUE' : 'FALSE';
                } else {
                    $val = isset($c->v) ? (string) $c->v : '';
                }

                $cells[$colIdx] = $val;
            }

            if ($maxCol < 0) {
                continue;
            }

            $dense = [];
            for ($i = 0; $i <= $maxCol; $i++) {
                $dense[] = $cells[$i] ?? '';
            }
            $rows[] = $dense;
        }

        return $rows;
    }

    private function colRefToIndex(string $ref): int
    {
        $letters = preg_replace('/[^A-Z]/', '', strtoupper($ref)) ?? '';
        $index = 0;
        for ($i = 0; $i < strlen($letters); $i++) {
            $index = $index * 26 + (ord($letters[$i]) - ord('A') + 1);
        }

        return max(0, $index - 1);
    }
}
