<?php

namespace App\Support\Spreadsheet;

use Generator;
use RuntimeException;
use XMLReader;
use ZipArchive;

/**
 * Streams the cells of an uploaded .xlsx (first visible/active sheet) or .csv
 * file row by row, so reading does not load a whole workbook model into memory.
 * Only stored values are read: shared and inline strings, numbers, booleans and
 * cached formula results. Number formats (dates, currency) are not applied,
 * which suits the import templates (text and plain numbers only).
 */
final class XlsxReader
{
    /** Upper bound for a single uncompressed XML part (zip-bomb guard). */
    private const MAX_PART_BYTES = 100 * 1024 * 1024;

    private const MAIN_NS = 'http://schemas.openxmlformats.org/spreadsheetml/2006/main';

    private const RELATIONSHIP_NS = 'http://schemas.openxmlformats.org/officeDocument/2006/relationships';

    /**
     * Yields [line number => [column index (1-based) => raw string value]] for
     * each non-empty row, in file order.
     *
     * @return Generator<int, array<int, string>>
     */
    public static function rows(string $path, string $extension): Generator
    {
        return strtolower($extension) === 'csv' ? self::csvRows($path) : self::xlsxRows($path);
    }

    /**
     * @return Generator<int, array<int, string>>
     */
    private static function csvRows(string $path): Generator
    {
        $handle = fopen($path, 'rb');

        if ($handle === false) {
            throw new RuntimeException('Cannot open the uploaded file.');
        }

        try {
            $firstLine = (string) fgets($handle);
            $firstLine = preg_replace('/^\xEF\xBB\xBF/', '', $firstLine) ?? $firstLine;
            $delimiter = self::guessDelimiter($firstLine);
            $line = 1;
            $row = str_getcsv(rtrim($firstLine, "\r\n"), $delimiter, '"', '');

            do {
                $cells = [];
                foreach ($row as $index => $value) {
                    if ($value !== null && $value !== '') {
                        $cells[$index + 1] = (string) $value;
                    }
                }

                if ($cells !== []) {
                    yield $line => $cells;
                }

                $line++;
            } while (($row = fgetcsv($handle, null, $delimiter, '"', '')) !== false);
        } finally {
            fclose($handle);
        }
    }

    private static function guessDelimiter(string $headerLine): string
    {
        $counts = [',' => substr_count($headerLine, ','), ';' => substr_count($headerLine, ';'), "\t" => substr_count($headerLine, "\t")];
        arsort($counts);

        return (string) array_key_first($counts);
    }

    /**
     * @return Generator<int, array<int, string>>
     */
    private static function xlsxRows(string $path): Generator
    {
        $zip = new ZipArchive;

        if ($zip->open($path, ZipArchive::RDONLY) !== true) {
            throw new RuntimeException('The file is not a valid .xlsx workbook.');
        }

        try {
            $sheetPath = self::activeSheetPath($zip);
            $sharedStrings = self::sharedStrings($zip, $path);
            $sheet = self::openPart($zip, $path, $sheetPath);

            if ($sheet === null) {
                throw new RuntimeException('The workbook has no worksheet.');
            }

            yield from self::sheetRows($sheet, $sharedStrings);
        } finally {
            $zip->close();
        }
    }

    /**
     * @param  list<string>  $sharedStrings
     * @return Generator<int, array<int, string>>
     */
    private static function sheetRows(XMLReader $xml, array $sharedStrings): Generator
    {
        $line = 0;
        $cells = [];
        $column = 0;
        $type = '';
        $value = null;

        while ($xml->read()) {
            if ($xml->nodeType === XMLReader::ELEMENT) {
                switch ($xml->localName) {
                    case 'row':
                        $line = (int) ($xml->getAttribute('r') ?? $line + 1);
                        $cells = [];
                        $column = 0;
                        break;
                    case 'c':
                        $reference = (string) $xml->getAttribute('r');
                        $column = $reference !== '' ? self::columnIndex($reference) : $column + 1;
                        $type = (string) $xml->getAttribute('t');
                        $value = null;
                        break;
                    case 'v':
                        $value = $xml->readString();
                        break;
                    case 'is':
                        $value = self::textOf($xml);
                        break;
                }

                continue;
            }

            if ($xml->nodeType !== XMLReader::END_ELEMENT) {
                continue;
            }

            if ($xml->localName === 'c') {
                $text = self::cellText($type, $value, $sharedStrings);
                if ($text !== '') {
                    $cells[$column] = $text;
                }
            } elseif ($xml->localName === 'row' && $cells !== []) {
                yield $line => $cells;
                $cells = [];
            }
        }

        $xml->close();
    }

    /**
     * @param  list<string>  $sharedStrings
     */
    private static function cellText(string $type, ?string $value, array $sharedStrings): string
    {
        if ($value === null) {
            return '';
        }

        return match ($type) {
            's' => $sharedStrings[(int) $value] ?? '',
            'b' => $value === '1' ? 'TRUE' : 'FALSE',
            'inlineStr', 'str', 'e' => $value,
            default => self::numberText($value),
        };
    }

    /**
     * Stored numbers as a person would read them: "1" not "1.0", "0.1" not
     * "0.10000000000000001", and integers kept exact (phone numbers).
     */
    private static function numberText(string $value): string
    {
        if (preg_match('/^-?\d+$/', $value) === 1) {
            return $value;
        }

        if (! is_numeric($value)) {
            return $value;
        }

        $number = (float) $value;

        return floor($number) === $number && abs($number) < 1e15 ? number_format($number, 0, '.', '') : (string) $number;
    }

    /**
     * Concatenated <t> text of the current <si>/<is> element, without phonetic runs.
     */
    private static function textOf(XMLReader $xml): string
    {
        if ($xml->isEmptyElement) {
            return '';
        }

        $depth = $xml->depth;
        $text = '';
        $skipDepth = null;

        while ($xml->read() && $xml->depth > $depth) {
            if ($xml->nodeType === XMLReader::ELEMENT && $xml->localName === 'rPh') {
                $skipDepth = $xml->isEmptyElement ? null : $xml->depth;

                continue;
            }

            if ($xml->nodeType === XMLReader::END_ELEMENT && $skipDepth !== null && $xml->depth === $skipDepth) {
                $skipDepth = null;

                continue;
            }

            if ($skipDepth === null && ($xml->nodeType === XMLReader::TEXT || $xml->nodeType === XMLReader::CDATA || $xml->nodeType === XMLReader::SIGNIFICANT_WHITESPACE)) {
                $text .= $xml->value;
            }
        }

        return $text;
    }

    /**
     * @return list<string>
     */
    private static function sharedStrings(ZipArchive $zip, string $path): array
    {
        $xml = self::openPart($zip, $path, 'xl/sharedStrings.xml');

        if ($xml === null) {
            return [];
        }

        $strings = [];
        while ($xml->read()) {
            if ($xml->nodeType === XMLReader::ELEMENT && $xml->localName === 'si') {
                $strings[] = self::textOf($xml);
            }
        }
        $xml->close();

        return $strings;
    }

    /**
     * Path of the active sheet (the first one when the workbook names none).
     */
    private static function activeSheetPath(ZipArchive $zip): string
    {
        $workbook = self::readSmallPart($zip, 'xl/workbook.xml');
        $relationships = self::readSmallPart($zip, 'xl/_rels/workbook.xml.rels');

        if ($workbook === null || $relationships === null) {
            return 'xl/worksheets/sheet1.xml';
        }

        $workbookXml = simplexml_load_string($workbook, options: LIBXML_NONET);
        $relationshipsXml = simplexml_load_string($relationships, options: LIBXML_NONET);

        if ($workbookXml === false || $relationshipsXml === false) {
            return 'xl/worksheets/sheet1.xml';
        }

        $main = $workbookXml->children(self::MAIN_NS);
        $activeTab = (int) ($main->bookViews?->workbookView?->attributes()['activeTab'] ?? 0);
        $sheets = [];
        foreach ($main->sheets->sheet ?? [] as $sheet) {
            $sheets[] = (string) $sheet->attributes(self::RELATIONSHIP_NS)['id'];
        }
        $relationshipId = $sheets[$activeTab] ?? $sheets[0] ?? null;

        foreach ($relationshipsXml->children() as $relationship) {
            if ((string) $relationship['Id'] === $relationshipId) {
                $target = ltrim((string) $relationship['Target'], '/');

                return str_starts_with($target, 'xl/') ? $target : 'xl/'.$target;
            }
        }

        return 'xl/worksheets/sheet1.xml';
    }

    private static function readSmallPart(ZipArchive $zip, string $name): ?string
    {
        $stat = $zip->statName($name);

        if ($stat === false || $stat['size'] > self::MAX_PART_BYTES) {
            return null;
        }

        $content = $zip->getFromName($name);

        return $content === false ? null : $content;
    }

    /**
     * A pull parser reading the part straight from the archive (no full copy in memory).
     */
    private static function openPart(ZipArchive $zip, string $path, string $name): ?XMLReader
    {
        $stat = $zip->statName($name);

        if ($stat === false) {
            return null;
        }

        if ($stat['size'] > self::MAX_PART_BYTES) {
            throw new RuntimeException('The workbook is too large.');
        }

        $xml = XMLReader::open('zip://'.$path.'#'.$name, 'UTF-8', LIBXML_NONET | LIBXML_COMPACT | LIBXML_PARSEHUGE);

        if (! $xml instanceof XMLReader) {
            throw new RuntimeException('The workbook could not be read.');
        }

        return $xml;
    }

    private static function columnIndex(string $reference): int
    {
        $letters = strtoupper((string) preg_replace('/\d+/', '', $reference));
        $index = 0;

        foreach (str_split($letters) as $letter) {
            $index = $index * 26 + (ord($letter) - 64);
        }

        return $index;
    }
}
