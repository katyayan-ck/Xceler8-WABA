<?php

declare(strict_types=1);

namespace App\Support\Workbook;

use Carbon\Carbon;
use PhpOffice\PhpSpreadsheet\Shared\Date as ExcelDate;
use Throwable;

/**
 * One date reader for every Google-sheet import (Insurance, Finance, RTO — 03-11-2026): blank placeholders are blank,
 * then SheetValues::date(), then the day-first text formats the sheets use (dd/mm/yyyy with or without time, AM/PM,
 * dd-Mon-yy, Excel serials, ISO). A slash date is never read month-first (03/11/2026 = 3 November).
 *
 *   SheetDate::read('03/11/2026 2:05 PM');   // '2026-11-03 14:05:00'
 *   SheetDate::read('NA');                   // null (blank, not an error)
 *   SheetDate::isBlank('-');                 // true
 *
 * The OEM report workbooks (DEC-265) are month-first instead: `readMonthFirst()`.
 */
final class SheetDate
{
    /** Values that mean "no date" in the sheets. */
    public const BLANKS = ['', '-', '--', 'na', 'n/a', 'nil', 'null', 'none', '0', 'nat', '00-00-0000', '00/00/0000', '0000-00-00', '0000-00-00 00:00:00'];

    /** Day-first text formats (a 4-digit-year format never reads "25" as year 0025: years before 1900 are refused). */
    private const FORMATS = [
        'd/m/Y H:i:s', 'd/m/Y H:i', 'd/m/Y h:i:s A', 'd/m/Y h:i A', 'd/m/Y',
        'd-m-Y H:i:s', 'd-m-Y H:i', 'd-m-Y h:i:s A', 'd-m-Y h:i A', 'd-m-Y',
        'd.m.Y H:i:s', 'd.m.Y', 'd/m/y', 'd-m-y',
        'd-M-Y H:i:s', 'd-M-Y H:i', 'd-M-Y', 'd-M-y H:i', 'd-M-y',
        'd M Y H:i:s', 'd M Y H:i', 'd M Y', 'd F Y', 'M d, Y', 'F d, Y',
        'Y-m-d H:i:s', 'Y-m-d H:i', 'Y-m-d', 'Y/m/d H:i:s', 'Y/m/d',
    ];

    /** The cell means "no date" (blank, or one of the blank markers such as "-" or "NA"). */
    public static function isBlank(mixed $raw): bool
    {
        return in_array(strtolower(trim((string) $raw)), self::BLANKS, true);
    }

    /** The date as `Y-m-d H:i:s`, or null when blank or not readable. */
    public static function read(mixed $raw): ?string
    {
        if ($raw === null || self::isBlank($raw)) {
            return null;
        }
        $value = trim((string) $raw);

        return SheetValues::date($value) ?? self::fallback($value);
    }

    private static function fallback(string $value): ?string
    {
        $value = (string) preg_replace('/\s+/', ' ', str_replace(['T', '.000Z'], [' ', ''], $value));

        if (is_numeric($value) && (float) $value > 1000 && (float) $value < 100000) {
            try {
                return Carbon::instance(ExcelDate::excelToDateTimeObject((float) $value))->format('Y-m-d H:i:s');
            } catch (Throwable) {
                return null;
            }
        }

        foreach (self::FORMATS as $format) {
            $date = \DateTime::createFromFormat('!'.$format, $value);
            $errors = \DateTime::getLastErrors();
            if ($date !== false && (! $errors || ($errors['warning_count'] === 0 && $errors['error_count'] === 0))
                && (int) $date->format('Y') >= 1900) {
                return $date->format('Y-m-d H:i:s');
            }
        }

        // last resort — never for a slash date, which PHP would read month-first
        if (! preg_match('#^\d{1,2}/\d{1,2}/#', $value)) {
            try {
                return Carbon::parse($value)->format('Y-m-d H:i:s');
            } catch (Throwable) {
            }
        }

        return null;
    }

    /**
     * Month-first text formats of the OEM report exports (DEC-265, owner 12-11: a date written only in numbers is
     * month / day / year — `4/6/2026 5:06:44 PM` = 6 April); a month written as a name is read as written
     * (`25/Dec/25`, `14-Apr-26`); `31.12.9999` is day-first.
     */
    private const US_FORMATS = [
        'n/j/Y g:i:s A', 'n/j/Y g:i A', 'n/j/Y H:i:s', 'n/j/Y H:i', 'n/j/Y', 'n/j/y', 'n-j-Y',
        'j/M/y', 'j/M/Y', 'j-M-y', 'j-M-Y', 'j-M-Y H:i:s', 'j-M-y H:i', 'j M Y', 'j/M/y H:i:s', 'j/M/Y H:i:s',
        'd.m.Y', 'Y-m-d H:i:s', 'Y-m-d H:i', 'Y-m-d',
    ];

    /**
     * A date of the OEM report workbooks (DEC-265) as `Y-m-d H:i:s`, or null when blank or not readable: an Excel serial,
     * then the month-first formats (`US_FORMATS`). Never guesses day-first for a numeric slash date.
     *
     *   SheetDate::readMonthFirst('4/6/2026 5:06:44 PM');   // '2026-04-06 17:06:44'
     *   SheetDate::readMonthFirst('25/Dec/25');             // '2025-12-25 00:00:00'
     */
    public static function readMonthFirst(mixed $raw): ?string
    {
        if ($raw === null || self::isBlank($raw)) {
            return null;
        }
        $value = (string) preg_replace('/\s+/', ' ', trim((string) $raw));
        if (is_numeric($value) && (float) $value > 1000 && (float) $value < 2958466) {
            try {
                return Carbon::instance(ExcelDate::excelToDateTimeObject((float) $value))->format('Y-m-d H:i:s');
            } catch (Throwable) {
                return null;
            }
        }
        // BUG-329 (owner 28-11): text typed with dashes / dots and a 2-digit year ("13-04-26 21:42") is day-first, year
        // 20xx; slash dates keep the month-first rule below (DEC-265)
        if (preg_match('/^(\d{1,2})[-.](\d{1,2})[-.](\d{2})(?: (\d{1,2}):(\d{2})(?::(\d{2}))?)?$/', $value, $m)) {
            [$day, $month, $year] = [(int) $m[1], (int) $m[2], 2000 + (int) $m[3]];
            if (! checkdate($month, $day, $year) || (int) ($m[4] ?? 0) > 23 || (int) ($m[5] ?? 0) > 59) {
                return null;
            }

            return sprintf('%04d-%02d-%02d %02d:%02d:%02d', $year, $month, $day, (int) ($m[4] ?? 0), (int) ($m[5] ?? 0), (int) ($m[6] ?? 0));
        }
        foreach (self::US_FORMATS as $format) {
            $date = \DateTime::createFromFormat('!'.$format, $value);
            $errors = \DateTime::getLastErrors();
            if ($date !== false && (! $errors || ($errors['warning_count'] === 0 && $errors['error_count'] === 0))
                && (int) $date->format('Y') >= 1900) {
                return $date->format('Y-m-d H:i:s');
            }
        }

        return null;
    }
}
