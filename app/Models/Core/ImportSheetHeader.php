<?php

declare(strict_types=1);

namespace App\Models\Core;

use App\Models\BaseModel;
use App\Services\Utils\ImportSheetHeaderService;

/**
 * The header row of the last upload of one sheet of an import-page workbook (DEC-297): titles only, in the file's order,
 * mirrored by the sheet's next blank export. Written only by `ImportSheetHeaderService` (DEC-050).
 *
 * @property string $workbook
 * @property string $sheet_name
 * @property list<string> $headers
 * @property ?int $import_log_id
 */
class ImportSheetHeader extends BaseModel
{
    protected $table = 'xlr8_utils_import_sheet_headers';

    protected string $entityService = ImportSheetHeaderService::class;

    protected $fillable = ['workbook', 'sheet_name', 'headers', 'import_log_id'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return array_merge(parent::casts(), ['headers' => 'array', 'import_log_id' => 'integer']);
    }
}
