<?php

namespace App\Support\Spreadsheet;

use Illuminate\Validation\ValidationException;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Reader\Csv as CsvReader;
use RuntimeException;
use Symfony\Component\HttpFoundation\StreamedResponse;
use ZipArchive;

/**
 * Reading and writing .xlsx files. Every exported cell is written as an explicit
 * string or number, so spreadsheet formulas can never be injected through data.
 * Exports are written row by row through temporary files, so memory use does
 * not grow with the number of rows.
 */
final class Xlsx
{
    public const MAX_ROWS = 10000;

    /**
     * Reads the first sheet into rows keyed by the normalized header.
     *
     * @return array{header: list<string>, rows: array<int, array<string, string|null>>} rows keyed by spreadsheet line number
     */
    public static function read(string $path, string $extension): array
    {
        $reader = IOFactory::createReader(strtolower($extension) === 'csv' ? 'Csv' : 'Xlsx');
        $reader->setReadDataOnly(true);

        if ($reader instanceof CsvReader) {
            $reader->setInputEncoding('UTF-8');
        }

        $sheet = $reader->load($path)->getActiveSheet();
        $highestRow = $sheet->getHighestDataRow();
        $highestColumn = Coordinate::columnIndexFromString($sheet->getHighestDataColumn());

        if ($highestRow - 1 > self::MAX_ROWS) {
            throw ValidationException::withMessages(['file' => 'The file has more than '.self::MAX_ROWS.' rows.']);
        }

        $header = [];
        for ($column = 1; $column <= $highestColumn; $column++) {
            $header[$column] = self::normalizeHeader((string) $sheet->getCell([$column, 1])->getValue());
        }

        $rows = [];
        for ($line = 2; $line <= $highestRow; $line++) {
            $row = [];
            $empty = true;

            foreach ($header as $column => $key) {
                if ($key === '') {
                    continue;
                }
                $value = $sheet->getCell([$column, $line])->getFormattedValue();
                $value = $value === '' ? null : trim((string) $value);
                $row[$key] = $value;
                $empty = $empty && ($value === null || $value === '');
            }

            if (! $empty) {
                $rows[$line] = $row;
            }
        }

        return ['header' => array_values(array_filter($header)), 'rows' => $rows];
    }

    /**
     * @param  list<string>  $header
     * @param  iterable<int, array<int, mixed>>  $rows
     */
    public static function download(string $filename, string $title, array $header, iterable $rows): StreamedResponse
    {
        return response()->streamDownload(function () use ($title, $header, $rows) {
            $path = self::write($title, $header, $rows);

            try {
                readfile($path);
            } finally {
                @unlink($path);
            }
        }, $filename, ['Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet']);
    }

    /**
     * Writes a single-sheet workbook to a temporary file and returns its path.
     * The header row is bold, shaded and frozen; column widths follow the content.
     *
     * @param  list<string>  $header
     * @param  iterable<int, array<int, mixed>>  $rows
     */
    public static function write(string $title, array $header, iterable $rows): string
    {
        $widths = [];
        $sheetData = self::temporaryFile('xlsx-rows');
        $out = fopen($sheetData, 'wb');
        fwrite($out, self::rowXml(1, $header, $widths, 1));

        $line = 2;
        foreach ($rows as $row) {
            fwrite($out, self::rowXml($line++, array_values($row), $widths));
        }
        fclose($out);

        $cols = '';
        foreach ($widths as $index => $width) {
            $column = $index + 1;
            $cols .= sprintf('<col min="%d" max="%d" width="%d" customWidth="1"/>', $column, $column, min(60, max(8, $width + 2)));
        }

        $sheet = self::temporaryFile('xlsx-sheet');
        $out = fopen($sheet, 'wb');
        fwrite($out, '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
            .'<sheetViews><sheetView workbookViewId="0"><pane ySplit="1" topLeftCell="A2" activePane="bottomLeft" state="frozen"/></sheetView></sheetViews>'
            .($cols === '' ? '' : "<cols>{$cols}</cols>")
            .'<sheetData>');
        $in = fopen($sheetData, 'rb');
        stream_copy_to_stream($in, $out);
        fclose($in);
        fwrite($out, '</sheetData></worksheet>');
        fclose($out);
        @unlink($sheetData);

        $path = self::temporaryFile('xlsx');
        $zip = new ZipArchive;

        if ($zip->open($path, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
            throw new RuntimeException('Cannot create the export file.');
        }

        foreach (self::packageParts($title) as $name => $xml) {
            $zip->addFromString($name, '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'.$xml);
        }
        $zip->addFile($sheet, 'xl/worksheets/sheet1.xml');
        $zip->close();
        @unlink($sheet);

        return $path;
    }

    /**
     * The fixed parts of the package around the single worksheet.
     *
     * @return array<string, string>
     */
    private static function packageParts(string $title): array
    {
        $main = 'http://schemas.openxmlformats.org/spreadsheetml/2006/main';
        $relationships = 'http://schemas.openxmlformats.org/package/2006/relationships';
        $officeRelationships = 'http://schemas.openxmlformats.org/officeDocument/2006/relationships';
        $contentType = 'application/vnd.openxmlformats-officedocument.spreadsheetml';

        return [
            '[Content_Types].xml' => '<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">'
                .'<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>'
                .'<Default Extension="xml" ContentType="application/xml"/>'
                ."<Override PartName=\"/xl/workbook.xml\" ContentType=\"{$contentType}.sheet.main+xml\"/>"
                ."<Override PartName=\"/xl/worksheets/sheet1.xml\" ContentType=\"{$contentType}.worksheet+xml\"/>"
                ."<Override PartName=\"/xl/styles.xml\" ContentType=\"{$contentType}.styles+xml\"/>"
                .'</Types>',
            '_rels/.rels' => "<Relationships xmlns=\"{$relationships}\">"
                ."<Relationship Id=\"rId1\" Type=\"{$officeRelationships}/officeDocument\" Target=\"xl/workbook.xml\"/>"
                .'</Relationships>',
            'xl/workbook.xml' => "<workbook xmlns=\"{$main}\" xmlns:r=\"{$officeRelationships}\">"
                .'<sheets><sheet name="'.self::escape(self::sheetName($title)).'" sheetId="1" r:id="rId1"/></sheets>'
                .'</workbook>',
            'xl/_rels/workbook.xml.rels' => "<Relationships xmlns=\"{$relationships}\">"
                ."<Relationship Id=\"rId1\" Type=\"{$officeRelationships}/worksheet\" Target=\"worksheets/sheet1.xml\"/>"
                ."<Relationship Id=\"rId2\" Type=\"{$officeRelationships}/styles\" Target=\"styles.xml\"/>"
                .'</Relationships>',
            'xl/styles.xml' => "<styleSheet xmlns=\"{$main}\">"
                .'<fonts count="2"><font><sz val="11"/><name val="Calibri"/></font><font><b/><sz val="11"/><name val="Calibri"/></font></fonts>'
                .'<fills count="3"><fill><patternFill patternType="none"/></fill><fill><patternFill patternType="gray125"/></fill>'
                .'<fill><patternFill patternType="solid"><fgColor rgb="FFE8EAF6"/><bgColor indexed="64"/></patternFill></fill></fills>'
                .'<borders count="1"><border><left/><right/><top/><bottom/><diagonal/></border></borders>'
                .'<cellStyleXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/></cellStyleXfs>'
                .'<cellXfs count="2"><xf numFmtId="0" fontId="0" fillId="0" borderId="0" xfId="0"/>'
                .'<xf numFmtId="0" fontId="1" fillId="2" borderId="0" xfId="0" applyFont="1" applyFill="1"/></cellXfs>'
                .'<cellStyles count="1"><cellStyle name="Normal" xfId="0" builtinId="0"/></cellStyles>'
                .'</styleSheet>',
        ];
    }

    /**
     * One <row>: finite numbers as numeric cells, everything else as inline strings
     * (inline strings are never evaluated, so data cannot inject formulas).
     *
     * @param  array<int, mixed>  $values
     * @param  array<int, int>  $widths  longest value per column so far (updated in place)
     */
    private static function rowXml(int $line, array $values, array &$widths, int $style = 0): string
    {
        $styleAttribute = $style > 0 ? " s=\"{$style}\"" : '';
        $xml = "<row r=\"{$line}\">";

        foreach ($values as $index => $value) {
            $reference = Coordinate::stringFromColumnIndex($index + 1).$line;

            if ((is_int($value) || is_float($value)) && is_finite((float) $value)) {
                $text = is_float($value) ? rtrim(rtrim(sprintf('%.10F', $value), '0'), '.') : (string) $value;
                $xml .= "<c r=\"{$reference}\"{$styleAttribute}><v>{$text}</v></c>";
            } else {
                $text = is_scalar($value) ? (string) $value : '';
                $xml .= "<c r=\"{$reference}\" t=\"inlineStr\"{$styleAttribute}><is><t xml:space=\"preserve\">".self::escape($text).'</t></is></c>';
            }

            $widths[$index] = max($widths[$index] ?? 0, mb_strlen($text));
        }

        return $xml.'</row>';
    }

    private static function escape(string $value): string
    {
        $value = htmlspecialchars($value, ENT_XML1 | ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');

        return (string) preg_replace('/[^\x{9}\x{A}\x{D}\x{20}-\x{D7FF}\x{E000}-\x{FFFD}\x{10000}-\x{10FFFF}]/u', '', $value);
    }

    private static function sheetName(string $title): string
    {
        $name = trim(str_replace(['\\', '/', '?', '*', '[', ']', ':'], ' ', $title));

        return mb_substr($name === '' ? 'Sheet1' : $name, 0, 31);
    }

    private static function temporaryFile(string $prefix): string
    {
        $path = tempnam(sys_get_temp_dir(), $prefix);

        if ($path === false) {
            throw new RuntimeException('Cannot create a temporary file.');
        }

        return $path;
    }

    private static function normalizeHeader(string $value): string
    {
        $value = strtolower(trim($value, " \t\n\r\0\x0B\xEF\xBB\xBF*"));

        return (string) preg_replace('/[^a-z0-9]+/', '_', $value);
    }
}
