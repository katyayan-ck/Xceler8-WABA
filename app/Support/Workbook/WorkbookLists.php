<?php

declare(strict_types=1);

namespace App\Support\Workbook;

use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Cell\DataValidation;
use PhpOffice\PhpSpreadsheet\NamedRange;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Protection;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

/**
 * Locked master dropdowns for exported workbooks (DEC-160, to-do 1.48). Every entry reads `CODE : Name`
 * (e.g. `DIESEL : Diesel`, DEC-173); importers pass the cell through code(), so a bare code, a synonym or an old
 * export (`CODE — Name`) still imports.
 *
 *   $lists = new WorkbookLists($book);
 *   $sheet->setCellValue('D2', WorkbookLists::label('DIESEL', 'Diesel'));   // 'DIESEL : Diesel'
 *   $lists->validate($sheet, 'D2:D500', $lists->add('LST_FUEL', 'Fuel', ['DIESEL' => 'Diesel', 'CNG' => 'CNG']), 'Fuel');
 *   WorkbookLists::lock($sheet, ['A', 'B'], 500);   // key columns locked, the rest editable
 *   $lists->hide();
 *
 *   WorkbookLists::code('DIESEL : Diesel') → 'DIESEL';  WorkbookLists::code('DIESEL — Diesel') → 'DIESEL' (old exports);
 *   WorkbookLists::code('DIESEL') → 'DIESEL'
 */
final class WorkbookLists
{
    /** Between the code and the name in a labelled cell (DEC-173, owner 17-10: `BMPL-0282 : Ranjan`). */
    public const SEPARATOR = ' : ';

    /** The separator of the exports before DEC-173 (an em dash with spaces); still read on import. */
    public const LEGACY_SEPARATOR = ' — ';

    private Worksheet $lists;

    private int $column = 0;

    /** Create the (later hidden) sheet that holds the lists. */
    public function __construct(private readonly Spreadsheet $book, string $title = 'Lists')
    {
        $this->lists = $book->getSheetByName($title) ?? $book->createSheet()->setTitle($title);
    }

    /** The labelled cell for a code: `CODE : Name`, or the code alone when the name is empty or identical. */
    public static function label(string $code, ?string $name = null): string
    {
        $code = trim($code);
        $name = trim((string) $name);

        return $name === '' || $name === $code ? $code : $code.self::SEPARATOR.$name;
    }

    /**
     * The code in a labelled cell: the text before the first ` : ` (or an old export's ` — `), or the cell unchanged (a
     * bare code, a number, blank). Importers call this on every dropdown / master column before resolving the value.
     */
    public static function code(mixed $cell): mixed
    {
        if (! is_string($cell)) {
            return $cell;
        }
        $at = self::separatorAt($cell);

        return $at === null ? $cell : trim(mb_substr($cell, 0, $at));
    }

    /** True when the cell is a `CODE : Name` (or old `CODE — Name`) label. */
    public static function isLabel(mixed $cell): bool
    {
        return is_string($cell) && self::separatorAt($cell) !== null;
    }

    /** Where the first separator (current or legacy) starts, or null. */
    private static function separatorAt(string $cell): ?int
    {
        $found = array_filter([mb_strpos($cell, self::SEPARATOR), mb_strpos($cell, self::LEGACY_SEPARATOR)], fn ($at) => $at !== false && $at > 0);

        return $found === [] ? null : (int) min($found);
    }

    /** An Excel expression giving the code part of a cell (for INDIRECT-driven dependent lists). */
    public static function codeFormula(string $cell): string
    {
        return 'LEFT('.$cell.',FIND("'.self::SEPARATOR.'",'.$cell.'&"'.self::SEPARATOR.'")-1)';
    }

    /**
     * Write one list (code => name) as `CODE : Name` entries under a named range; returns the validation formula.
     *
     * @param  array<string|int, string|null>  $codeToName
     */
    public function add(string $rangeName, string $title, array $codeToName): string
    {
        $this->column++;
        $letter = Coordinate::stringFromColumnIndex($this->column);
        $this->lists->setCellValue($letter.'1', $title);
        $row = 2;
        foreach ($codeToName as $code => $name) {
            $this->lists->setCellValueExplicit($letter.$row, self::label((string) $code, $name), DataType::TYPE_STRING);
            $row++;
        }
        $end = max(2, $row - 1);
        $this->book->addNamedRange(new NamedRange($rangeName, $this->lists, '$'.$letter.'$2:$'.$letter.'$'.$end));

        return '='.$rangeName;
    }

    /** A stop-on-error dropdown on a range (blank allowed). */
    public function validate(Worksheet $sheet, string $range, string $formula, string $label): void
    {
        $v = new DataValidation;
        $v->setType(DataValidation::TYPE_LIST)->setErrorStyle(DataValidation::STYLE_STOP)->setAllowBlank(true)
            ->setShowDropDown(true)->setShowErrorMessage(true)->setShowInputMessage(true)
            ->setErrorTitle($label.': pick from the list')
            ->setError('Choose a '.$label.' from the dropdown (the masters). New values are added in the masters first.')
            ->setPromptTitle($label)->setPrompt('Pick from the list')
            ->setFormula1($formula);
        $sheet->setDataValidation($range, $v);
    }

    /** Hide the list sheet and keep the first sheet active. */
    public function hide(): void
    {
        $this->lists->setSheetState(Worksheet::SHEETSTATE_HIDDEN);
        $this->book->setActiveSheetIndex(0);
    }

    /**
     * Protect a sheet so the header row and the key columns of the exported rows cannot be typed over; every other cell
     * stays editable, and the `$spare` empty rows below the data are fully editable (new rows, key columns included).
     * Sorting, filtering, resizing and inserting rows stay allowed.
     *
     * @param  list<string>  $lockedColumns  column letters
     */
    public static function lock(Worksheet $sheet, array $lockedColumns, int $lastRow, int $spare = 500): void
    {
        $lastColumn = Coordinate::columnIndexFromString($sheet->getHighestDataColumn());
        $lastRow = max(2, $lastRow);
        for ($c = 1; $c <= $lastColumn; $c++) {
            $letter = Coordinate::stringFromColumnIndex($c);
            if (! in_array($letter, $lockedColumns, true)) {
                $sheet->getStyle($letter.'2:'.$letter.$lastRow)->getProtection()->setLocked(Protection::PROTECTION_UNPROTECTED);
            }
        }
        if ($spare > 0) {
            $sheet->getStyle('A'.($lastRow + 1).':'.Coordinate::stringFromColumnIndex($lastColumn).($lastRow + $spare))
                ->getProtection()->setLocked(Protection::PROTECTION_UNPROTECTED);
        }
        $sheet->getProtection()->setSheet(true)
            ->setSort(false)->setAutoFilter(false)->setInsertRows(false)->setDeleteRows(false)
            ->setFormatColumns(false)->setFormatRows(false)->setFormatCells(false);
    }
}
