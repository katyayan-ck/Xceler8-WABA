<?php

declare(strict_types=1);

namespace App\Support\Workbook;

/**
 * Find a sheet's header row (DEC-199, owner 19-10): owners' workbooks may start with blank rows or a title line, so the
 * header is the first of the top rows that carries every required label — compared without case, spaces or `*`
 * ("Emp Code*" = "emp code"). Readers built on `PricingWorkbookReader::header()` already do this through the header
 * registry; this helper is for the readers with their own column lists (org masters, users, accessories, Vehicle Info).
 *
 *   $at = HeaderRow::find($rows, ['Model Code']);   // index into $rows, or null when no top row has the labels
 */
final class HeaderRow
{
    /** How many non-blank top rows are searched. */
    public const SCAN = 25;

    /**
     * The index of the header row in $rows, or null.
     *
     * @param  array<int, array<int|string, mixed>>  $rows  sheet rows (cells by position or column letter)
     * @param  list<string>  $required  labels the header row must carry
     */
    public static function find(array $rows, array $required): ?int
    {
        $wanted = array_map([self::class, 'norm'], $required);
        $seen = 0;
        foreach ($rows as $index => $cells) {
            $labels = array_map(fn ($c) => self::norm((string) $c), array_filter($cells, fn ($c) => $c !== null && trim((string) $c) !== ''));
            if ($labels === []) {
                continue;   // a blank row at the top
            }
            if (array_diff($wanted, $labels) === []) {
                return $index;
            }
            if (++$seen >= self::SCAN) {
                return null;
            }
        }

        return null;
    }

    /** "Emp Code*" → "EMPCODE": upper-case letters and digits only. */
    public static function norm(string $label): string
    {
        return (string) preg_replace('/[^A-Z0-9]/', '', strtoupper($label));
    }
}
