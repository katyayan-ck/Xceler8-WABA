<?php

namespace App\Services\Sales\Enquiry;

use App\Models\Core\ImportLog;
use App\Services\Utils\ImportLogService;

/**
 * The enquiry workbook's run log — now rows of the single `import_logs` table (`import_type` = enquiry_workbook);
 * `xlr8_crm_import_logs` is no longer written (its runs were copied in, DEC-234). Keeps its old interface (queue / update) and its old field names, so
 * ImportEnquiriesJob and its callers did not change: file_name, total_rows, processed_rows, stats, error_message,
 * status 'completed' are mapped onto the unified columns here. The writes go through ImportLogService (the table's one
 * writer, DEC-177 / DEC-234), whose finish() tells the uploader how the run went (DEC-214 R5).
 */
class EnquiryImportLogService
{
    public const TYPE = 'enquiry_workbook';

    /** Old field name => `import_logs` column. */
    private const FIELDS = [
        'file_name' => 'filename',
        'total_rows' => 'total_records',
        'processed_rows' => 'processed_count',
        'stats' => 'stats',
        'error_message' => 'error_message',
        'status' => 'status',
        'stored_path' => 'stored_path',
        'errors' => 'errors',   // DEC-266: the skipped rows with their reason (an array — never json_encode it, BUG-152)
    ];

    /** Record a queued upload; returns the log id the job reports on. */
    public function queue(string $fileName, string $storedPath, ?int $userId): int
    {
        return (int) app(ImportLogService::class)->queue([
            'import_type' => self::TYPE,
            'user_id' => $userId,
            'filename' => mb_substr($fileName, 0, 255),
            'stored_path' => $storedPath,
        ])->id;
    }

    /** Report on one run (progress, totals, stats, final status). */
    public function update(int $id, array $values): void
    {
        $log = ImportLog::query()->find($id);
        if (! $log) {
            return;
        }

        $data = [];
        foreach ($values as $key => $value) {
            if (isset(self::FIELDS[$key])) {
                $data[self::FIELDS[$key]] = $value;
            }
        }

        if (array_key_exists('stats', $data) && is_string($data['stats'])) {
            $data['stats'] = json_decode($data['stats'], true);   // the model casts `stats` to array
        }

        if (isset($data['status'])) {
            $data['status'] = match ($data['status']) {
                'completed' => $this->finalStatus($data['stats'] ?? $log->stats),
                default => $data['status'],
            };

            if ($data['status'] === 'processing' && ! $log->started_at) {
                $data['started_at'] = now();
            }
            if (in_array($data['status'], ['success', 'partial', 'failed'], true)) {
                $data['completed_at'] = now();
                $data['duration_seconds'] = $log->started_at ? (int) $log->started_at->diffInSeconds(now(), true) : null;
                $data['stored_path'] = null;   // the job deletes the file when it ends
                $data += $this->totals($data['stats'] ?? $log->stats);
            }
        }

        $logs = app(ImportLogService::class);
        if (in_array($data['status'] ?? null, ['success', 'partial', 'failed'], true)) {
            $logs->finish($log, $data);

            return;
        }
        $logs->progress($log, $data);
    }

    /** success, or partial when a sheet skipped rows. */
    private function finalStatus(?array $stats): string
    {
        return ($this->totals($stats)['skipped_count'] ?? 0) > 0 ? 'partial' : 'success';
    }

    /** Sum of the per-sheet counts into the list columns. */
    private function totals(?array $stats): array
    {
        $imported = $skipped = 0;
        foreach ((array) $stats as $sheet) {
            $imported += (int) ($sheet['inserted'] ?? 0) + (int) ($sheet['updated'] ?? 0);
            $skipped += (int) ($sheet['skipped'] ?? 0);
        }

        return ['imported_count' => $imported, 'skipped_count' => $skipped];
    }
}
