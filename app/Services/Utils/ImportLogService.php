<?php

declare(strict_types=1);

namespace App\Services\Utils;

use App\Models\Core\ImportLog;
use App\Services\Platform\Notify\BusinessNotifier;

/**
 * Import runs (`import_logs`, the one log table of every import — DEC-234) — their only writer (DEC-177). The workbook
 * imports (accessories, the enquiry workbook through `EnquiryImportLogService`, the vehicle lists of DEC-233) and the
 * Google-sheet imports (`GoogleSheetPullService`: insurance, finance, RTO) start a run, record progress and finish it;
 * finishing tells the uploader how it went (DEC-214 R5).
 *
 *   $log = app(ImportLogService::class)->start(['user_id' => 3, 'filename' => 'acc.xlsx', 'import_type' => 'vehicle_accessories']);
 *   app(ImportLogService::class)->finish($log, ['status' => 'success', 'imported_count' => 120]);
 */
class ImportLogService
{
    /**
     * Start a run (status `processing`, started now).
     *
     * @param  array<string, mixed>  $values  user_id, filename, import_type, warnings …
     */
    public function start(array $values): ImportLog
    {
        $log = new ImportLog;
        $log->forceFill(['status' => 'processing', 'started_at' => now()] + $values)->save();

        return $log;
    }

    /**
     * Record a run that waits for the queue (status `queued`, not started yet) — the enquiry workbook upload.
     *
     * @param  array<string, mixed>  $values  user_id, filename, import_type, stored_path …
     */
    public function queue(array $values): ImportLog
    {
        $log = new ImportLog;
        $log->forceFill(['status' => 'queued'] + $values)->save();

        return $log;
    }

    /**
     * Record a running import's progress (counts, row messages, status) without finishing it — the page polls it.
     *
     * @param  array<string, mixed>  $values
     */
    public function progress(ImportLog $log, array $values): void
    {
        $log->forceFill($values)->save();
    }

    /**
     * Record a run's outcome (counts, errors, warnings, status, completion time) and tell the uploader.
     *
     * @param  array<string, mixed>  $values
     */
    public function finish(ImportLog $log, array $values): void
    {
        $log->forceFill($values)->save();
        // DEC-214 R5: tell the uploader how it went
        $ok = ! in_array(strtolower((string) $log->getAttribute('status')), ['failed', 'error'], true);
        app(BusinessNotifier::class)->importFinished($log->getAttribute('user_id') ? (int) $log->getAttribute('user_id') : null, $log->getImportTypeLabel(), $ok,
            (int) $log->getAttribute('imported_count'), (int) ($log->getAttribute('errors_count') ?: $log->getAttribute('skipped_count')),
            $ok ? '' : (string) ($log->getAttribute('error_message') ?: json_encode(array_slice((array) $log->getAttribute('errors'), 0, 2))));
    }
}
