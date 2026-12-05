<?php

namespace Tests\Unit\Workbook;

use App\Support\Workbook\SheetDate;
use PHPUnit\Framework\TestCase;

/**
 * DEC-265 (owner 12-11): the OEM report workbooks write numeric dates month-first; a month written as a name is read as
 * written; blanks are null; an unreadable value is null (the field rule then reports the row).
 */
class SheetDateMonthFirstTest extends TestCase
{
    public function test_numeric_dates_are_month_first_and_named_months_as_written(): void
    {
        $this->assertSame('2026-04-06 17:06:44', SheetDate::readMonthFirst('4/6/2026 5:06:44 PM'));
        $this->assertSame('2026-03-02 00:00:00', SheetDate::readMonthFirst('3/2/2026'));
        $this->assertSame('2025-12-25 00:00:00', SheetDate::readMonthFirst('25/Dec/25'));
        $this->assertSame('2026-04-14 00:00:00', SheetDate::readMonthFirst('14-Apr-26'));
        $this->assertSame('9999-12-31 00:00:00', SheetDate::readMonthFirst('31.12.9999'));
        $this->assertSame('2026-12-04 00:00:00', SheetDate::readMonthFirst('2026-12-04 00:00:00'));
    }

    /** BUG-329 (owner 28-11): text typed with dashes / dots and a 2-digit year is day-first, year 20xx; slashes stay month-first. */
    public function test_typed_two_digit_year_dates_are_day_first(): void
    {
        $this->assertSame('2026-04-13 21:42:00', SheetDate::readMonthFirst('13-04-26 21:42'));
        $this->assertSame('2026-06-05 09:41:00', SheetDate::readMonthFirst('05-06-26 9:41'));
        $this->assertSame('2026-05-12 00:00:00', SheetDate::readMonthFirst('12-05-26'));
        $this->assertSame('2026-11-30 00:00:00', SheetDate::readMonthFirst('30.11.26'));
        $this->assertSame('2026-04-06 00:00:00', SheetDate::readMonthFirst('4/6/26'), 'a slash date stays month-first (DEC-265)');
        $this->assertNull(SheetDate::readMonthFirst('31-02-26'), 'not a real date');
    }

    public function test_blanks_and_unreadable_values_are_null(): void
    {
        $this->assertNull(SheetDate::readMonthFirst(''));
        $this->assertNull(SheetDate::readMonthFirst('-'));
        $this->assertNull(SheetDate::readMonthFirst(null));
        $this->assertNull(SheetDate::readMonthFirst('not a date'));
    }

    public function test_an_excel_serial_is_read(): void
    {
        $this->assertSame('2026-04-02', substr((string) SheetDate::readMonthFirst(46114), 0, 10));
    }
}
