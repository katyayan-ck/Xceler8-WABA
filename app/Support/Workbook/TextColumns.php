<?php

declare(strict_types=1);

namespace App\Support\Workbook;

use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\NumberFormat;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

/**
 * Identifier values stay text in every workbook (DEC-185, owner 19-10): Aadhaar, PAN, GSTIN, mobile, IFSC, bank account,
 * OEM / master codes, Emp Code, Mile ID, biometric ID, UAN / PF / ESI, pincode, chassis / engine, document numbers.
 * Excel turns a typed 12-digit number into `1.23457E+11`, drops leading zeros and keeps only 15 digits — so:
 *
 * - **export:** `apply($sheet)` after the data is written — every identifier column (found by its header) is formatted
 *   Text (`@`) down to the spare rows, and a number already in it becomes its digits as text;
 * - **import:** `cellText($value)` turns a cell Excel already made a number back into its digits (no exponent / `.0`) —
 *   `EntityService` runs it on every input, so every import through an entity service gets it.
 *
 *   TextColumns::apply($sheet);                     // headers in row 1, 500 spare rows below the data
 *   TextColumns::isIdentifier('Aadhaar No');        // true;  'Ex-showroom Price' → false; 'GST %' → false
 *   TextColumns::cellText(123456789012.0);          // '123456789012'
 */
final class TextColumns
{
    /** Spare rows below the data that keep the Text format (new rows typed later). */
    public const SPARE_ROWS = 500;

    /** @var list<string> a header word that makes the column an identifier */
    private const ID_WORDS = [
        'aadhaar', 'aadhar', 'pan', 'tan', 'gstin', 'mobile', 'phone', 'whatsapp', 'contact', 'ifsc', 'account', 'uan',
        'esi', 'pf', 'pincode', 'pin', 'zip', 'chassis', 'engine', 'vin', 'otf', 'votf', 'dms', 'biometric', 'mile',
        'code', 'codes', 'no', 'number', 'id', 'policy', 'registration', 'hsn', 'sac', 'imei', 'passport',
    ];

    /**
     * @var list<string> a header word that makes the column an amount, a count or a date — never an identifier (a number
     *                   or a date formatted as text would break sums and dates: `Registration Fee`, `OTF Date`, `No of …`)
     */
    private const NOT_ID_WORDS = [
        'amount', 'amt', 'price', 'pct', 'percent', 'percentage', 'rate', 'total', 'value', 'premium', 'discount', 'charge',
        'charges', 'fee', 'fees', 'fine', 'penalty', 'rebate', 'bonus', 'subsidy', 'commission', 'incentive', 'payout',
        'emi', 'loan', 'salary', 'income', 'cess', 'surcharge', 'scheme', 'tax', 'gst', 'mrp', 'cost', 'paid', 'due',
        'balance', 'limit', 'margin', 'freight', 'factor', 'qty', 'quantity', 'count', 'of', 'age', 'idv', 'gvw', 'cc',
        'capacity', 'seats', 'seating', 'wheels', 'weight', 'kg', 'km', 'kms', 'kw', 'kwh', 'tenure', 'term', 'period',
        'days', 'day', 'months', 'month', 'years', 'year', 'date', 'dated', 'time', 'timestamp', 'dob', 'doj', 'wef', 'expiry',
        'add', 'addon', 'cover', 'protect', 'protection', 'od', 'tp',   // insurance premium heads (`Add On - Engine Protect`)
    ];

    /** @var list<string> whole headers (normalised) that are identifiers despite an amount word (`GSTIN` is caught above) */
    private const ID_HEADERS = ['gstno', 'gstnumber'];

    /** True when a header (or row key) names an identifier column. */
    public static function isIdentifier(string $header): bool
    {
        $words = self::words($header);
        if ($words === []) {
            return false;
        }
        if (in_array(implode('', $words), self::ID_HEADERS, true)) {
            return true;
        }
        if (array_intersect($words, self::NOT_ID_WORDS) !== [] || str_contains($header, '%')) {
            return false;
        }

        return array_intersect($words, self::ID_WORDS) !== [];
    }

    /**
     * Format every identifier column of $sheet as Text from the row below the header to the last data row + spare rows;
     * a whole number already written there becomes its digits as text. Returns the column letters it formatted.
     *
     * @return list<string>
     */
    public static function apply(Worksheet $sheet, int $headerRow = 1, int $spareRows = self::SPARE_ROWS): array
    {
        $lastData = max($headerRow, $sheet->getHighestDataRow());
        $lastColumn = Coordinate::columnIndexFromString($sheet->getHighestDataColumn($headerRow));
        $formatted = [];
        for ($c = 1; $c <= $lastColumn; $c++) {
            $letter = Coordinate::stringFromColumnIndex($c);
            if (! self::isIdentifier((string) $sheet->getCell($letter.$headerRow)->getValue())) {
                continue;
            }
            for ($r = $headerRow + 1; $r <= $lastData; $r++) {
                $cell = $sheet->getCell($letter.$r);
                $value = $cell->getValue();
                if (is_int($value) || is_float($value)) {
                    $cell->setValueExplicit(self::cellText($value), DataType::TYPE_STRING);
                }
            }
            $sheet->getStyle($letter.($headerRow + 1).':'.$letter.($lastData + $spareRows))->getNumberFormat()->setFormatCode(NumberFormat::FORMAT_TEXT);
            $formatted[] = $letter;
        }

        return $formatted;
    }

    /**
     * `apply()` on every sheet of a workbook (headers in row 1) — the one line every PhpSpreadsheet export runs before it
     * saves. List / instruction sheets are harmless: only columns whose header names an identifier change.
     */
    public static function applyBook(Spreadsheet $book, int $headerRow = 1, int $spareRows = self::SPARE_ROWS): void
    {
        foreach ($book->getAllSheets() as $sheet) {
            self::apply($sheet, $headerRow, $spareRows);
        }
    }

    /**
     * A cell value as text without Excel's number damage: a whole number becomes its digits (`123456789012.0` →
     * `'123456789012'`, `9.876543210123E+15` → `'9876543210123000'`), anything else is returned unchanged.
     */
    public static function cellText(mixed $value): mixed
    {
        if (is_int($value)) {
            return (string) $value;
        }
        if (is_float($value) && is_finite($value) && floor($value) === $value && abs($value) < 1e19) {
            return sprintf('%.0f', $value);
        }

        return $value;
    }

    /** @return list<string> the header's lower-case words (`AadhaarNo`, `aadhaar_no` and `Aadhaar No.` all give aadhaar, no) */
    private static function words(string $header): array
    {
        $spaced = (string) preg_replace('/([a-z])([A-Z])/', '$1 $2', $header);

        return array_values(array_filter(preg_split('/[^a-z0-9]+/', strtolower($spaced)) ?: [], fn (string $w) => $w !== ''));
    }
}
