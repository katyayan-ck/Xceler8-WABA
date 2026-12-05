<?php

declare(strict_types=1);

namespace App\Support\Workbook;

use Maatwebsite\Excel\Events\AfterSheet;

/**
 * DEC-185 for Laravel Excel exports: after the sheet is written, its identifier columns become text (`TextColumns::apply`).
 * The export also implements `Maatwebsite\Excel\Concerns\WithEvents`.
 *
 *   class RowsExport implements FromArray, WithHeadings, WithEvents
 *   {
 *       use TextColumnsOnExport;
 *   }
 */
trait TextColumnsOnExport
{
    /** @return array<class-string, callable> */
    public function registerEvents(): array
    {
        return [AfterSheet::class => fn (AfterSheet $event) => TextColumns::apply($event->sheet->getDelegate())];
    }
}
