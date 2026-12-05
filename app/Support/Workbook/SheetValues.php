<?php

declare(strict_types=1);

namespace App\Support\Workbook;

use Carbon\Carbon;
use DateTime;
use PhpOffice\PhpSpreadsheet\Shared\Date;
use Throwable;

/**
 * Cell values of the Google-sheet pulls (finance, insurance, RTO — DEC-221): dates in the shapes the sheets use and
 * rupee amounts, read the same way by every importer.
 *
 *   SheetValues::date('05/10/2026');   // '2026-10-05'
 *   SheetValues::amount('₹ 1,250.60'); // 1251
 */
final class SheetValues
{
    /** Values that mean "no date". */
    private const NO_DATE = ['na', 'n/a', 'nil', '-', '--', 'none', '31-dec-1899'];

    /** The shapes tried in order (day first, as the sheets write them). */
    private const FORMATS = ['d/m/Y', 'd-m-Y', 'd/m/y', 'd-M-Y', 'd M Y', 'Y-m-d', 'Y-m-d H:i:s', 'm/d/Y'];

    /** A sheet date as `Y-m-d` (an Excel serial, a typed date, `5-Oct-26` …), or null when blank / unreadable / outside 2000–2100. */
    public static function date(mixed $raw): ?string
    {
        $raw = trim((string) $raw);
        if ($raw === '' || in_array(strtolower($raw), self::NO_DATE, true)) {
            return null;
        }
        if (is_numeric($raw)) {
            try {
                $date = Date::excelToDateTimeObject((float) $raw);
                if (self::inRange($date)) {
                    return $date->format('Y-m-d');
                }
            } catch (Throwable) {
            }
        }
        foreach (self::FORMATS as $format) {
            $date = DateTime::createFromFormat($format, $raw);
            if ($date !== false && self::inRange($date)) {
                return $date->format('Y-m-d');
            }
        }
        if (preg_match('/^(\d{1,2})[-\/]([A-Za-z]{3})[-\/](\d{2})$/', $raw, $m)) {
            $date = DateTime::createFromFormat('j-M-Y', $m[1].'-'.$m[2].'-20'.$m[3]);
            if ($date !== false) {
                return $date->format('Y-m-d');
            }
        }
        if (preg_match('/^(\d{1,2})\/(\d{2})\/(\d{2})$/', $raw, $m)) {
            $date = DateTime::createFromFormat('d/m/Y', $m[1].'/'.$m[2].'/20'.$m[3]);
            if ($date !== false) {
                return $date->format('Y-m-d');
            }
        }
        try {
            $date = Carbon::parse($raw);

            return self::inRange($date) ? $date->format('Y-m-d') : null;
        } catch (Throwable) {
            return null;
        }
    }

    /** A whole-rupee amount (symbols and commas dropped, rounded), or null when blank, "0" (as the pulls always read it) or not a number. */
    public static function amount(mixed $raw): ?int
    {
        if (empty($raw)) {
            return null;
        }
        $clean = (string) preg_replace('/[^0-9.]/', '', (string) $raw);

        return $clean !== '' && is_numeric($clean) ? (int) round((float) $clean) : null;
    }

    private static function inRange(\DateTimeInterface $date): bool
    {
        $year = (int) $date->format('Y');

        return $year >= 2000 && $year <= 2100;
    }
}
