<?php

namespace App\Support\Spreadsheet;

use Illuminate\Validation\ValidationException;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Reader\Csv as CsvReader;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx as XlsxWriter;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Reading and writing .xlsx files. Every exported cell is written as an explicit
 * string or number, so spreadsheet formulas can never be injected through data.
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
        $spreadsheet = new Spreadsheet;
        $sheet = $spreadsheet->getActiveSheet();
        $sheet->setTitle(mb_substr($title, 0, 31));

        foreach ($header as $index => $label) {
            $sheet->setCellValueExplicit([$index + 1, 1], $label, DataType::TYPE_STRING);
        }

        $headerRange = 'A1:'.Coordinate::stringFromColumnIndex(max(1, count($header))).'1';
        $sheet->getStyle($headerRange)->getFont()->setBold(true);
        $sheet->getStyle($headerRange)->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB('E8EAF6');
        $sheet->freezePane('A2');

        $line = 2;
        foreach ($rows as $row) {
            foreach (array_values($row) as $index => $value) {
                if (is_int($value) || is_float($value)) {
                    $sheet->setCellValueExplicit([$index + 1, $line], $value, DataType::TYPE_NUMERIC);
                } else {
                    $sheet->setCellValueExplicit([$index + 1, $line], (string) ($value ?? ''), DataType::TYPE_STRING);
                }
            }
            $line++;
        }

        foreach (range(1, max(1, count($header))) as $column) {
            $sheet->getColumnDimension(Coordinate::stringFromColumnIndex($column))->setAutoSize(true);
        }

        return response()->streamDownload(function () use ($spreadsheet) {
            (new XlsxWriter($spreadsheet))->save('php://output');
            $spreadsheet->disconnectWorksheets();
        }, $filename, ['Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet']);
    }

    private static function normalizeHeader(string $value): string
    {
        $value = strtolower(trim($value, " \t\n\r\0\x0B\xEF\xBB\xBF*"));

        return (string) preg_replace('/[^a-z0-9]+/', '_', $value);
    }
}
