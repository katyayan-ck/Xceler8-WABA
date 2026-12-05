<?php

namespace App\Exports\Platform;

use App\Support\Workbook\TextColumnsOnExport;
use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithEvents;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithTitle;

/**
 * A plain sheet from headings + rows (approval report, import error sheet, power-sheet template).
 */
class RowsExport implements FromArray, ShouldAutoSize, WithEvents, WithHeadings, WithTitle
{
    use TextColumnsOnExport;   // DEC-185: identifier columns stay text

    /**
     * @param  list<string>  $headings
     * @param  list<array<int|string, mixed>>  $rows
     */
    public function __construct(private readonly array $headings, private readonly array $rows, private readonly string $title = 'Sheet1') {}

    /** The rows, each as a plain list of values. */
    public function array(): array
    {
        return array_map('array_values', $this->rows);
    }

    /** The heading row. */
    public function headings(): array
    {
        return $this->headings;
    }

    /** The sheet title (cut to Excel's 31 characters). */
    public function title(): string
    {
        return mb_substr($this->title, 0, 31);
    }
}
