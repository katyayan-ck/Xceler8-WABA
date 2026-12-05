<?php

// FILE PATH: app/Jobs/ImportEnquiriesJob.php

namespace App\Jobs;

use App\Models\CRM\Enquiry;
use App\Models\CRM\EnquiryFollowup;
use App\Models\CRM\OtfBooking;
use App\Models\CRM\TestDrive;
use App\Models\Utilities\KeyValue\Keyvalue;
use App\Services\Sales\Enquiry\EnquiryFollowupService;
use App\Services\Sales\Enquiry\EnquiryImportLogService;
use App\Services\Sales\Enquiry\EnquiryService;
use App\Services\Sales\Enquiry\OtfBookingService;
use App\Services\Sales\Enquiry\OtfLiveBookingService;
use App\Services\Sales\TestDrive\TestDriveService;
use App\Services\Utils\ImportSheetHeaderService;
use App\Services\Utils\KeyvalueService;
use App\Support\Import\ImportSkipLog;
use App\Support\Workbook\EnquiryWorkbookTemplate;
use App\Support\Workbook\SheetAliases;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;
use PhpOffice\PhpSpreadsheet\Reader\Xlsx;
use PhpOffice\PhpSpreadsheet\Shared\Date;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

/**
 * Queued import of the CRM enquiry workbook (virtual-number, hyperlocal and quick-enquiry sheets) into
 * `xlr8_crm_enquiries`, chunked, with progress and stats on its `import_logs` row (import_type `enquiry_workbook`,
 * written through EnquiryImportLogService — the single import log table, 03-11-2026).
 * DEC-180 (owner 18-10): every row is saved through its write path — enquiries `EnquiryService`, follow-ups
 * `EnquiryFollowupService`, test drives `TestDriveService`, OTF bookings `OtfBookingService` — in "format, never
 * reject" mode (`importLeniently()`): values are formatted, a broken rule is written anyway and counted under the
 * sheet's `warnings` / `warning_list` in the stats.
 */
class ImportEnquiriesJob implements ShouldQueue
{
    /**
     * DEC-215 (D-04): the column titles each sheet type reads, keyed by its header-registry sheet code suffix
     * (`ENQUIRY_{TYPE}`). Owner-registered other titles (Utilities → Workbook headers) are turned into these before
     * the sheet is read (`SheetAliases::apply()`); `CodeSheetAliasesTest` keeps the list in step with the code.
     *
     * @var array<string, list<string>>
     */
    public const SHEET_COLUMNS = [
        'VIRTUAL' => ['Customer Number', 'Virtual No', 'Call Status', 'Call Duration', 'Starting Date'],
        'HYPERLOCAL' => ['Client-CRM-Status', 'Name', 'Phone-Number', 'Model', 'Leads-ID', 'Call-Start-Time', 'Call-Recording-URL', 'Call-Duration-in-Seconds', 'Call-Status', 'Call-Type', 'Notes', 'Lead-Status', 'Dealer-Code'],
        'QUICK' => ['Quick Enquiry Number', 'Enquiry Number', 'Customer Name', 'SC Mile Id', 'Mobile Phone', 'Sales Consultant', 'Product Family', 'Completed Followup Count', 'Status', 'Enquiry Type', 'Enquiry Source', 'Enquiry Sub Source', 'Email', 'Variant Description', 'Color', 'Purchase Type', 'Likely Purchase In Days', 'Quick Enquiry Date', 'Quick Enquiry Assignment DateTime', 'Test Drive Number', 'First Planned Followup', 'First Actual Followup', 'Recent Planned Followup', 'Recent Actual Followup', 'First Followup Remarks', 'Next Planned Followup', 'Followup Type', 'Follow-up Remarks Type', 'Lost-Reason', 'Lost-Sub Reason', 'Lost-Detailed Reason', 'Lost remarks by Sales Consultant'],
        'LONG' => ['Enquiry Number', 'Customer Name', 'SC Mile Id', 'Customer Phone', 'Sales Consultant', 'Product Family', 'Stage', 'Enquiry Type', 'Enquiry Source', 'Enquiry Sub Source', 'Customer Email', 'Variant Description', 'Color', 'Purchase Type', 'Likely Purchase In Days', 'Enquiry Date', 'Enq Assign Date', 'Customer Address', 'Tehsil', 'District', 'Postal Code', 'Customer Type', 'Intrested In Exchange', 'TD Count', 'Lost-Reason', 'Lost-Sub Reason', 'Lost-Detailed Reason', 'Lost remarks by Sales Consultant'],
        'FOLLOWUP' => ['Enquiry Type', 'Enquiry Source', 'Enquiry Sub Source', 'Enquiry Number', 'Sales Consultant', 'SC Mile Id', 'Followup Type', 'Remark Type', 'Planned Followup Date', 'Actual Followup Date', 'Followup Status', 'Actual followup call duration', 'Remark', 'Comments', 'Enquiry Date', 'Enquiry Status', 'Purchase Type', 'Deviation Stage', 'Customer Name', 'Customer Phone', 'Dealer Location'],
        'TESTDRIVE' => ['Customer Name', 'Lead Name', 'Customer Phone', 'Lead Phone', 'Stage', 'Test Drive Number', 'Enquiry Number', 'Sales Consultant', 'SC Mile Id', 'TD Created Date', 'Scheduled TD Start Time', 'Scheduled TD End Time', 'Actual TD Start Time', 'Actual TD End Time'],
        'BOOKING' => ['Booking Number', 'Booking Date', 'SC Code', 'Booking Status', 'Booking Cancellation Date', 'OEM Model Code', 'Booking Customer Code', 'Booking Customer Name', 'Booking Customer Address', 'Booking Customer City', 'Booking Customer Tehsil', 'Booking Customer District', 'Billing Customer PAN Number', 'Billing Customer TAN Number', 'Billing Customer Aadhaar Number', 'Invoice No.', 'Evaluation ID', 'SO Number', 'OTF Number'],
    ];

    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $timeout = 1800;

    /** Tables this import writes, each through its model (DEC-093: no `DB::` queries; DEC-106). */
    private const MODELS = [
        'xlr8_crm_enquiries' => Enquiry::class,
        'xlr8_crm_enquiries_fup' => EnquiryFollowup::class,
        'xlr8_crm_testdrive' => TestDrive::class,
        'xlr8_utils_keyvalue' => Keyvalue::class,
    ];

    public int $tries = 1;

    private int $importLogId;

    /** DEC-266: skipped rows kept on the run for its History page (every one is in the log). */
    private const MAX_SKIP_LINES = 500;

    /** @var list<string> "Sheet row N: reason" */
    private array $skipLines = [];

    private string $storedPath;

    private const CHUNK_SIZE = 300;

    // 1. ADDED ALL REQUESTED KEYVALUE CODES HERE
    private const KEYVALUE_CODES = [
        'ENQ_TYPE',
        'ENQ_SUB_SOURCE',
        'ENQ_SOURCE',
        'PURCHASE_TYPE',
        'LIKELY_PURCHASE_DAY',
        'FOLLOW_UP_TYPE',
        'FOLLOW_UP_REMARKS_TYPE',
        'TEST_DRIVE_STAGE',
        'DEVIATION_STAGE',
        'LOST_SUBREASON',
        'LOST_REASON',
        'APPLICATION',
        'SC_FUP_REMARKS_TYPE',
        'SC_FUP_REMARKS',
        'CALL_NATURE_VIRTUAL',
        'APPLICATION_TYPE',
        'KM_TRAVELLED_DAILY',
        'USAGE_AREA',
        'AGE_GROUP',
        'OCCUPATION_SUB_TYPE',
        'OCCUPATION_TYPE',
        'ACTIVITY_TYPE',
    ];

    private array $keyvalueCache = [];

    private bool $keyvalueCacheLoaded = false;

    // NEW: caches keyvalue row ids by [keyword_code][code], used to resolve
    // an ENQ_SOURCE row's id so it can be set as the parent_id of its ENQ_SUB_SOURCE row.
    private array $keyvalueIdCache = [];

    // NEW: caches each row's current parent_id string by [keyword_code][code], so
    // repeated sightings of the same code under a different parent can ADD to the
    // existing comma separated parent_id list instead of re-querying the DB every time.
    private array $keyvalueParentCache = [];

    private int $processedSoFar = 0;

    /** Capture what the job needs (serialised with it onto the queue). */
    public function __construct(int $importLogId, string $storedPath)
    {
        $this->importLogId = $importLogId;
        $this->storedPath = $storedPath;
    }

    /**
     * Run the job: import each known sheet (Virtual, Hyperlocal, Quick, Long, Follow Up, Test Drive, Total Booking, Live
     * Booking — DEC-296) of the uploaded workbook, chunked, writing progress and per-sheet stats on the import-log row.
     */
    public function handle(): void
    {
        $log = $this->importLogId;   // progress through EnquiryImportLogService (DEC-177)
        $this->logUpdate(['status' => 'processing']);

        // DEC-296 (owner 20-11): the CRM Data workbook — Reference and Whatsapp removed; Total Booking and Live Booking
        $sheetHandlers = [
            'Virtual' => 'importVirtualSheet',
            'Hyperlocal' => 'importHyperlocalSheet',
            'Quick' => 'importQuickSheet',
            'Long' => 'importLongSheet',
            'Follow Up' => 'importFollowUpSheet',
            'Test Drive' => 'importTestDriveSheet',
            'Total Booking' => 'importBookingSheet',   // DEC-296: the former Booking sheet
            'Live Booking' => 'importLiveBookingSheet',   // DEC-296
        ];

        $now = now();
        $overallStats = [];

        try {
            // DEC-207 P-30: one sheet in memory at a time (the whole workbook used to be loaded at once)
            $present = array_flip((new Xlsx)->listWorksheetNames($this->storedPath));

            Log::info('=== CRM Enquiry Import (Job) Started ===', [
                'import_log_id' => $this->importLogId,
                'sheets' => array_keys($sheetHandlers),
            ]);

            $totalRows = 0;
            foreach ($sheetHandlers as $sheetName => $handler) {
                $sheet = isset($present[$sheetName]) ? $this->loadSheet($sheetName) : null;
                if ($sheet) {
                    // NOTE: getHighestRow() reports Excel's "used range", which can be far
                    // larger than the real data (leftover formatting/borders on rows that
                    // were later cleared, old data that was deleted, etc.). Relying on it
                    // directly makes totals (and therefore every downstream stat) count
                    // thousands of phantom blank rows that don't exist as real enquiries.
                    // So we count only rows that actually contain data.
                    $sheetRows = array_slice($sheet->toArray(null, true, true, false), 1);
                    $totalRows += count($this->filterNonEmptyRows($sheetRows));
                    unset($sheetRows);
                    $this->unloadSheet($sheet);
                }
            }
            $this->logUpdate(['total_rows' => $totalRows]);
            $this->processedSoFar = 0;

            $this->loadKeyvalueCache();

            foreach ($sheetHandlers as $sheetName => $handlerMethod) {
                $sheet = isset($present[$sheetName]) ? $this->loadSheet($sheetName) : null;

                if (! $sheet) {
                    ImportSkipLog::row(EnquiryImportLogService::TYPE, $sheetName, null, 'sheet not found in the uploaded file', ['import_log_id' => $this->importLogId]);   // DEC-266
                    $overallStats[$sheetName] = [
                        'inserted' => 0,
                        'updated' => 0,
                        'skipped' => 0,
                        'note' => 'Sheet not found in file',
                    ];

                    continue;
                }

                // DEC-297: a column the import reads missing from the sheet → the sheet is not imported; otherwise its
                // header row is stored, so the next blank export mirrors it
                $type = EnquiryWorkbookTemplate::SHEETS[$sheetName];
                $missing = $this->missingColumns($sheet, $type);
                if ($missing !== []) {
                    $note = 'column(s) '.implode(', ', $missing).' not in the sheet — sheet not imported';
                    ImportSkipLog::row(EnquiryImportLogService::TYPE, $sheetName, null, $note, ['import_log_id' => $this->importLogId]);
                    $this->skipLines[] = "{$sheetName}: {$note}";
                    $overallStats[$sheetName] = ['inserted' => 0, 'updated' => 0, 'skipped' => 0, 'note' => ucfirst($note)];
                    $this->unloadSheet($sheet);

                    continue;
                }
                app(ImportSheetHeaderService::class)->remember(EnquiryImportLogService::TYPE, $sheetName, $this->headerTitles($sheet), $this->importLogId);

                Log::info("--- Processing sheet [{$sheetName}] ---");
                $overallStats[$sheetName] = $this->{$handlerMethod}($sheet, $now, $log);
                $this->unloadSheet($sheet);
                Log::info("--- Finished sheet [{$sheetName}] ---", $overallStats[$sheetName]);

                $this->logUpdate(['stats' => json_encode($overallStats)]);
            }

            Log::info('=== CRM Enquiry Import (Job) Completed ===', $overallStats);

            $this->logUpdate([
                'status' => 'completed',
                'stats' => json_encode($overallStats),
                'errors' => $this->skipLines,   // DEC-266
            ]);
        } catch (\Throwable $e) {
            Log::error('CRM Enquiry Import (Job) — fatal error', [
                'import_log_id' => $this->importLogId,
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString(),
            ]);

            $this->logUpdate([
                'status' => 'failed',
                'error_message' => $e->getMessage(),
                'stats' => json_encode($overallStats),
                'errors' => $this->skipLines,   // DEC-266
            ]);
        } finally {
            if (file_exists($this->storedPath)) {
                @unlink($this->storedPath);
            }
        }
    }

    /**
     * The model's base query for one of the import's tables: global scopes off and `toBase()`, so the SQL is exactly what
     * the raw table query was (no soft-delete rewrite, no data scope, no timestamps added) — DEC-093 conversion.
     */
    private function table(string $table): QueryBuilder
    {
        $model = self::MODELS[$table] ?? throw new \InvalidArgumentException("No model for table {$table}.");

        return $model::withoutGlobalScopes()->toBase();
    }

    /**
     * The worker gave up on the job (timeout or a crash outside handle()'s own catch): mark the run failed so the
     * import screen stops waiting (DEC-106, jobs implement failed()).
     */
    public function failed(\Throwable $e): void
    {
        Log::error('CRM Enquiry Import (Job) — failed', ['import_log_id' => $this->importLogId, 'error' => $e->getMessage()]);
        $this->logUpdate(['status' => 'failed', 'error_message' => mb_substr($e->getMessage(), 0, 1000)]);
    }

    /**
     * Report on this run's import-log row (EnquiryImportLogService, the rows' one writer).
     *
     * @param  array<string, mixed>  $values
     */
    private function logUpdate(array $values): void
    {
        app(EnquiryImportLogService::class)->update($this->importLogId, $values);
    }

    private function bumpProgress($log, int $byRows): void
    {
        $this->processedSoFar += $byRows;
        $this->logUpdate(['processed_rows' => $this->processedSoFar]);
    }

    // ══════════════════════════════════════════════════════════════════════════
    // SHEET HANDLERS
    // ══════════════════════════════════════════════════════════════════════════

    private function importVirtualSheet(Worksheet $sheet, $now, $log): array
    {
        $stats = ['inserted' => 0, 'updated' => 0, 'skipped' => 0, 'merged_duplicates_in_file' => 0];
        $headerMap = $this->getSheetHeaderMap($sheet, 'VIRTUAL');
        $rows = $this->filterNonEmptyRows(array_slice($sheet->toArray(null, true, true, false), 1));

        $byMobile = [];
        $noMobileEntries = [];
        foreach ($rows as $i => $row) {
            $mobile = $this->cleanString($this->cell($row, $headerMap, 'Customer Number'), 15);
            $entry = ['row' => $row, 'excelRow' => $i + 2];

            if (empty($mobile)) {
                $noMobileEntries[] = $entry;

                continue;
            }

            if (isset($byMobile[$mobile])) {
                $stats['merged_duplicates_in_file']++;
            }
            $byMobile[$mobile] = $entry;
        }

        $deduped = array_merge(array_values($byMobile), $noMobileEntries);
        $duplicatesRemovedFromCount = count($rows) - count($deduped);

        foreach (array_chunk($deduped, self::CHUNK_SIZE) as $chunk) {
            DB::transaction(function () use ($chunk, $headerMap, $now, &$stats) {
                foreach ($chunk as $entry) {
                    $row = $entry['row'];
                    $excelRow = $entry['excelRow'];
                    try {
                        $mobile = $this->cleanString($this->cell($row, $headerMap, 'Customer Number'), 15);

                        $data = $this->stripNulls([
                            'virtual_no' => $this->cleanString($this->cell($row, $headerMap, 'Virtual No'), 50),
                            'call_status' => $this->cleanString($this->cell($row, $headerMap, 'Call Status'), 50),
                            'call_duration' => $this->formatCallDuration($this->cell($row, $headerMap, 'Call Duration')),
                            'mobile' => $mobile,
                            'virtual_call_date' => $this->excelDate($this->cell($row, $headerMap, 'Starting Date'), true),
                            // Fixed for every Virtual row: enquiry_type is always Telephone
                            'enquiry_type' => 'TELEPHONE',
                        ]);

                        $this->appendDuplicateEntry($mobile, [
                            'enquiry_type' => 'virtual',
                            'virtual_call_date' => $data['virtual_call_date'] ?? null,
                            'recorded_at' => $now->toDateTimeString(),
                        ]);

                        if (empty($mobile)) {
                            $this->saveEnquiry(array_merge($data, ['origin' => 'VIRTUAL', 'current_origin' => 'VIRTUAL']), null, $stats, $excelRow);
                            $stats['inserted']++;

                            continue;
                        }

                        // UNIQUENESS: By Mobile for Virtual
                        $existed = $this->upsertEnquiry(
                            ['mobile' => $mobile],
                            $data,
                            ['origin' => 'VIRTUAL', 'current_origin' => 'VIRTUAL'],
                            $stats,
                            $excelRow
                        );

                        $existed ? $stats['updated']++ : $stats['inserted']++;
                    } catch (\Throwable $e) {
                        $this->skipRow('Virtual', $excelRow, 'could not be saved: '.$e->getMessage(), $stats);   // DEC-266: every skip in the log with its reason (row number only, DEC-106)
                    }
                }
            });
            $this->bumpProgress($log, count($chunk));
        }

        if ($duplicatesRemovedFromCount > 0) {
            $this->bumpProgress($log, $duplicatesRemovedFromCount);
        }

        return $stats;
    }

    private function importHyperlocalSheet(Worksheet $sheet, $now, $log): array
    {
        $stats = ['inserted' => 0, 'updated' => 0, 'skipped' => 0];

        // 1. Delete all existing enquiries where origin is HYPERLOCAL before import
        app(EnquiryService::class)->purgeOrigin('HYPERLOCAL');   // DEC-180: through the enquiry write path

        $headerMap = $this->getSheetHeaderMap($sheet, 'HYPERLOCAL');
        $rows = $this->filterNonEmptyRows(array_slice($sheet->toArray(null, true, true, false), 1));

        foreach (array_chunk($rows, self::CHUNK_SIZE, true) as $chunk) {
            DB::transaction(function () use ($chunk, $headerMap, $now, &$stats) {
                foreach ($chunk as $i => $row) {
                    $excelRow = $i + 2;
                    try {
                        // Extract and check Client-CRM-Status filter condition
                        $clientCrmStatus = $this->cleanString($this->cell($row, $headerMap, 'Client-CRM-Status'), 50);

                        // 2. Only import entries whose Client-CRM-Status is either 'pending' or 'failed'. DEC-294 (owner
                        // 17-11): the owner's own filter, not a fault — passed over without a skip count or log line
                        if (! in_array(strtolower(trim($clientCrmStatus)), ['pending', 'failed'], true)) {
                            continue;
                        }

                        $name = $this->cleanString($this->cell($row, $headerMap, 'Name'), 100);
                        $mobile = $this->cleanString($this->cell($row, $headerMap, 'Phone-Number'), 15);

                        $modelName = $this->cell($row, $headerMap, 'Model');

                        // UPDATED HYPERLOCAL COLUMNS PER YOUR SPECIFICATION
                        $data = $this->stripNulls([
                            'lead_id' => $this->cleanString($this->cell($row, $headerMap, 'Leads-ID'), 100),
                            'name' => $name,
                            'mobile' => $mobile,
                            'virtual_call_date' => $this->excelDate($this->cell($row, $headerMap, 'Call-Start-Time'), true),
                            'call_url' => $this->cleanString($this->cell($row, $headerMap, 'Call-Recording-URL'), 255),
                            'call_duration' => $this->formatCallDuration($this->cell($row, $headerMap, 'Call-Duration-in-Seconds')),
                            'call_status' => $this->cleanString($this->cell($row, $headerMap, 'Call-Status'), 50),
                            'call_type' => $this->cleanString($this->cell($row, $headerMap, 'Call-Type'), 50),
                            'remarks' => $this->cleanString($this->cell($row, $headerMap, 'Notes')),
                            'lead_status' => $this->cleanString($this->cell($row, $headerMap, 'Lead-Status'), 50),
                            'client_crm_status' => $clientCrmStatus,
                            'model' => $this->cleanString($modelName, 100),
                            'dealer_code' => $this->cleanString($this->cell($row, $headerMap, 'Dealer-Code'), 50),
                        ]);

                        $this->appendDuplicateEntry($mobile, [
                            'enquiry_type' => 'hyperlocal',
                            'call_start_time' => $data['virtual_call_date'] ?? null,
                            'model' => $data['model'] ?? null,
                            'recorded_at' => $now->toDateTimeString(),
                        ]);

                        if (empty($mobile)) {
                            $this->saveEnquiry(array_merge($data, ['origin' => 'HYPERLOCAL', 'current_origin' => 'HYPERLOCAL']), null, $stats, $excelRow);
                            $stats['inserted']++;

                            continue;
                        }

                        // UNIQUENESS: By Mobile for Hyperlocal
                        $existed = $this->upsertEnquiry(
                            ['mobile' => $mobile],
                            $data,
                            ['origin' => 'HYPERLOCAL', 'current_origin' => 'HYPERLOCAL'],
                            $stats,
                            $excelRow
                        );

                        $existed ? $stats['updated']++ : $stats['inserted']++;
                    } catch (\Throwable $e) {
                        $this->skipRow('Hyperlocal', $excelRow, 'could not be saved: '.$e->getMessage(), $stats);   // DEC-266: every skip in the log with its reason (row number only, DEC-106)
                    }
                }
            });
            $this->bumpProgress($log, count($chunk));
        }

        return $stats;
    }

    private function importQuickSheet(Worksheet $sheet, $now, $log): array
    {
        $stats = ['inserted' => 0, 'updated' => 0, 'skipped' => 0];
        $headerMap = $this->getSheetHeaderMap($sheet, 'QUICK');
        $rows = $this->filterNonEmptyRows(array_slice($sheet->toArray(null, true, true, false), 1));

        foreach (array_chunk($rows, self::CHUNK_SIZE, true) as $chunk) {
            DB::transaction(function () use ($chunk, $headerMap, $now, &$stats) {
                foreach ($chunk as $i => $row) {
                    $excelRow = $i + 2;
                    try {
                        // Inside your foreach ($chunk as $i => $row) loop...

                        // 1. Explicitly grab both enquiry numbers for your logic
                        $quickEnquiryNo = $this->cleanString($this->cell($row, $headerMap, 'Quick Enquiry Number'), 50);
                        $longEnquiryNo = $this->cleanString($this->cell($row, $headerMap, 'Enquiry Number'), 50);

                        $name = $this->cleanString($this->cell($row, $headerMap, 'Customer Name'), 100);
                        $scMileId = $this->cleanString($this->cell($row, $headerMap, 'SC Mile Id'), 50);
                        $mobile = $this->cleanString($this->cell($row, $headerMap, 'Mobile Phone'), 15);
                        $scName = $this->cleanString($this->cell($row, $headerMap, 'Sales Consultant'), 200); // NEW: Sales Consultant name

                        $modelName = $this->cell($row, $headerMap, 'Product Family');

                        $fupCountRaw = $this->cell($row, $headerMap, 'Completed Followup Count');

                        // Captured separately (not just inline) so we can check it below for Dropped/Lost logic
                        $quickStatusRaw = $this->cleanString($this->cell($row, $headerMap, 'Status'), 50);

                        // NEW: resolves Enquiry Type -> Source -> Sub Source together, so Source's
                        // parent_id keeps adding every Enquiry Type id it's seen under, and Sub
                        // Source's parent_id keeps adding every Source id it's seen under.
                        $enqHierarchy = $this->resolveEnquiryHierarchy(
                            $this->cell($row, $headerMap, 'Enquiry Type'),
                            $this->cell($row, $headerMap, 'Enquiry Source'),
                            $this->cell($row, $headerMap, 'Enquiry Sub Source')
                        );

                        $data = $this->stripNulls([
                            'enquiry_no' => $longEnquiryNo, // Use the extracted variable here
                            'name' => $name,
                            'mobile' => $mobile,
                            'email' => $this->cleanString($this->cell($row, $headerMap, 'Email'), 150),
                            'sc_mile_id' => $scMileId,
                            'sc_name' => $scName, // NEW: save Sales Consultant name
                            'model' => $this->cleanString($modelName, 100),
                            'variant' => $this->cleanString($this->cell($row, $headerMap, 'Variant Description'), 100),
                            'color' => $this->cleanString($this->cell($row, $headerMap, 'Color'), 100),
                            'purchase_type' => $this->resolvePurchaseType($this->cell($row, $headerMap, 'Purchase Type')),
                            'likely_purchase_days' => $this->resolveKeyValue('LIKELY_PURCHASE_DAY', $this->cell($row, $headerMap, 'Likely Purchase In Days')),
                            'enquiry_type' => $enqHierarchy['enquiry_type'],
                            'source_code' => $enqHierarchy['source_code'],
                            'sub_source' => $enqHierarchy['sub_source'],
                            'quick_status' => $quickStatusRaw,
                            'quick_enquiry_date' => $this->excelDate($this->cell($row, $headerMap, 'Quick Enquiry Date')),
                            'quick_enq_assign_date' => $this->excelDate($this->cell($row, $headerMap, 'Quick Enquiry Assignment DateTime')),
                            'test_drive_no' => $this->cleanString($this->cell($row, $headerMap, 'Test Drive Number'), 50),
                            'first_planned_followup_date' => $this->excelDate($this->cell($row, $headerMap, 'First Planned Followup')),
                            'first_actual_followup_date' => $this->excelDate($this->cell($row, $headerMap, 'First Actual Followup')),
                            'recent_planned_followup_date' => $this->excelDate($this->cell($row, $headerMap, 'Recent Planned Followup')),
                            'recent_actual_followup_date' => $this->excelDate($this->cell($row, $headerMap, 'Recent Actual Followup')),
                            'first_fup_remarks' => $this->resolveKeyValue('SC_FUP_REMARKS', $this->cell($row, $headerMap, 'First Followup Remarks')),
                            'next_planned_followup_date' => $this->excelDate($this->cell($row, $headerMap, 'Next Planned Followup')),
                            'followup_type' => $this->resolveKeyValue('FOLLOW_UP_TYPE', $this->cell($row, $headerMap, 'Followup Type')),
                            'followup_remarks_type' => $this->resolveKeyValue('SC_FUP_REMARKS_TYPE', $this->cell($row, $headerMap, 'Follow-up Remarks Type')),
                            'fup_count' => is_numeric($fupCountRaw) ? (int) $fupCountRaw : null,
                            'lost_reason' => $this->resolveKeyValue('LOST_REASON', $this->cell($row, $headerMap, 'Lost-Reason')),
                            'lost_sub_reason' => $this->resolveKeyValue('LOST_SUBREASON', $this->cell($row, $headerMap, 'Lost-Sub Reason')),
                            'lost_detail_reason' => $this->cleanString($this->cell($row, $headerMap, 'Lost-Detailed Reason'), 255),
                            'lost_remarks' => $this->cleanString($this->cell($row, $headerMap, 'Lost remarks by Sales Consultant'), 255),
                        ]);

                        // 2. Determine current_origin dynamically
                        $currentOrigin = (! empty($quickEnquiryNo) && ! empty($longEnquiryNo)) ? 'LONG' : 'QUICK';

                        $this->appendDuplicateEntry($mobile, [
                            'enquiry_type' => 'quick',
                            'quick_enquiry_date' => $data['quick_enquiry_date'] ?? null,
                            'product_family' => $data['model'] ?? null,
                            'variant_description' => $data['variant'] ?? null,
                            'color' => $data['color'] ?? null,
                            'recorded_at' => $now->toDateTimeString(),
                        ]);
                        // Put current_origin in $data so it forces an update if the row already exists
                        $data['current_origin'] = $currentOrigin;

                        // NEW: If Quick Status is "Dropped Lead" or "Lost Lead" -> mark entry as is_active = 3
                        if (
                            $quickStatusRaw !== null
                            && in_array(strtolower(trim($quickStatusRaw)), ['dropped lead', 'lost lead'], true)
                        ) {
                            $data['is_active'] = 3;
                        }

                        // UNIQUENESS: By Quick Enquiry Number for Quick Sheet
                        if (empty($quickEnquiryNo)) {
                            $data['quick_enquiry_no'] = null;
                            $this->saveEnquiry(array_merge($data, ['origin' => 'QUICK']), null, $stats, $excelRow); // Origin stays QUICK forever
                            $stats['inserted']++;
                        } else {
                            $existed = $this->upsertEnquiryWithAssignment(
                                ['quick_enquiry_no' => $quickEnquiryNo],
                                $data,
                                ['origin' => 'QUICK'], // Origin stays QUICK forever
                                $scMileId,
                                'quick_enq_assign_date',
                                $now,
                                $stats,
                                $excelRow
                            );

                            $existed ? $stats['updated']++ : $stats['inserted']++;
                        }
                    } catch (\Throwable $e) {
                        $this->skipRow('Quick', $excelRow, 'could not be saved: '.$e->getMessage(), $stats);   // DEC-266: every skip in the log with its reason (row number only, DEC-106)
                    }
                }
            });
            $this->bumpProgress($log, count($chunk));
        }

        return $stats;
    }

    private function importLongSheet(Worksheet $sheet, $now, $log): array
    {
        $stats = ['inserted' => 0, 'updated' => 0, 'skipped' => 0];
        $headerMap = $this->getSheetHeaderMap($sheet, 'LONG');
        $rows = $this->filterNonEmptyRows(array_slice($sheet->toArray(null, true, true, false), 1));

        foreach (array_chunk($rows, self::CHUNK_SIZE, true) as $chunk) {
            DB::transaction(function () use ($chunk, $headerMap, $now, &$stats) {
                foreach ($chunk as $i => $row) {
                    $excelRow = $i + 2;
                    try {
                        $enquiryNo = $this->cleanString($this->cell($row, $headerMap, 'Enquiry Number'), 50);

                        $name = $this->cleanString($this->cell($row, $headerMap, 'Customer Name'), 100);
                        $scMileId = $this->cleanString($this->cell($row, $headerMap, 'SC Mile Id'), 50);
                        $mobile = $this->cleanString($this->cell($row, $headerMap, 'Customer Phone'), 15);
                        $scName = $this->cleanString($this->cell($row, $headerMap, 'Sales Consultant'), 200); // NEW: Sales Consultant name

                        $modelName = $this->cell($row, $headerMap, 'Product Family');

                        // Captured separately so we can check it below for Dropped/Lost logic
                        $stageRaw = $this->cleanString($this->cell($row, $headerMap, 'Stage'), 50);

                        // NEW: resolves Enquiry Type -> Source -> Sub Source together, so Source's
                        // parent_id keeps adding every Enquiry Type id it's seen under, and Sub
                        // Source's parent_id keeps adding every Source id it's seen under.
                        $enqHierarchy = $this->resolveEnquiryHierarchy(
                            $this->cell($row, $headerMap, 'Enquiry Type'),
                            $this->cell($row, $headerMap, 'Enquiry Source'),
                            $this->cell($row, $headerMap, 'Enquiry Sub Source')
                        );

                        $data = $this->stripNulls([
                            'name' => $name,
                            'mobile' => $mobile,
                            'email' => $this->cleanString($this->cell($row, $headerMap, 'Customer Email'), 150),
                            'sc_mile_id' => $scMileId,
                            'sc_name' => $scName, // NEW: save Sales Consultant name
                            'model' => $this->cleanString($modelName, 100),
                            'variant' => $this->cleanString($this->cell($row, $headerMap, 'Variant Description'), 100),
                            'color' => $this->cleanString($this->cell($row, $headerMap, 'Color'), 100),
                            'purchase_type' => $this->resolvePurchaseType($this->cell($row, $headerMap, 'Purchase Type')),
                            'likely_purchase_days' => $this->resolveKeyValue('LIKELY_PURCHASE_DAY', $this->cell($row, $headerMap, 'Likely Purchase In Days')),
                            'enquiry_type' => $enqHierarchy['enquiry_type'],
                            'source_code' => $enqHierarchy['source_code'],
                            'sub_source' => $enqHierarchy['sub_source'],
                            'stage' => $stageRaw,
                            'enquiry_date' => $this->excelDate($this->cell($row, $headerMap, 'Enquiry Date')),
                            'enq_assign_date' => $this->excelDate($this->cell($row, $headerMap, 'Enq Assign Date')),
                            'customer_address' => $this->cleanString($this->cell($row, $headerMap, 'Customer Address'), 255),
                            'tehsil' => $this->cleanString($this->cell($row, $headerMap, 'Tehsil'), 100),
                            'district' => $this->cleanString($this->cell($row, $headerMap, 'District'), 100),
                            'zipcode' => $this->cleanString($this->cell($row, $headerMap, 'Postal Code'), 20),
                            'customer_type' => $this->cleanString($this->cell($row, $headerMap, 'Customer Type'), 50),
                            'interested_in_exchange' => $this->cleanString($this->cell($row, $headerMap, 'Intrested In Exchange'), 10),
                            'td_count' => $this->cleanString($this->cell($row, $headerMap, 'TD Count'), 10),
                            // 4. ADDED resolveKeyValue FOR LOST REASONS
                            'lost_reason' => $this->resolveKeyValue('LOST_REASON', $this->cell($row, $headerMap, 'Lost-Reason')),
                            'lost_sub_reason' => $this->resolveKeyValue('LOST_SUBREASON', $this->cell($row, $headerMap, 'Lost-Sub Reason')),
                            'lost_detail_reason' => $this->cleanString($this->cell($row, $headerMap, 'Lost-Detailed Reason'), 255),
                            'lost_remarks' => $this->cleanString($this->cell($row, $headerMap, 'Lost remarks by Sales Consultant'), 255),
                        ]);

                        $this->appendDuplicateEntry($mobile, [
                            'enquiry_type' => 'long',
                            'enquiry_date' => $data['enquiry_date'] ?? null,
                            'product_family' => $data['model'] ?? null,
                            'variant_description' => $data['variant'] ?? null,
                            'color' => $data['color'] ?? null,
                            'recorded_at' => $now->toDateTimeString(),
                        ]);

                        // NEW: If (Long) Stage is "Dropped" or "Lost" -> mark entry as is_active = 3
                        if (
                            $stageRaw !== null
                            && in_array(strtolower(trim($stageRaw)), ['dropped', 'lost'], true)
                        ) {
                            $data['is_active'] = 3;
                        }

                        // UNIQUENESS: By Enquiry Number for Long Sheet
                        if (empty($enquiryNo)) {
                            $data['enquiry_no'] = null;
                            $this->saveEnquiry(array_merge($data, ['origin' => 'LONG', 'current_origin' => 'LONG']), null, $stats, $excelRow);
                            $stats['inserted']++;
                        } else {
                            $existed = $this->upsertEnquiryWithAssignment(
                                ['enquiry_no' => $enquiryNo],
                                $data,
                                ['origin' => 'LONG', 'current_origin' => 'LONG'],
                                $scMileId,
                                'enq_assign_date',
                                $now,
                                $stats,
                                $excelRow
                            );

                            $existed ? $stats['updated']++ : $stats['inserted']++;
                        }
                    } catch (\Throwable $e) {
                        $this->skipRow('Long', $excelRow, 'could not be saved: '.$e->getMessage(), $stats);   // DEC-266: every skip in the log with its reason (row number only, DEC-106)
                    }
                }
            });
            $this->bumpProgress($log, count($chunk));
        }

        return $stats;
    }

    private function importFollowUpSheet(Worksheet $sheet, $now, $log): array
    {
        $stats = ['inserted' => 0, 'updated' => 0, 'skipped' => 0];
        $headerMap = $this->getSheetHeaderMap($sheet, 'FOLLOWUP');
        $rows = $this->filterNonEmptyRows(array_slice($sheet->toArray(null, true, true, false), 1));

        foreach (array_chunk($rows, self::CHUNK_SIZE, true) as $chunk) {
            DB::transaction(function () use ($chunk, $headerMap, &$stats) {
                foreach ($chunk as $i => $row) {
                    $excelRow = $i + 2;
                    try {
                        // NEW: resolves Enquiry Type -> Source -> Sub Source together, so Source's
                        // parent_id keeps adding every Enquiry Type id it's seen under, and Sub
                        // Source's parent_id keeps adding every Source id it's seen under. This
                        // sheet only stores enquiry_type (as a code) and enquiry_sub_source (as a
                        // code); enquiry_source itself stays a raw string per this table's schema.
                        $enqHierarchy = $this->resolveEnquiryHierarchy(
                            $this->cell($row, $headerMap, 'Enquiry Type'),
                            $this->cell($row, $headerMap, 'Enquiry Source'),
                            $this->cell($row, $headerMap, 'Enquiry Sub Source')
                        );

                        $data = [
                            'enquiry_no' => $this->cleanString($this->cell($row, $headerMap, 'Enquiry Number'), 50),
                            'sc_code' => $this->cleanString($this->cell($row, $headerMap, 'Sales Consultant'), 200),
                            'sc_mile_id' => $this->cleanString($this->cell($row, $headerMap, 'SC Mile Id'), 100),
                            'followup_type' => $this->resolveKeyValue('FOLLOW_UP_TYPE', $this->cell($row, $headerMap, 'Followup Type')),
                            'remark_type' => $this->resolveKeyValue('SC_FUP_REMARKS_TYPE', $this->cell($row, $headerMap, 'Remark Type')),
                            'planned_followup_date' => $this->excelDate($this->cell($row, $headerMap, 'Planned Followup Date')),
                            'actual_followup_date' => $this->excelDate($this->cell($row, $headerMap, 'Actual Followup Date')),
                            'followup_status' => $this->cleanString($this->cell($row, $headerMap, 'Followup Status'), 50),
                            'call_duration' => $this->secondsToDuration($this->cell($row, $headerMap, 'Actual followup call duration')),
                            'remarks' => $this->resolveKeyValue('SC_FUP_REMARKS', $this->cell($row, $headerMap, 'Remark')),
                            'comments' => $this->cleanString($this->cell($row, $headerMap, 'Comments')),
                            'enquiry_date' => $this->excelDate($this->cell($row, $headerMap, 'Enquiry Date')),
                            'enquiry_type' => $enqHierarchy['enquiry_type'],
                            'enquiry_source' => $this->cleanString($this->cell($row, $headerMap, 'Enquiry Source'), 50),
                            'enquiry_sub_source' => $enqHierarchy['sub_source'],
                            'enquiry_status' => $this->cleanString($this->cell($row, $headerMap, 'Enquiry Status'), 50),
                            'purchase_type' => $this->cleanString($this->cell($row, $headerMap, 'Purchase Type'), 50),
                            'deviation_stage' => $this->resolveKeyValue('DEVIATION_STAGE', $this->cell($row, $headerMap, 'Deviation Stage')),
                            'customer_name' => $this->cleanString($this->cell($row, $headerMap, 'Customer Name'), 200),
                            'customer_phone' => $this->cleanString($this->cell($row, $headerMap, 'Customer Phone'), 15),
                            'dealer_location' => $this->cleanString($this->cell($row, $headerMap, 'Dealer Location'), 100),

                        ];

                        // DEC-180: the follow-up records' one writer; an identical row is skipped
                        if (app(EnquiryFollowupService::class)->importFollowUp($data)) {
                            $stats['inserted']++;
                        } else {
                            $this->skipRow('Follow Up', $excelRow, 'the same follow-up is already imported', $stats);
                        }
                    } catch (\Throwable $e) {
                        $this->skipRow('Follow Up', $excelRow, 'could not be saved: '.$e->getMessage(), $stats);   // DEC-266: every skip in the log with its reason (row number only, DEC-106)
                    }
                }
            });
            $this->bumpProgress($log, count($chunk));
        }

        return $stats;
    }

    private function importTestDriveSheet(Worksheet $sheet, $now, $log): array
    {
        $stats = ['inserted' => 0, 'updated' => 0, 'skipped' => 0];
        $headerMap = $this->getSheetHeaderMap($sheet, 'TESTDRIVE');
        $rows = $this->filterNonEmptyRows(array_slice($sheet->toArray(null, true, true, false), 1));

        foreach (array_chunk($rows, self::CHUNK_SIZE, true) as $chunk) {
            DB::transaction(function () use ($chunk, $headerMap, &$stats) {
                foreach ($chunk as $i => $row) {
                    $excelRow = $i + 2;
                    try {
                        $customerName = $this->cell($row, $headerMap, 'Customer Name') ?? $this->cell($row, $headerMap, 'Lead Name');
                        $customerPhone = $this->cell($row, $headerMap, 'Customer Phone') ?? $this->cell($row, $headerMap, 'Lead Phone');

                        // 6. APPLIED resolveKeyValue FOR TD STAGE
                        $stageCode = $this->resolveKeyValue('TEST_DRIVE_STAGE', $this->cell($row, $headerMap, 'Stage'));

                        $data = [
                            'test_drive_no' => $this->cleanString($this->cell($row, $headerMap, 'Test Drive Number'), 50),
                            'enquiry_no' => $this->cleanString($this->cell($row, $headerMap, 'Enquiry Number'), 50),
                            'sc_code' => $this->cleanString($this->cell($row, $headerMap, 'Sales Consultant'), 200),
                            'sc_mile_id' => $this->cleanString($this->cell($row, $headerMap, 'SC Mile Id'), 100),
                            'stage' => $stageCode,
                            'td_created_date' => $this->excelDate($this->cell($row, $headerMap, 'TD Created Date')),
                            'scheduled_td_start_time' => $this->excelDate($this->cell($row, $headerMap, 'Scheduled TD Start Time'), true),
                            'scheduled_td_end_time' => $this->excelDate($this->cell($row, $headerMap, 'Scheduled TD End Time'), true),
                            'actual_td_start_time' => $this->excelDate($this->cell($row, $headerMap, 'Actual TD Start Time'), true),
                            'actual_td_end_time' => $this->excelDate($this->cell($row, $headerMap, 'Actual TD End Time'), true),

                            'customer_name' => $this->cleanString($customerName, 200),
                            'customer_phone' => $this->cleanString($customerPhone, 15),
                        ];

                        $query = $this->table('xlr8_crm_testdrive');
                        foreach ($data as $column => $value) {
                            if (is_null($value)) {
                                $query->whereNull($column);
                            } else {
                                $query->where($column, $value);
                            }
                        }

                        if ($query->exists()) {
                            $this->skipRow('Test Drive', $excelRow, 'the same test drive is already imported', $stats);
                        } else {
                            // NEW: If Stage resolves to "Auto Cancelled by System" or "Test Drive Cancelled"
                            // -> mark the test drive entry as is_active = 3
                            $isActive = in_array($stageCode, ['AUTO_CANCELLED_BY_SYSTEM', 'TEST_DRIVE_CANCELLED'], true)
                                ? 3
                                : 1;

                            // DEC-180: through the test drives' write path, format never reject
                            [, $warnings] = app(TestDriveService::class)->importLeniently($data + ['is_active' => $isActive]);
                            $this->warn($stats, $excelRow, $warnings);
                            $stats['inserted']++;
                        }
                    } catch (\Throwable $e) {
                        $this->skipRow('Test Drive', $excelRow, 'could not be saved: '.$e->getMessage(), $stats);   // DEC-266: every skip in the log with its reason (row number only, DEC-106)
                    }
                }
            });
            $this->bumpProgress($log, count($chunk));
        }

        return $stats;
    }

    /**
     * Total Booking sheet (the former Booking sheet, DEC-296) → `xlr8_crm_booking` through `OtfBookingService`: a row is
     * matched on its Booking Number and updated, else added — every status is taken (owner 20-11: no status filter).
     */
    private function importBookingSheet(Worksheet $sheet, $now, $log): array
    {
        $stats = ['inserted' => 0, 'updated' => 0, 'skipped' => 0];
        $headerMap = $this->getSheetHeaderMap($sheet, 'BOOKING');
        $rows = $this->filterNonEmptyRows(array_slice($sheet->toArray(null, true, true, false), 1));
        $service = app(OtfBookingService::class);

        foreach (array_chunk($rows, self::CHUNK_SIZE, true) as $chunk) {
            DB::transaction(function () use ($chunk, $headerMap, $service, &$stats) {
                foreach ($chunk as $i => $row) {
                    $excelRow = $i + 2;
                    try {
                        $bookingNumber = $this->cleanString($this->cell($row, $headerMap, 'Booking Number'), 50);

                        if (empty($bookingNumber)) {
                            $this->skipRow('Total Booking', $excelRow, 'Booking Number is blank', $stats);

                            continue;
                        }

                        $data = $this->bookingData($row, $headerMap);

                        // UNIQUENESS: by booking number — through OtfBookingService (DEC-180; BUG-292: was never written)
                        $existing = OtfBooking::withoutGlobalScopes()->where('booking_number', $bookingNumber)->get();
                        $existed = $existing->isNotEmpty();
                        foreach ($existed ? $existing : [null] as $row) {
                            [, $warnings] = $service->importLeniently(($row ? [] : ['booking_number' => $bookingNumber]) + $data, $row);
                            $this->warn($stats, $excelRow, $warnings);
                        }

                        $existed ? $stats['updated']++ : $stats['inserted']++;
                    } catch (\Throwable $e) {
                        $this->skipRow('Total Booking', $excelRow, 'could not be saved: '.$e->getMessage(), $stats);   // DEC-266: every skip in the log with its reason (row number only, DEC-106)
                    }
                }
            });
            $this->bumpProgress($log, count($chunk));
        }

        return $stats;
    }

    /**
     * Live Booking sheet (DEC-296, owner 20-11: "the data will always be stashed and then added") → `xlr8_crm_live_booking`
     * through `OtfLiveBookingService`: the table is emptied first, then every row of the sheet is added (same columns as
     * Total Booking). Stats carry `cleared` = the rows removed.
     */
    private function importLiveBookingSheet(Worksheet $sheet, $now, $log): array
    {
        $headerMap = $this->getSheetHeaderMap($sheet, 'BOOKING');
        $rows = $this->filterNonEmptyRows(array_slice($sheet->toArray(null, true, true, false), 1));
        $service = app(OtfLiveBookingService::class);
        $stats = ['inserted' => 0, 'updated' => 0, 'skipped' => 0, 'cleared' => $service->clear()];

        foreach (array_chunk($rows, self::CHUNK_SIZE, true) as $chunk) {
            DB::transaction(function () use ($chunk, $headerMap, $service, &$stats) {
                foreach ($chunk as $i => $row) {
                    $excelRow = $i + 2;
                    try {
                        $bookingNumber = $this->cleanString($this->cell($row, $headerMap, 'Booking Number'), 50);
                        if (empty($bookingNumber)) {
                            $this->skipRow('Live Booking', $excelRow, 'Booking Number is blank', $stats);

                            continue;
                        }

                        [, $warnings] = $service->importLeniently(['booking_number' => $bookingNumber] + $this->bookingData($row, $headerMap));
                        $this->warn($stats, $excelRow, $warnings);
                        $stats['inserted']++;
                    } catch (\Throwable $e) {
                        $this->skipRow('Live Booking', $excelRow, 'could not be saved: '.$e->getMessage(), $stats);   // DEC-266
                    }
                }
            });
            $this->bumpProgress($log, count($chunk));
        }

        return $stats;
    }

    /**
     * The booking columns of one Total / Live Booking row (blank cells left out).
     *
     * @param  array<int, mixed>  $row
     * @param  array<string, int>  $headerMap
     * @return array<string, mixed>
     */
    private function bookingData(array $row, array $headerMap): array
    {
        return $this->stripNulls([
            'booking_date' => $this->excelDate($this->cell($row, $headerMap, 'Booking Date')),
            'sc_mile_id' => $this->cleanString($this->cell($row, $headerMap, 'SC Code'), 50),
            'status' => $this->cleanString($this->cell($row, $headerMap, 'Booking Status'), 50),
            'cancellation_date' => $this->excelDate($this->cell($row, $headerMap, 'Booking Cancellation Date')),
            'oem_code' => $this->cleanString($this->cell($row, $headerMap, 'OEM Model Code'), 50),

            'customer_code' => $this->cleanString($this->cell($row, $headerMap, 'Booking Customer Code'), 50),
            'customer_name' => $this->cleanString($this->cell($row, $headerMap, 'Booking Customer Name'), 100),
            'customer_address' => $this->cleanString($this->cell($row, $headerMap, 'Booking Customer Address'), 500),
            'customer_city' => $this->cleanString($this->cell($row, $headerMap, 'Booking Customer City'), 50),
            'customer_tehsil' => $this->cleanString($this->cell($row, $headerMap, 'Booking Customer Tehsil'), 50),
            'customer_district' => $this->cleanString($this->cell($row, $headerMap, 'Booking Customer District'), 50),

            'customer_pan' => $this->cleanString($this->cell($row, $headerMap, 'Billing Customer PAN Number'), 50),
            'customer_tan' => $this->cleanString($this->cell($row, $headerMap, 'Billing Customer TAN Number'), 50),
            'customer_aadhar' => $this->cleanString($this->cell($row, $headerMap, 'Billing Customer Aadhaar Number'), 50),

            'invoice_no' => $this->cleanString($this->cell($row, $headerMap, 'Invoice No.'), 50),
            'evaluation_no' => $this->cleanString($this->cell($row, $headerMap, 'Evaluation ID'), 50),
            'so_no' => $this->cleanString($this->cell($row, $headerMap, 'SO Number'), 50),
            'otf_no' => $this->cleanString($this->cell($row, $headerMap, 'OTF Number'), 50),
        ]);
    }

    // ══════════════════════════════════════════════════════════════════════════
    // SHARED HELPERS
    // ══════════════════════════════════════════════════════════════════════════

    private function cleanString($value, ?int $maxLength = null): ?string
    {
        if (is_null($value)) {
            return null;
        }

        $string = trim((string) $value);

        if ($string === '' || $string === '-' || strtolower($string) === 'null' || strtolower($string) === 'n/a' || strtolower($string) === 'nat') {
            return null;
        }

        if ($maxLength && mb_strlen($string) > $maxLength) {
            return mb_substr($string, 0, $maxLength);
        }

        return $string;
    }

    /**
     * Whenever the mobile number in the row being imported already exists in
     * xlr8_crm_enquiries (from ANY origin, whether or not this sheet's own
     * primary-key match criteria matches), push a history entry into that
     * existing row's `duplicate` JSON column. History is appended, never
     * overwritten, so every existing row keeps a full log of every sheet
     * import that re-used its mobile number. Saved through EnquiryService (DEC-180).
     */
    private function appendDuplicateEntry(?string $mobile, array $entry): void
    {
        if (empty($mobile)) {
            return;
        }

        foreach (Enquiry::withoutGlobalScopes()->where('mobile', $mobile)->get() as $existingRow) {
            $decoded = empty($existingRow->duplicate) ? [] : json_decode((string) $existingRow->duplicate, true);
            $history = is_array($decoded) ? $decoded : [];
            $history[] = $entry;

            app(EnquiryService::class)->importLeniently(['duplicate' => json_encode($history)], $existingRow);
        }
    }

    /**
     * Update every enquiry matching `$match` with `$data`, or create one from `$match + $data + $insertExtra` (all rows
     * of the old raw update keep being updated). Returns whether a row existed.
     *
     * @param  array<string, mixed>  $match
     * @param  array<string, mixed>  $data
     * @param  array<string, mixed>  $insertExtra  values only a new row gets (its origin)
     * @param  array<string, mixed>  $stats
     */
    private function upsertEnquiry(array $match, array $data, array $insertExtra, array &$stats, int $excelRow): bool
    {
        $rows = Enquiry::withoutGlobalScopes()->where($match)->get();
        if ($rows->isEmpty()) {
            $this->saveEnquiry(array_merge($match, $data, $insertExtra), null, $stats, $excelRow);

            return false;
        }
        foreach ($rows as $row) {
            $this->saveEnquiry($data, $row, $stats, $excelRow);
        }

        return true;
    }

    /**
     * upsertEnquiry() for the Quick / Long sheets: when the first matching enquiry had no SC Mile ID and the sheet now
     * brings one, the assignment date column is set to now.
     *
     * @param  array<string, mixed>  $match
     * @param  array<string, mixed>  $data
     * @param  array<string, mixed>  $insertExtra
     * @param  array<string, mixed>  $stats
     */
    private function upsertEnquiryWithAssignment(array $match, array $data, array $insertExtra, ?string $newScMileId, string $assignDateColumn, $now, array &$stats, int $excelRow): bool
    {
        $first = Enquiry::withoutGlobalScopes()->where($match)->first(['sc_mile_id']);
        if ($first !== null && empty($first->sc_mile_id) && ! empty($newScMileId)) {
            $data[$assignDateColumn] = $now;
        }

        return $this->upsertEnquiry($match, $data, $insertExtra, $stats, $excelRow);
    }

    /**
     * Save one enquiry through EnquiryService in "format, never reject" mode (DEC-180, owner 18-10): the value is
     * formatted and written; a rule it breaks is counted as a warning of the sheet.
     *
     * @param  array<string, mixed>  $data
     * @param  array<string, mixed>  $stats
     */
    private function saveEnquiry(array $data, ?Enquiry $row, array &$stats, int $excelRow): void
    {
        [, $warnings] = app(EnquiryService::class)->importLeniently($data, $row);
        $this->warn($stats, $excelRow, $warnings);
    }

    /**
     * Count a row's format warnings in the sheet's stats and keep the first 50 (row number + field + rule; never the
     * value — no customer data in the log, DEC-106).
     *
     * @param  array<string, mixed>  $stats
     * @param  list<string>  $warnings
     */
    private function warn(array &$stats, int $excelRow, array $warnings): void
    {
        if ($warnings === []) {
            return;
        }
        $stats['warnings'] = ($stats['warnings'] ?? 0) + count($warnings);
        foreach ($warnings as $warning) {
            if (count($stats['warning_list'] ?? []) < 50) {
                $stats['warning_list'][] = "Row {$excelRow}: {$warning}";
            }
        }
    }

    private function loadKeyvalueCache(): void
    {
        if ($this->keyvalueCacheLoaded) {
            return;
        }

        $rows = $this->table('xlr8_utils_keyvalue')
            ->whereIn('keyword_code', self::KEYVALUE_CODES)
            ->where('is_active', 1)
            ->get(['id', 'keyword_code', 'code', 'value', 'parent_id']);

        foreach ($rows as $row) {
            // NEW: cache the row id and current parent_id by keyword_code + code
            // regardless of value, so parent lookups/appends always work.
            $this->keyvalueIdCache[$row->keyword_code][$row->code] = $row->id;
            $this->keyvalueParentCache[$row->keyword_code][$row->code] = $row->parent_id;

            $normalized = $this->normalizeForMatch($row->value);
            if ($normalized === '') {
                continue;
            }
            $this->keyvalueCache[$row->keyword_code][$normalized] = $row->code;
        }

        $this->keyvalueCacheLoaded = true;
    }

    /**
     * NEW: Resolves (or looks up) the id of a keyvalue row by its keyword_code + code.
     * Used to fetch the ENQ_SOURCE row's id so it can be stored as the parent_id
     * of the matching ENQ_SUB_SOURCE row.
     */
    private function getKeyvalueId(string $keywordCode, ?string $code): ?int
    {
        if ($code === null) {
            return null;
        }

        if (isset($this->keyvalueIdCache[$keywordCode][$code])) {
            return $this->keyvalueIdCache[$keywordCode][$code];
        }

        $row = $this->table('xlr8_utils_keyvalue')
            ->where('keyword_code', $keywordCode)
            ->where('code', $code)
            ->first(['id']);

        if ($row) {
            $this->keyvalueIdCache[$keywordCode][$code] = $row->id;

            return $row->id;
        }

        return null;
    }

    /**
     * NEW: Resolves an Enquiry Type -> Enquiry Source -> Enquiry Sub Source chain in
     * one go, so that Source gets linked to its Enquiry Type and Sub Source gets
     * linked to its Source. Each level's parent_id keeps ADDING new parent ids as a
     * comma separated list (e.g. a source seen under Telephone (id 1) then under
     * Walkin (id 2) ends up with parent_id "1,2") instead of overwriting it.
     *
     * @return array{enquiry_type: ?string, source_code: ?string, sub_source: ?string}
     */
    private function resolveEnquiryHierarchy($enqTypeRawValue, $sourceRawValue, $subSourceRawValue): array
    {
        $enqTypeCode = $this->resolveKeyValue('ENQ_TYPE', $enqTypeRawValue);
        $enqTypeId = $this->getKeyvalueId('ENQ_TYPE', $enqTypeCode);

        // NEW: Source's parent_id accumulates every Enquiry Type id it's been seen under
        $sourceCode = $this->resolveKeyValue('ENQ_SOURCE', $sourceRawValue, $enqTypeId);
        $sourceId = $this->getKeyvalueId('ENQ_SOURCE', $sourceCode);

        // Sub Source's parent_id accumulates every Enquiry Source id it's been seen under
        $subSourceCode = $this->resolveKeyValue('ENQ_SUB_SOURCE', $subSourceRawValue, $sourceId);

        return [
            'enquiry_type' => $enqTypeCode,
            'source_code' => $sourceCode,
            'sub_source' => $subSourceCode,
        ];
    }

    private function resolvePurchaseType($rawValue): ?string
    {
        return $this->resolveKeyValue('PURCHASE_TYPE', $rawValue);
    }

    // NEW: added optional $parentId param — when a new keyvalue row has to be created,
    // it's saved with this as its parent_id (e.g. an ENQ_SUB_SOURCE row's parent_id is
    // set to its ENQ_SOURCE row's id). If an existing
    // row is found but doesn't have a parent_id yet, it's backfilled the same way.
    private function resolveKeyValue(string $keywordCode, $rawValue, $parentId = null): ?string
    {
        if ($rawValue === null) {
            return null;
        }

        $rawValue = (string) $rawValue;
        $normalized = $this->normalizeForMatch($rawValue);

        if ($normalized === '') {
            return null;
        }

        if (isset($this->keyvalueCache[$keywordCode][$normalized])) {
            $cachedCode = $this->keyvalueCache[$keywordCode][$normalized];
            $this->addParentId($keywordCode, $cachedCode, $parentId);

            return $cachedCode;
        }

        $trimmedValue = trim(preg_replace('/\s+/', ' ', $rawValue));
        $newCode = $this->generateKeyvalueCode($trimmedValue);

        $existing = $this->table('xlr8_utils_keyvalue')
            ->where('keyword_code', $keywordCode)
            ->where('code', $newCode)
            ->first();

        if ($existing) {
            $this->keyvalueCache[$keywordCode][$normalized] = $existing->code;

            $existingNormalized = $this->normalizeForMatch($existing->value);
            if ($existingNormalized !== $normalized) {
                $this->keyvalueCache[$keywordCode][$existingNormalized] = $existing->code;
            }

            $this->addParentId($keywordCode, $existing->code, $parentId, $existing->parent_id);

            return $existing->code;
        }

        $existingByValue = $this->table('xlr8_utils_keyvalue')
            ->where('keyword_code', $keywordCode)
            ->where('value', $trimmedValue)
            ->first();

        if ($existingByValue) {
            $this->keyvalueCache[$keywordCode][$normalized] = $existingByValue->code;
            $this->addParentId($keywordCode, $existingByValue->code, $parentId, $existingByValue->parent_id);

            return $existingByValue->code;
        }

        try {
            // Written through KeyvalueService, the keyword values' single write path (DEC-055).
            $created = app(KeyvalueService::class)->create([
                'keyword_code' => $keywordCode,
                'code' => $newCode,
                'value' => $trimmedValue,
                'parent_id' => $parentId !== null ? (string) $parentId : null,
            ]);

            $this->keyvalueCache[$keywordCode][$normalized] = $newCode;
            // NEW: seed the parent cache with this row's single starting parent (if any),
            // so future sightings under a different parent get ADDED to this list.
            $this->keyvalueParentCache[$keywordCode][$newCode] = $parentId !== null ? (string) $parentId : null;

            $this->keyvalueIdCache[$keywordCode][$newCode] = (int) $created->id;

            return $newCode;
        } catch (QueryException|ValidationException $e) {
            // Created meanwhile by another run (duplicate): use that row.
            if ($e instanceof ValidationException || $e->getCode() == 23000) {
                $existing = $this->table('xlr8_utils_keyvalue')
                    ->where('keyword_code', $keywordCode)
                    ->where('code', $newCode)
                    ->first();

                if ($existing) {
                    $this->keyvalueCache[$keywordCode][$normalized] = $existing->code;
                    $this->addParentId($keywordCode, $existing->code, $parentId, $existing->parent_id);

                    return $existing->code;
                }
            }

            throw $e;
        }
    }

    /**
     * NEW: Adds $parentId into the code's parent_id column as a comma separated list,
     * without dropping any parent id already stored there — e.g. a Source first seen
     * under Enquiry Type id 1 (parent_id "1") then later seen under Enquiry Type id 2
     * ends up with parent_id "1,2". Safe to call repeatedly; a parent id already
     * present is left untouched.
     */
    private function addParentId(string $keywordCode, string $code, $parentId, $knownCurrentParentId = 'unknown'): void
    {
        if ($parentId === null) {
            return;
        }

        $parentId = (string) $parentId;

        if ($knownCurrentParentId !== 'unknown') {
            $current = $knownCurrentParentId;
        } elseif (array_key_exists($code, $this->keyvalueParentCache[$keywordCode] ?? [])) {
            $current = $this->keyvalueParentCache[$keywordCode][$code];
        } else {
            $current = $this->table('xlr8_utils_keyvalue')
                ->where('keyword_code', $keywordCode)
                ->where('code', $code)
                ->value('parent_id');
        }

        $ids = $this->splitParentIds($current);

        if (in_array($parentId, $ids, true)) {
            // Already linked to this parent — just keep the cache in sync.
            $this->keyvalueParentCache[$keywordCode][$code] = $current;

            return;
        }

        $ids[] = $parentId;
        $newParentId = implode(',', $ids);

        $row = Keyvalue::where('keyword_code', $keywordCode)->where('code', $code)->first();
        if ($row) {
            app(KeyvalueService::class)->addParent($row, $parentId);
        }

        $this->keyvalueParentCache[$keywordCode][$code] = $newParentId;
    }

    /**
     * NEW: Splits a comma separated parent_id string into a clean list of ids.
     */
    private function splitParentIds($parentIdString): array
    {
        if ($parentIdString === null || $parentIdString === '') {
            return [];
        }

        return array_values(array_filter(
            array_map('trim', explode(',', (string) $parentIdString)),
            fn ($v) => $v !== ''
        ));
    }

    private function normalizeForMatch(string $value): string
    {
        return mb_strtolower(trim(preg_replace('/\s+/', ' ', $value)));
    }

    private function generateKeyvalueCode(string $rawValue): string
    {
        $code = mb_strtoupper($rawValue);
        $code = preg_replace('/[^A-Z0-9]+/', '_', $code);
        $code = trim($code, '_');

        return $code !== '' ? $code : 'UNKNOWN';
    }

    /** One sheet of the uploaded workbook, values only (DEC-207 P-30: the other sheets are not loaded). */
    private function loadSheet(string $sheetName): ?Worksheet
    {
        $reader = new Xlsx;
        $reader->setReadDataOnly(true);
        $reader->setLoadSheetsOnly([$sheetName]);

        return $reader->load($this->storedPath)->getSheetByName($sheetName);
    }

    /** Free a loaded sheet and its workbook before the next one is read. */
    private function unloadSheet(Worksheet $sheet): void
    {
        $sheet->getParent()?->disconnectWorksheets();
        gc_collect_cycles();
    }

    /**
     * Every sheet type's columns for the header registry (DEC-215): sheet code `ENQUIRY_{TYPE}` => field code => title.
     *
     * @return array<string, array<string, string>>
     */
    public static function registryColumns(): array
    {
        $out = [];
        foreach (self::SHEET_COLUMNS as $type => $titles) {
            foreach ($titles as $title) {
                $out['ENQUIRY_'.$type][trim((string) preg_replace('/[^a-z0-9]+/', '_', strtolower($title)), '_')] = $title;
            }
        }

        return $out;
    }

    /**
     * DEC-297: the columns this job reads from a sheet type (`SHEET_COLUMNS`) that the sheet's header row lacks (titles
     * the owner registered as other names count, DEC-215).
     *
     * @return list<string>
     */
    private function missingColumns(Worksheet $sheet, string $type): array
    {
        return array_values(array_diff(self::SHEET_COLUMNS[$type] ?? [], array_keys($this->getSheetHeaderMap($sheet, $type))));
    }

    /**
     * DEC-297: the sheet's header row as the file has it (titles in column order), for the blank export to mirror.
     *
     * @return list<mixed>
     */
    private function headerTitles(Worksheet $sheet): array
    {
        return $sheet->rangeToArray('A1:'.$sheet->getHighestColumn().'1', null, true, true, false)[0];
    }

    private function getSheetHeaderMap(Worksheet $sheet, string $type): array
    {
        $headerRow = $sheet->rangeToArray('A1:'.$sheet->getHighestColumn().'1', null, true, true, false)[0];
        // DEC-215: titles the owner registered as other names of a column read as the column's own title
        $columns = self::registryColumns()['ENQUIRY_'.$type] ?? [];
        $headerRow = SheetAliases::apply('ENQUIRY_'.$type, $headerRow, $columns);

        $map = [];
        foreach ($headerRow as $colIndex => $header) {
            $header = trim((string) $header);
            if ($header !== '') {
                $map[$header] = $colIndex;
            }
        }

        return $map;
    }

    /**
     * NEW: Excel/PhpSpreadsheet's getHighestRow() reflects the sheet's "used range",
     * which frequently extends far past the last row that actually has data —
     * e.g. formatting/borders applied to thousands of rows, or old rows that were
     * cleared but not truly deleted. $sheet->toArray() then returns one array
     * entry per row in that inflated range, so every sheet handler ends up
     * iterating (and counting as "skipped") huge numbers of phantom blank rows
     * that don't correspond to real enquiries.
     *
     * This filters those blank rows out, while preserving original array keys
     * (via array_filter, no reindex) so excelRow = $i + 2 math elsewhere keeps
     * pointing at the correct physical row in the spreadsheet.
     */
    private function filterNonEmptyRows(array $rows): array
    {
        return array_filter($rows, [$this, 'rowHasData']);
    }

    /**
     * DEC-266: count a row as skipped and write it to the log with its reason (`ImportSkipLog`, row number only — no
     * customer data, DEC-106).
     *
     * @param  array<string, int>  $stats
     */
    private function skipRow(string $sheet, int $excelRow, string $reason, array &$stats): void
    {
        $stats['skipped']++;
        ImportSkipLog::row(EnquiryImportLogService::TYPE, $sheet, $excelRow, $reason, ['import_log_id' => $this->importLogId]);
        if (count($this->skipLines) < self::MAX_SKIP_LINES) {
            $this->skipLines[] = "{$sheet} row {$excelRow}: {$reason}";   // shown on the import's History page
        }
    }

    private function rowHasData(array $row): bool
    {
        foreach ($row as $value) {
            if ($value === null) {
                continue;
            }
            if (is_string($value) && trim($value) === '') {
                continue;
            }

            return true;
        }

        return false;
    }

    private function cell(array $row, array $headerMap, string $header)
    {
        if (! isset($headerMap[$header])) {
            return null;
        }

        $value = $row[$headerMap[$header]] ?? null;

        if (is_string($value)) {
            $value = trim($value);
        }

        return ($value === '' || $value === null) ? null : $value;
    }

    private function stripNulls(array $data): array
    {
        return array_filter($data, fn ($value) => $value !== null);
    }

    private function formatCallDuration($value): ?string
    {
        if ($value === null || $value === '' || $value === '-' || $value === 'N/A' || $value === 'NaT') {
            return null;
        }

        try {
            if (is_numeric($value)) {
                $num = (float) $value;

                if ($num < 1) {
                    $dt = Date::excelToDateTimeObject($num);

                    return $dt->format('H:i:s');
                }

                $totalSeconds = (int) round($num);
                $h = intdiv($totalSeconds, 3600);
                $m = intdiv($totalSeconds % 3600, 60);
                $s = $totalSeconds % 60;

                return sprintf('%02d:%02d:%02d', $h, $m, $s);
            }

            $str = trim((string) $value);

            if (preg_match('/^(\d{1,3}):([0-5]?\d)(?::([0-5]?\d))?$/', $str, $m)) {
                $h = (int) $m[1];
                $mi = (int) $m[2];
                $s = isset($m[3]) ? (int) $m[3] : 0;

                return sprintf('%02d:%02d:%02d', $h, $mi, $s);
            }

            return null;
        } catch (\Throwable $e) {
            return null;
        }
    }

    private function excelDate($value, bool $withTime = false): ?string
    {
        if ($value === null || $value === '' || $value === '-' || $value === 'N/A' || $value === 'NaT') {
            return null;
        }

        try {
            if (is_numeric($value)) {
                $dt = Date::excelToDateTimeObject($value);
            } else {
                $str = trim((string) $value);

                // Explicitly handle the "27-Sep-25 17:47" style export format
                // (2-digit year + textual month is otherwise ambiguous to auto-parse).
                $dt = \DateTime::createFromFormat('d-M-y H:i', $str)
                    ?: \DateTime::createFromFormat('d-M-y H:i:s', $str)
                    ?: \DateTime::createFromFormat('d-M-Y H:i', $str)
                    ?: \DateTime::createFromFormat('d-M-Y H:i:s', $str)
                    ?: null;

                if (! $dt) {
                    $dt = new \DateTime($str); // fallback for any other format
                }
            }

            // Every sheet now supplies datetime values and every matching SQL
            // column is DATETIME, so always persist full date + time.
            // ($withTime kept in signature only so existing call sites don't break.)
            return $dt->format('Y-m-d H:i:s');
        } catch (\Throwable $e) {
            return null;
        }
    }

    private function secondsToDuration($value): ?string
    {
        if ($value === null || $value === '' || $value === '-' || $value === 'N/A' || $value === 'NaT') {
            return null;
        }

        if (! is_numeric($value)) {
            return null;
        }

        $totalSeconds = (int) round((float) $value);
        $h = intdiv($totalSeconds, 3600);
        $m = intdiv($totalSeconds % 3600, 60);
        $s = $totalSeconds % 60;

        return sprintf('%02d:%02d:%02d', $h, $m, $s);
    }
}
