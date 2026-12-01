<?php

namespace Tests\Unit;

use App\Support\Spreadsheet\Xlsx;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PHPUnit\Framework\TestCase;

class XlsxTest extends TestCase
{
    private ?string $path = null;

    protected function tearDown(): void
    {
        if ($this->path !== null) {
            @unlink($this->path);
        }

        parent::tearDown();
    }

    public function test_written_workbook_keeps_types_styles_and_escapes_text(): void
    {
        $this->path = Xlsx::write('Results: 2026/27', ['Name', 'Score', 'Note'], [
            ['O‘tkir <b>&"', 87.5, '=1+1'],
            ['Aziza', 100, null],
        ]);

        $sheet = IOFactory::load($this->path)->getActiveSheet();

        $this->assertSame('Results  2026 27', $sheet->getTitle());
        $this->assertSame([
            ['Name', 'Score', 'Note'],
            ['O‘tkir <b>&"', 87.5, '=1+1'],
            ['Aziza', 100, ''],
        ], $sheet->toArray(null, false, false));
        $this->assertFalse($sheet->getCell('C2')->isFormula());
        $this->assertTrue($sheet->getStyle('A1')->getFont()->getBold());
        $this->assertSame('E8EAF6', $sheet->getStyle('A1')->getFill()->getStartColor()->getRGB());
        $this->assertSame('A2', $sheet->getFreezePane());
    }

    public function test_memory_does_not_grow_with_the_number_of_rows(): void
    {
        $rows = function (): \Generator {
            for ($i = 1; $i <= 30000; $i++) {
                yield ["Student {$i}", "ST{$i}", 'Haftalik test', $i % 100, ($i % 1000) / 10, 'O‘tdi'];
            }
        };

        memory_reset_peak_usage();
        $before = memory_get_usage();
        $this->path = Xlsx::write('Big', ['Name', 'Number', 'Test', 'Score', 'Percentage', 'Status'], $rows());

        $this->assertLessThan(4 * 1024 * 1024, memory_get_peak_usage() - $before);
        $this->assertGreaterThan(100_000, filesize($this->path));
    }
}
