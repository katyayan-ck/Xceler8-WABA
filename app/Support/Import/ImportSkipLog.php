<?php

declare(strict_types=1);

namespace App\Support\Import;

use Illuminate\Support\Facades\Log;

/**
 * The one way a workbook import records a row it did not save (DEC-266, owner 12-11: "uniform all the skipping rows to
 * be stored in the Laravel log with the reason"): one `[import skip]` warning line per row — the import, the sheet, the
 * row number and the reason — plus the import run id. Never customer data (DEC-106): row numbers and reasons only.
 *
 *   ImportSkipLog::row('enquiry_workbook', 'Booking', 14, 'Booking Number is blank', ['import_log_id' => 7]);
 *   // [import skip] enquiry_workbook · Booking · row 14 — Booking Number is blank {"import_log_id":7}
 *
 * Grep the log for `[import skip]` (all imports) or `[import skip] oem_dms_workbook` (one import).
 */
final class ImportSkipLog
{
    /**
     * Log one skipped row (`$row` null = the whole sheet, e.g. its header was not found).
     *
     * @param  array<string, mixed>  $context  ids only (import_log_id …)
     */
    public static function row(string $import, string $sheet, ?int $row, string $reason, array $context = []): void
    {
        $where = $row === null ? $sheet : "{$sheet} · row {$row}";
        Log::warning("[import skip] {$import} · {$where} — {$reason}", $context);
    }
}
