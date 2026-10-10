<?php

namespace App\Imports\Iam;

use App\Services\IAM\PermissionCatalogueService;
use Illuminate\Support\Collection;
use Maatwebsite\Excel\Concerns\ToCollection;
use Maatwebsite\Excel\Concerns\WithHeadingRow;

/**
 * Reads the first sheet of a permission catalogue workbook (PermissionCatalogueExport) and hands the rows to
 * PermissionCatalogueService::applyDescriptions(); only descriptions are written (DEC-104).
 */
class PermissionCatalogueImport implements ToCollection, WithHeadingRow
{
    /** @var array{modules: int, processes: int, permissions: int, skipped: int} */
    private array $summary = ['modules' => 0, 'processes' => 0, 'permissions' => 0, 'skipped' => 0];

    /** Inject the catalogue service the sheet rows are written through. */
    public function __construct(private readonly PermissionCatalogueService $catalogue) {}

    /** @param  Collection<int, Collection<string, mixed>>  $rows */
    public function collection(Collection $rows): void
    {
        $this->summary = $this->catalogue->applyDescriptions($rows->map(fn (Collection $row) => $row->all()));
    }

    /** @return array{modules: int, processes: int, permissions: int, skipped: int} */
    public function summary(): array
    {
        return $this->summary;
    }
}
