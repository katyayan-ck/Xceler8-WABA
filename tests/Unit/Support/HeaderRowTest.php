<?php

namespace Tests\Unit\Support;

use App\Support\Workbook\HeaderRow;
use PHPUnit\Framework\TestCase;

/** DEC-199: the header row is found below blank or title rows; labels compare without case, spaces or "*". */
class HeaderRowTest extends TestCase
{
    public function test_the_header_is_found_below_blank_and_title_rows(): void
    {
        $rows = [
            [null, null, null],
            ['', '  ', null],
            ['Price list — October', null, null],
            ['Emp Code*', 'Employee Name*', 'Personal Contact Number*'],
            ['BMPL-0001', 'Asha', '9800000000'],
        ];

        $this->assertSame(3, HeaderRow::find($rows, ['emp code', 'EMPLOYEE NAME']));
    }

    public function test_no_header_among_the_top_rows_is_null(): void
    {
        $data = array_fill(0, HeaderRow::SCAN + 5, ['BH826F9ZH7U6BP', 'Bolero', '722287']);
        $data[] = ['Model Code', 'OEM Model', 'Ex-Showroom'];   // too far down to be a header

        $this->assertNull(HeaderRow::find($data, ['Model Code']));
        $this->assertSame('PARTNO', HeaderRow::norm('Part No.'));
    }
}
