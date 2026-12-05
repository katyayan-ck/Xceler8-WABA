<?php

namespace Tests\Feature\Workbook;

use App\Exports\Platform\RowsExport;
use App\Services\Org\UsersWorkbook\UsersWorkbookColumns;
use App\Services\Org\UsersWorkbook\UsersWorkbookService;
use App\Services\Person\PersonBankingService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Maatwebsite\Excel\Excel as ExcelFormat;
use Maatwebsite\Excel\Facades\Excel;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Style\NumberFormat;
use Tests\TestCase;

/**
 * DEC-185 (owner 19-10): identifier columns are text in every workbook — the users export (the owner's Aadhaar case), a
 * Laravel Excel export, and the import side through the entity services.
 */
class IdentifierCellsAsTextTest extends TestCase
{
    use DatabaseTransactions;

    public function test_the_users_workbook_keeps_identifier_columns_as_text_down_to_the_spare_rows(): void
    {
        $path = tempnam(sys_get_temp_dir(), 'idt').'.xlsx';
        app(UsersWorkbookService::class)->export($path, false);
        $sheet = IOFactory::load($path)->getSheetByName(UsersWorkbookColumns::SHEET);
        @unlink($path);

        $keys = array_keys(UsersWorkbookColumns::workbookHeaders());
        $format = fn (string $key, int $row) => $sheet->getStyle(Coordinate::stringFromColumnIndex((int) array_search($key, $keys, true) + 1).$row)->getNumberFormat()->getFormatCode();
        foreach (['emp_code', 'aadhaar', 'personal_mobile', 'official_mobile', 'mile_id', 'biometric_id'] as $key) {
            $this->assertSame(NumberFormat::FORMAT_TEXT, $format($key, 2), "{$key} is text");
            $this->assertSame(NumberFormat::FORMAT_TEXT, $format($key, 400), "{$key} stays text in the spare rows (a typed 12-digit Aadhaar keeps its digits)");
        }
        $this->assertNotSame(NumberFormat::FORMAT_TEXT, $format('doj', 2), 'dates stay dates');
        $this->assertNotSame(NumberFormat::FORMAT_TEXT, $format('primary_branch', 2));
    }

    public function test_a_laravel_excel_export_writes_identifiers_as_text_and_amounts_as_numbers(): void
    {
        $binary = Excel::raw(new RowsExport(['Mobile', 'Amount'], [[9876543210, 1500]]), ExcelFormat::XLSX);
        $path = tempnam(sys_get_temp_dir(), 'idt').'.xlsx';
        file_put_contents($path, $binary);
        $sheet = IOFactory::load($path)->getActiveSheet();
        @unlink($path);

        $this->assertSame('9876543210', $sheet->getCell('A2')->getValue());
        $this->assertSame(NumberFormat::FORMAT_TEXT, $sheet->getStyle('A50')->getNumberFormat()->getFormatCode());
        $this->assertSame(1500, $sheet->getCell('B2')->getValue());
    }

    public function test_an_import_reads_a_number_excel_made_of_an_account_number_as_its_digits(): void
    {
        $data = app(PersonBankingService::class)->normalise(['account_number' => 9876543210123456.0]);

        $this->assertSame('9876543210123456', $data['account_number'], 'no 9.8765432101235E+15');
    }
}
