<?php

namespace App\Services;

use Generator;
use RuntimeException;
use SimpleXMLElement;
use ZipArchive;

class XlsxReader
{
    /** @return Generator<int, array<string, string|bool|null>> */
    public function rows(string $path, array $requiredHeaders): Generator
    {
        $archive = new ZipArchive;
        if ($archive->open($path, ZipArchive::RDONLY) !== true) {
            throw new RuntimeException("Cannot open workbook: {$path}");
        }

        try {
            $workbook = $this->xml($archive, 'xl/workbook.xml');
            $relations = $this->xml($archive, 'xl/_rels/workbook.xml.rels');
            $sheet = $workbook->sheets->sheet[0];
            $sheetId = $sheet?->attributes('http://schemas.openxmlformats.org/officeDocument/2006/relationships')['id'];
            $target = null;
            foreach ($relations->Relationship as $relation) {
                if ((string) $relation['Id'] === (string) $sheetId) {
                    $target = (string) $relation['Target'];
                    break;
                }
            }

            if (! $target || ! preg_match('~^(?:/xl/)?worksheets/[^/]+\.xml$~D', $target)) {
                throw new RuntimeException("Cannot locate the first worksheet: {$path}");
            }

            $strings = [];
            if ($archive->locateName('xl/sharedStrings.xml') !== false) {
                foreach ($this->xml($archive, 'xl/sharedStrings.xml')->si as $entry) {
                    $strings[] = $this->richText($entry);
                }
            }

            $headers = null;
            $worksheet = $this->xml($archive, str_starts_with($target, '/') ? substr($target, 1) : 'xl/'.$target);
            foreach ($worksheet->sheetData->row as $row) {
                $values = [];
                foreach ($row->c as $cell) {
                    $column = rtrim((string) $cell['r'], '0123456789');
                    $values[$column] = match ((string) $cell['t']) {
                        's' => $strings[(int) $cell->v] ?? null,
                        'b' => match ((string) $cell->v) {'1' => true, '0' => false, default => null},
                        'inlineStr' => $this->richText($cell->is),
                        'e' => null,
                        default => isset($cell->v) ? (string) $cell->v : null,
                    };
                }

                if (! array_filter($values, fn ($value) => $value !== null && $value !== '')) {
                    continue;
                }

                if ($headers === null) {
                    $headers = array_map(fn ($value) => trim((string) $value), $values);
                    if (array_diff($requiredHeaders, $headers) || count(array_unique($headers)) !== count($headers)) {
                        throw new RuntimeException("Missing or duplicate column headers: {$path}");
                    }
                    continue;
                }

                $record = [];
                foreach ($headers as $column => $name) {
                    $record[$name] = $values[$column] ?? null;
                }
                yield (int) $row['r'] => $record;
            }

            if ($headers === null) {
                throw new RuntimeException("Workbook has no header row: {$path}");
            }
        } finally {
            $archive->close();
        }
    }

    private function xml(ZipArchive $archive, string $part): SimpleXMLElement
    {
        $content = $archive->getFromName($part);
        $xml = $content === false ? false : @simplexml_load_string($content, options: LIBXML_NONET);
        if ($xml === false) {
            throw new RuntimeException("Invalid workbook XML: {$part}");
        }

        return $xml;
    }

    private function richText(SimpleXMLElement $entry): string
    {
        return implode('', array_map('strval', $entry->xpath('./*[local-name()="t"] | ./*[local-name()="r"]/*[local-name()="t"]') ?: []));
    }
}
