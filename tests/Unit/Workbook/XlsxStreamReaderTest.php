<?php

namespace Tests\Unit\Workbook;

use App\Support\Workbook\XlsxStreamReader;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use PHPUnit\Framework\TestCase;

/**
 * DEC-265: the streaming reader of very large OEM workbooks reads what PhpSpreadsheet writes — sheet names, shared
 * strings, numbers as written, a formula's saved value, gaps between cells, blank rows skipped, columns capped.
 */
class XlsxStreamReaderTest extends TestCase
{
    private string $path;

    protected function setUp(): void
    {
        parent::setUp();
        $book = new Spreadsheet;
        $first = $book->getActiveSheet()->setTitle('Retail');
        $first->fromArray([['Invoice Number', 'Amount', null, 'Total'], ['INV1', 887254, null, '=B2*2'], [null, null, null, null], ['INV2', '1,200', 'x', null]]);
        $book->createSheet()->setTitle('Live Order BEV & Co')->setCellValue('A1', 'Customer');
        $this->path = tempnam(sys_get_temp_dir(), 'xsr').'.xlsx';
        (new Xlsx($book))->save($this->path);
    }

    protected function tearDown(): void
    {
        @unlink($this->path);
        parent::tearDown();
    }

    public function test_it_reads_names_rows_and_values(): void
    {
        $reader = new XlsxStreamReader;

        $this->assertSame(['Retail', 'Live Order BEV & Co'], $reader->sheetNames($this->path));
        $this->assertSame(4, $reader->rowCount($this->path, 'Retail'));

        $rows = iterator_to_array($reader->rows($this->path, 'Retail'));
        $this->assertSame([1, 2, 4], array_keys($rows), 'the blank row 3 is skipped');
        $this->assertSame(['Invoice Number', 'Amount', null, 'Total'], $rows[1]);
        $this->assertSame(['INV1', '887254', null, '1774508'], $rows[2], 'numbers as written; the formula\'s saved value');
        $this->assertSame(['INV2', '1,200', 'x'], $rows[4]);
    }

    public function test_from_row_and_column_cap(): void
    {
        $rows = iterator_to_array((new XlsxStreamReader)->rows($this->path, 'Retail', 2, 'B'));

        $this->assertSame([2 => ['INV1', '887254'], 4 => ['INV2', '1,200']], $rows);
    }
}
