<?php

namespace App\Exports;

use App\Services\Vehicle\AccessoryExportService;
use App\Support\Workbook\TextColumnsOnExport;
use Maatwebsite\Excel\Concerns\FromCollection;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithEvents;
use Maatwebsite\Excel\Concerns\WithHeadings;

/** The vehicle accessories export (one row per accessory × scope). */
class VehicleAccessoriesExport implements FromCollection, ShouldAutoSize, WithEvents, WithHeadings
{
    use TextColumnsOnExport;   // DEC-185: identifier columns stay text

    /** An export over AccessoryExportService with filters (active rows first by default). */
    public function __construct(
        protected AccessoryExportService $service,
        protected array $filters = [],
        protected bool $activeFirst = true
    ) {}

    /** The export rows. */
    public function collection()
    {
        return collect($this->service->rows($this->activeFirst, $this->filters));
    }

    /** The heading row (segment, model, variant, part no., …). */
    public function headings(): array
    {
        return [
            'SEGMENT',
            'MODEL',
            'Variant',
            'DISPLAY NAME',
            'ITEM NAME',
            'PART NO.',
            'Set Qty',
            'NDP',
            'MRP (ROUNDED)',
            'STATUS',
        ];
    }
}
