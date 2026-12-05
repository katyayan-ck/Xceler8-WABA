<?php

declare(strict_types=1);

namespace App\Support\Workbook;

use App\Jobs\ImportEnquiriesJob;
use App\Models\Vehicle\Pricing\SheetHeader;
use App\Services\Org\UsersWorkbook\UsersWorkbookColumns;
use App\Services\Platform\Approval\PowerSheetImportService;
use App\Services\Sales\Booking\Import\GoogleSheetPullService;
use App\Services\Sales\OemReports\OemSheets;
use App\Services\Utils\FoundationWorkbookService;
use App\Services\Vehicle\AccessoryService;
use App\Services\Vehicle\Pricing\SheetHeaderRecordService;
use App\Services\Vehicle\Pricing\SheetHeaderService;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Owner-editable titles for the workbooks whose columns are defined in code (DEC-215, finding D-04).
 *
 * The readers of the users workbook, the accessory catalogue, the approval power sheet, the foundation-master sheets,
 * the enquiry import sheets (`ENQUIRY_{TYPE}`) and the RTO sheet tabs (`RTO_MANUAL` / `RTO_HSRP` / `RTO_VAHAN`, DEC-221) keep
 * their own column lists. In front of their header matching, `apply()` replaces any header cell that matches one of
 * the sheet's registry titles or aliases (Utilities → Workbook headers, `xlr8_vehicle_pricing_sheet_headers`) by the
 * reader's own title for that column — so "Employee Code" becomes "Emp Code*" and the reader's matching is unchanged.
 * `register()` creates the registry rows of these sheets from the code (never required; the title stays the code's,
 * only "other accepted titles" are edited).
 *
 *   $cells = SheetAliases::apply('USERS', $headerRow, UsersWorkbookColumns::workbookHeaders());
 */
final class SheetAliases
{
    /** Registry sheet codes of the fixed (non-foundation) code-defined workbooks. */
    public const USERS = 'USERS';

    public const ACCESSORIES = 'ACCESSORIES';

    public const POWER_SHEET = 'POWER_SHEET';

    /**
     * The header cells with every registered alias replaced by the reader's own title of that column. Cells that match
     * nothing, or a column the reader does not know, are returned unchanged; keys are kept. A registry failure (table
     * missing, cache down) never stops an import: the cells come back as they were.
     *
     * @param  array<int|string, mixed>  $cells  one header row
     * @param  array<string, string>  $columns  field code => the reader's title
     * @return array<int|string, mixed>
     */
    public static function apply(string $sheetCode, array $cells, array $columns): array
    {
        try {
            $headers = app(SheetHeaderService::class);
            $map = $headers->labelMap($sheetCode);
        } catch (Throwable $e) {
            Log::warning('[SheetAliases] registry not read', ['sheet' => $sheetCode, 'error' => $e->getMessage()]);

            return $cells;
        }
        if ($map === []) {
            return $cells;
        }
        foreach ($cells as $i => $cell) {
            if (! is_scalar($cell)) {
                continue;
            }
            $norm = $headers->normalizeLabel($cell);
            $field = $map[$norm] ?? null;
            if ($field !== null && isset($columns[$field]) && $headers->normalizeLabel($columns[$field]) !== $norm) {
                $cells[$i] = $columns[$field];
            }
        }

        return $cells;
    }

    /** True for a registry sheet whose columns are defined in code (its column title is not edited on the screen). */
    public static function isCodeSheet(string $sheetCode): bool
    {
        $sheetCode = strtoupper(trim($sheetCode));

        return in_array($sheetCode, [self::USERS, self::ACCESSORIES, self::POWER_SHEET], true) || str_starts_with($sheetCode, 'FOUNDATION_') || str_starts_with($sheetCode, 'ENQUIRY_')
            || (class_exists(GoogleSheetPullService::class) && isset(GoogleSheetPullService::RTO_COLUMNS[$sheetCode]))   // DEC-221 / DEC-234: the RTO sheet tabs (absent in the WABA edition, DEC-355)
            || OemSheets::isSheetCode($sheetCode);   // DEC-265: the OEM report workbooks
    }

    /**
     * Every code-defined sheet's columns.
     *
     * @return array<string, array<string, string>> sheet code => field code => title
     */
    public static function catalogue(): array
    {
        return [
            self::USERS => UsersWorkbookColumns::workbookHeaders(),
            self::ACCESSORIES => AccessoryService::COLUMNS,
            self::POWER_SHEET => self::powerSheetColumns(),
        ] + app(FoundationWorkbookService::class)->sheetColumns() + ImportEnquiriesJob::registryColumns()
            + (class_exists(GoogleSheetPullService::class) ? GoogleSheetPullService::RTO_COLUMNS : [])   // DEC-355: not in the WABA edition
            + OemSheets::registryColumns();   // DEC-265: the OEM report workbooks
    }

    /**
     * The power sheet's columns: its canonical keys with the template's titles (same order).
     *
     * @return array<string, string>
     */
    public static function powerSheetColumns(): array
    {
        return array_combine(array_keys(PowerSheetImportService::HEADERS), PowerSheetImportService::TEMPLATE_HEADINGS);
    }

    /** `register()` for a screen: a failure is logged, never shown (the screen still lists what is there). */
    public static function registerQuietly(): void
    {
        try {
            self::register();
        } catch (Throwable $e) {
            Log::warning('[SheetAliases] registration failed', ['error' => $e->getMessage()]);
        }
    }

    /**
     * Create the missing registry rows of the code-defined sheets (idempotent; existing rows and their aliases are kept).
     *
     * @return int rows created
     */
    public static function register(): int
    {
        $service = app(SheetHeaderRecordService::class);
        $created = 0;
        foreach (self::catalogue() as $sheet => $columns) {
            $known = SheetHeader::query()->where('sheet_code', $sheet)->pluck('field_code')->all();
            $order = 0;
            foreach ($columns as $field => $title) {
                $order += 10;
                if (in_array($field, $known, true)) {
                    continue;
                }
                $service->create(['sheet_code' => $sheet, 'field_code' => $field, 'label' => $title, 'aliases' => [],
                    'data_type' => 'string', 'is_required' => false, 'sort_order' => $order, 'is_active' => true]);
                $created++;
            }
        }

        return $created;
    }
}
