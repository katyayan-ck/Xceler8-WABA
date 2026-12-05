<?php

declare(strict_types=1);

namespace App\Services\Utils;

use App\Models\Core\ImportSheetHeader;
use App\Support\Entity\EntityService;
use App\Support\Entity\Field;

/**
 * The header rows of the last upload of each sheet of an import-page workbook without a Workbook headers registry
 * (CRM Data) — the only write path of `ImportSheetHeader` (DEC-297, DEC-050). Titles only, in the file's order; the
 * sheet's next blank export writes exactly these titles (owner 20-11: "only the headers will be saved and we will mirror
 * them"). The OEM workbooks keep theirs in the Workbook headers registry instead (`OemWorkbookImportService::capture()`).
 *
 *   $service = app(ImportSheetHeaderService::class);
 *   $service->remember('enquiry_workbook', 'Long', ['Enquiry Number', 'Customer Name', …], $logId);
 *   $service->last('enquiry_workbook', 'Long');   // ['Enquiry Number', 'Customer Name', …] or null before any upload
 *
 * @extends EntityService<ImportSheetHeader>
 */
final class ImportSheetHeaderService extends EntityService
{
    protected function model(): string
    {
        return ImportSheetHeader::class;
    }

    protected function naturalKey(): array
    {
        return ['workbook', 'sheet_name'];
    }

    /** Fields: the workbook (import type), the sheet name, its header titles (JSON list) and the run that sent them. */
    public function fields(): array
    {
        return [
            Field::text('workbook', 50)->label('Workbook')->required(),
            Field::text('sheet_name', 100)->label('Sheet')->required(),
            Field::json('headers')->label('Header titles')->required(),
            Field::integer('import_log_id')->label('Import run'),
        ];
    }

    /**
     * Store the header row of one uploaded sheet (replacing the earlier one). Blank titles are kept as '' so the column
     * positions of the file survive; trailing blank titles are dropped.
     *
     * @param  list<mixed>  $titles  the header cells, in column order
     */
    public function remember(string $workbook, string $sheet, array $titles, ?int $importLogId = null): ImportSheetHeader
    {
        $titles = array_map(fn ($title): string => trim((string) $title), $titles);
        while ($titles !== [] && end($titles) === '') {
            array_pop($titles);
        }

        /** @var ImportSheetHeader */
        return $this->upsert(['workbook' => $workbook, 'sheet_name' => $sheet, 'headers' => $titles, 'import_log_id' => $importLogId]);
    }

    /**
     * The header titles of the sheet's last upload, or null before its first upload.
     *
     * @return list<string>|null
     */
    public function last(string $workbook, string $sheet): ?array
    {
        $row = ImportSheetHeader::query()->where('workbook', $workbook)->where('sheet_name', $sheet)->first(['headers']);
        $headers = $row?->headers;

        return is_array($headers) && $headers !== [] ? array_map('strval', $headers) : null;
    }
}
