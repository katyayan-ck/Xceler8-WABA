<?php

namespace Tests\Unit\Support;

use App\Support\Workbook\WorkbookLists;
use PhpOffice\PhpSpreadsheet\Cell\DataValidation;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Protection;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;
use Tests\TestCase;

/**
 * DEC-160 (to-do 1.48) / DEC-173: dropdown entries read `CODE : Name`, importers read the code back (old `CODE — Name`
 * exports too), and an export can lock its key columns while the value cells stay editable.
 */
class WorkbookListsTest extends TestCase
{
    public function test_a_label_round_trips_to_its_code_and_plain_values_pass_through(): void
    {
        $this->assertSame('DIESEL : Diesel', WorkbookLists::label('DIESEL', 'Diesel'));
        $this->assertSame('CNG', WorkbookLists::label('CNG', 'CNG'), 'identical name: the code alone');
        $this->assertSame('PV', WorkbookLists::label(' PV ', null));

        $this->assertSame('DIESEL', WorkbookLists::code('DIESEL : Diesel'));
        $this->assertSame('DIESEL', WorkbookLists::code('DIESEL — Diesel'), 'an export from before DEC-173 still imports');
        $this->assertSame('BMPL-0282', WorkbookLists::code('BMPL-0282 : Name : with colon'), 'the first separator wins');
        $this->assertSame('BULK 1 (2-5)', WorkbookLists::code('BULK 1 (2-5) : Bulk 2 to 5'), 'codes with spaces survive');
        $this->assertTrue(WorkbookLists::isLabel('PV : Personal'));
        $this->assertFalse(WorkbookLists::isLabel('10:30'), 'a colon without spaces is not the separator');
        $this->assertSame('DIESEL', WorkbookLists::code('DIESEL'), 'a bare code still imports');
        $this->assertSame('Bolero-Neo', WorkbookLists::code('Bolero-Neo'), 'a plain hyphen is not the separator');
        $this->assertSame(1500, WorkbookLists::code(1500));
        $this->assertNull(WorkbookLists::code(null));
    }

    public function test_a_list_gets_a_named_range_a_stop_validation_and_a_hidden_sheet(): void
    {
        $book = new Spreadsheet;
        $sheet = $book->getActiveSheet()->setTitle('Data');
        $lists = new WorkbookLists($book);

        $formula = $lists->add('LST_FUEL', 'Fuel', ['DIESEL' => 'Diesel', 'CNG' => 'CNG']);
        $lists->validate($sheet, 'A2:A10', $formula, 'Fuel');
        $lists->hide();

        $this->assertSame('=LST_FUEL', $formula);
        $this->assertSame(['DIESEL : Diesel', 'CNG'], [$book->getSheetByName('Lists')->getCell('A2')->getValue(), $book->getSheetByName('Lists')->getCell('A3')->getValue()]);
        $this->assertNotNull($book->getNamedRange('LST_FUEL'));
        $validation = $sheet->getDataValidationCollection()['A2:A10'];   // stored under its range
        $this->assertSame([DataValidation::TYPE_LIST, DataValidation::STYLE_STOP, '=LST_FUEL'], [$validation->getType(), $validation->getErrorStyle(), $validation->getFormula1()]);
        $this->assertSame(Worksheet::SHEETSTATE_HIDDEN, $book->getSheetByName('Lists')->getSheetState());
        $this->assertSame('LEFT(A2,FIND(" : ",A2&" : ")-1)', WorkbookLists::codeFormula('A2'));
    }

    public function test_lock_protects_key_columns_and_the_header_only(): void
    {
        $sheet = (new Spreadsheet)->getActiveSheet();
        $sheet->fromArray([['Model', 'Amount'], ['THAR', 100]]);

        WorkbookLists::lock($sheet, ['A'], 2, 10);

        $this->assertTrue($sheet->getProtection()->getSheet());
        $this->assertSame(Protection::PROTECTION_INHERIT, $sheet->getStyle('A2')->getProtection()->getLocked(), 'key column stays locked');
        $this->assertSame(Protection::PROTECTION_UNPROTECTED, $sheet->getStyle('B2')->getProtection()->getLocked());
        $this->assertSame(Protection::PROTECTION_UNPROTECTED, $sheet->getStyle('B12')->getProtection()->getLocked(), 'spare rows editable');
        $this->assertSame(Protection::PROTECTION_UNPROTECTED, $sheet->getStyle('A5')->getProtection()->getLocked(), 'a new row may set its key too');
        $this->assertSame(Protection::PROTECTION_INHERIT, $sheet->getStyle('B1')->getProtection()->getLocked(), 'header locked');
    }
}
