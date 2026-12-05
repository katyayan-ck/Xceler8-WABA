<?php

namespace Tests\Unit\Support;

use App\Support\Workbook\TextColumns;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\NumberFormat;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * DEC-185 (owner 19-10): identifier columns are text in every workbook — found by header; amounts, counts and dates never.
 */
class TextColumnsTest extends TestCase
{
    /** @return array<string, array{string, bool}> */
    public static function headers(): array
    {
        return [
            'Aadhaar' => ['Aadhaar No', true],
            'PAN' => ['PAN', true],
            'GSTIN' => ['GSTIN', true],
            'GST No' => ['GST No', true],
            'mobile' => ['Personal Contact Number*', true],
            'IFSC' => ['IFSC Code', true],
            'bank account' => ['Bank Account Number', true],
            'OEM code' => ['OEM Code', true],
            'emp code key' => ['emp_code', true],
            'Mile ID' => ['OEM Mile ID', true],
            'biometric' => ['Biometric ID', true],
            'pincode' => ['Pin Code', true],
            'chassis' => ['Chassis No.', true],
            'camel key' => ['variantCode', true],
            'ex-showroom' => ['Ex-showroom Price', false],
            'GST %' => ['GST %', false],
            'GST amount' => ['GST', false],
            'registration fee' => ['Registration Fee', false],
            'OTF date' => ['OTF Date', false],
            'policy tenure' => ['Policy Tenure', false],
            'children' => ['No of Children', false],
            'seats' => ['Seating Capacity', false],
            'IDV' => ['IDV %', false],
            'insurance add-on premium' => ['Add On - Engine Protect', false],
            'engine no' => ['Engine No', true],
            'name' => ['Employee Name', false],
            'blood group' => ['Blood Group', false],
            'blank' => ['', false],
        ];
    }

    #[DataProvider('headers')]
    public function test_identifier_columns_are_found_by_header(string $header, bool $expected): void
    {
        $this->assertSame($expected, TextColumns::isIdentifier($header));
    }

    public function test_a_cell_excel_made_a_number_reads_back_as_its_digits(): void
    {
        $this->assertSame('123456789012', TextColumns::cellText(123456789012.0));
        $this->assertSame('9876543210123456', TextColumns::cellText(9876543210123456.0), 'no exponent for 16 digits');
        $this->assertSame('42', TextColumns::cellText(42));
        $this->assertSame(12.5, TextColumns::cellText(12.5), 'a fraction is not an identifier');
        $this->assertSame('ABCDE1234F', TextColumns::cellText('ABCDE1234F'));
        $this->assertNull(TextColumns::cellText(null));
    }

    public function test_apply_formats_identifier_columns_as_text_down_to_the_spare_rows(): void
    {
        $sheet = (new Spreadsheet)->getActiveSheet();
        $sheet->fromArray([['Aadhaar No', 'Ex-showroom Price', 'Mobile'], [123456789012, 500000, 9876543210]]);

        $this->assertSame(['A', 'C'], TextColumns::apply($sheet, 1, 10));

        $this->assertSame('123456789012', $sheet->getCell('A2')->getValue(), 'a number already written becomes text');
        $this->assertSame(500000, $sheet->getCell('B2')->getValue(), 'amounts stay numbers');
        $this->assertSame(NumberFormat::FORMAT_TEXT, $sheet->getStyle('A12')->getNumberFormat()->getFormatCode(), 'spare rows too');
        $this->assertNotSame(NumberFormat::FORMAT_TEXT, $sheet->getStyle('B2')->getNumberFormat()->getFormatCode());
        $this->assertNotSame(NumberFormat::FORMAT_TEXT, $sheet->getStyle('A1')->getNumberFormat()->getFormatCode(), 'the header row is left alone');
    }
}
