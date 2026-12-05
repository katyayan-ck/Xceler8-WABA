<?php

namespace App\Exports\Iam;

use App\Services\IAM\PermissionCatalogueService;
use App\Support\Workbook\TextColumnsOnExport;
use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithEvents;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithTitle;

/**
 * The permission catalogue workbook (DEC-104): module → process → permission with the three descriptions. Edit the
 * description columns and import it back on the Permissions screen (PermissionCatalogueImport).
 */
class PermissionCatalogueExport implements FromArray, ShouldAutoSize, WithEvents, WithHeadings, WithTitle
{
    use TextColumnsOnExport;   // DEC-185: identifier columns stay text

    /** Inject the catalogue service the sheet rows come from. */
    public function __construct(private readonly PermissionCatalogueService $catalogue) {}

    /** @return list<array<int, string>> */
    public function array(): array
    {
        return $this->catalogue->rows();
    }

    /** @return list<string> */
    public function headings(): array
    {
        return PermissionCatalogueService::HEADINGS;
    }

    /** The sheet name of the permission catalogue. */
    public function title(): string
    {
        return PermissionCatalogueService::SHEET;
    }
}
