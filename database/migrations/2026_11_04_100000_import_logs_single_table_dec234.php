<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * DEC-234 — one log table for every import (Sales team, 03-11; replaces their `reset_import_logs_single_source`, which
 * dropped and re-created the live tables): `import_logs` is altered in place and keeps its rows.
 * - `import_type` and `status` become plain strings (a new import only needs an ImportRegistry entry, never a migration;
 *   status queued → processing → success | partial | failed);
 * - new columns `stored_path`, `processed_count`, `stats`, `error_message` and an (import_type, id) index;
 * - the runs of the enquiry workbook's own log `xlr8_crm_import_logs` are copied in as `enquiry_workbook` (once). That
 *   table is left as it is (no longer written) — dropping it is for the owner to decide.
 * down() removes the copied rows and the new columns and puts the two enum lists back (other types → custom).
 */
return new class extends Migration
{
    private const OLD_TYPES = "'standard_users','rules_users','vehicle_definition','custom','rto_sheet'";

    private const OLD_STATUSES = "'pending','processing','success','partial','failed'";

    public function up(): void
    {
        if (! Schema::hasTable('import_logs')) {
            return;
        }
        DB::statement("ALTER TABLE import_logs MODIFY import_type VARCHAR(50) NOT NULL DEFAULT 'custom'");
        DB::statement("ALTER TABLE import_logs MODIFY status VARCHAR(20) NOT NULL DEFAULT 'queued'");
        Schema::table('import_logs', function (Blueprint $table) {
            if (! Schema::hasColumn('import_logs', 'stored_path')) {
                $table->string('stored_path')->nullable()->after('filename');   // the uploaded file (never sent to the page)
            }
            if (! Schema::hasColumn('import_logs', 'processed_count')) {
                $table->unsignedInteger('processed_count')->default(0)->after('total_records');   // progress of a running import
            }
            if (! Schema::hasColumn('import_logs', 'stats')) {
                $table->json('stats')->nullable()->after('errors_count');   // per-sheet / per-tab breakdown
            }
            if (! Schema::hasColumn('import_logs', 'error_message')) {
                $table->text('error_message')->nullable()->after('warnings');   // why a run failed
            }
        });
        if (! Schema::hasIndex('import_logs', ['import_type', 'id'])) {
            Schema::table('import_logs', fn (Blueprint $table) => $table->index(['import_type', 'id']));
        }

        $this->copyEnquiryRuns();
    }

    /** The enquiry workbook's runs, once (skipped when `enquiry_workbook` rows already exist). */
    private function copyEnquiryRuns(): void
    {
        if (! Schema::hasTable('xlr8_crm_import_logs') || DB::table('import_logs')->where('import_type', 'enquiry_workbook')->exists()) {
            return;
        }
        DB::table('xlr8_crm_import_logs')->orderBy('id')->chunkById(500, function ($rows) {
            $insert = [];
            foreach ($rows as $row) {
                $stats = json_decode((string) ($row->stats ?? ''), true);
                $imported = $skipped = 0;
                foreach (is_array($stats) ? $stats : [] as $sheet) {
                    $imported += (int) ($sheet['inserted'] ?? 0) + (int) ($sheet['updated'] ?? 0);
                    $skipped += (int) ($sheet['skipped'] ?? 0);
                }
                $status = strtolower((string) $row->status);
                $finished = in_array($status, ['completed', 'done', 'success'], true);
                $insert[] = [
                    'import_type' => 'enquiry_workbook',
                    'user_id' => $row->created_by,
                    'filename' => mb_substr((string) $row->file_name, 0, 255),
                    'status' => $finished ? ($skipped > 0 ? 'partial' : 'success') : 'failed',
                    'total_records' => (int) $row->total_rows,
                    'processed_count' => (int) $row->processed_rows,
                    'imported_count' => $imported,
                    'skipped_count' => $skipped,
                    'stats' => is_array($stats) ? json_encode($stats) : null,
                    'error_message' => $finished ? null : ($row->error_message ?: 'Carried over from the old enquiry log without an end ('.$status.').'),
                    'completed_at' => $finished ? $row->updated_at : null,
                    'created_at' => $row->created_at,
                    'updated_at' => $row->updated_at,
                    'deleted_at' => $row->deleted_at,
                ];
            }
            DB::table('import_logs')->insert($insert);
        });
    }

    public function down(): void
    {
        if (! Schema::hasTable('import_logs')) {
            return;
        }
        DB::table('import_logs')->where('import_type', 'enquiry_workbook')->delete();
        if (Schema::hasIndex('import_logs', ['import_type', 'id'])) {
            Schema::table('import_logs', fn (Blueprint $table) => $table->dropIndex(['import_type', 'id']));
        }
        Schema::table('import_logs', function (Blueprint $table) {
            foreach (['stored_path', 'processed_count', 'stats', 'error_message'] as $column) {
                if (Schema::hasColumn('import_logs', $column)) {
                    $table->dropColumn($column);
                }
            }
        });
        DB::table('import_logs')->whereNotIn('import_type', ['standard_users', 'rules_users', 'vehicle_definition', 'custom', 'rto_sheet'])->update(['import_type' => 'custom']);
        DB::table('import_logs')->where('status', 'queued')->update(['status' => 'pending']);
        DB::statement('ALTER TABLE import_logs MODIFY import_type ENUM('.self::OLD_TYPES.") NOT NULL DEFAULT 'standard_users'");
        DB::statement('ALTER TABLE import_logs MODIFY status ENUM('.self::OLD_STATUSES.") NOT NULL DEFAULT 'pending'");
    }
};
