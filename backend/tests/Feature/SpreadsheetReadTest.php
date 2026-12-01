<?php

namespace Tests\Feature;

use App\Support\Spreadsheet\Xlsx;
use Illuminate\Validation\ValidationException;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx as XlsxWriter;
use Tests\TestCase;

class SpreadsheetReadTest extends TestCase
{
    /** @var list<string> */
    private array $files = [];

    protected function tearDown(): void
    {
        foreach ($this->files as $file) {
            @unlink($file);
        }

        parent::tearDown();
    }

    private function file(string $content, string $extension): string
    {
        $path = tempnam(sys_get_temp_dir(), 'read').'.'.$extension;
        file_put_contents($path, $content);

        return $this->files[] = $path;
    }

    private function excel(Spreadsheet $spreadsheet): string
    {
        $path = tempnam(sys_get_temp_dir(), 'read').'.xlsx';
        (new XlsxWriter($spreadsheet))->save($path);

        return $this->files[] = $path;
    }

    public function test_excel_workbook_values_are_read_as_people_typed_them(): void
    {
        $spreadsheet = new Spreadsheet;
        $sheet = $spreadsheet->getActiveSheet();
        $sheet->fromArray([['Name*', ' Phone ', 'Points', 'Ratio', 'Active', '', 'Note']], null, 'A1');
        $sheet->setCellValue('A2', '  Oʻtkir Valiyev ');
        $sheet->setCellValue('B2', 998901234567);
        $sheet->setCellValue('C2', 3);
        $sheet->setCellValue('D2', 0.1);
        $sheet->setCellValue('E2', true);
        $sheet->setCellValue('F2', 'ignored: no header');
        $sheet->setCellValueExplicit('G2', '=1+1', DataType::TYPE_STRING);
        $sheet->setCellValue('A4', 'Aziza');
        $sheet->setCellValue('C5', '   ');

        $result = Xlsx::read($this->excel($spreadsheet), 'xlsx');

        $this->assertSame(['name', 'phone', 'points', 'ratio', 'active', 'note'], $result['header']);
        $this->assertSame([
            2 => ['name' => 'Oʻtkir Valiyev', 'phone' => '998901234567', 'points' => '3', 'ratio' => '0.1', 'active' => 'TRUE', 'note' => '=1+1'],
            4 => ['name' => 'Aziza', 'phone' => null, 'points' => null, 'ratio' => null, 'active' => null, 'note' => null],
        ], $result['rows']);
    }

    public function test_the_active_sheet_is_read(): void
    {
        $spreadsheet = new Spreadsheet;
        $spreadsheet->getActiveSheet()->fromArray([['name'], ['first sheet']]);
        $spreadsheet->createSheet()->fromArray([['name'], ['second sheet']]);
        $spreadsheet->setActiveSheetIndex(1);

        $this->assertSame([2 => ['name' => 'second sheet']], Xlsx::read($this->excel($spreadsheet), 'xlsx')['rows']);
    }

    public function test_csv_with_bom_and_semicolons(): void
    {
        $path = $this->file("\xEF\xBB\xBFname;email;group\r\nAli Valiyev;ali@example.uz;\"A-101; kechki\"\r\n;;\r\nVali;vali@example.uz;\r\n", 'csv');

        $result = Xlsx::read($path, 'csv');

        $this->assertSame(['name', 'email', 'group'], $result['header']);
        $this->assertSame([
            2 => ['name' => 'Ali Valiyev', 'email' => 'ali@example.uz', 'group' => 'A-101; kechki'],
            4 => ['name' => 'Vali', 'email' => 'vali@example.uz', 'group' => null],
        ], $result['rows']);
    }

    public function test_too_many_rows_and_broken_files_are_validation_errors(): void
    {
        $lines = "name\n".str_repeat("x\n", Xlsx::MAX_ROWS + 1);

        try {
            Xlsx::read($this->file($lines, 'csv'), 'csv');
            $this->fail('Expected a row limit error.');
        } catch (ValidationException $exception) {
            $this->assertSame(['The file has more than '.Xlsx::MAX_ROWS.' rows.'], $exception->errors()['file']);
        }

        $this->expectException(ValidationException::class);
        Xlsx::read($this->file('not a zip archive', 'xlsx'), 'xlsx');
    }

    public function test_exports_round_trip_through_the_reader(): void
    {
        $path = $this->files[] = Xlsx::write('Students', ['Name', 'Student number', 'Score'], [['Gʻulom', 'ST001', 87.5], ['Aziza & Co <b>', 'ST002', 100]]);

        $this->assertSame([
            2 => ['name' => 'Gʻulom', 'student_number' => 'ST001', 'score' => '87.5'],
            3 => ['name' => 'Aziza & Co <b>', 'student_number' => 'ST002', 'score' => '100'],
        ], Xlsx::read($path, 'xlsx')['rows']);
    }
}
