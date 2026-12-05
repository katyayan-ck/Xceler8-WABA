<?php

use App\Support\Permissions\PermissionCode;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * DEC-104: every permission gets a plain-English `description` (what it lets the user do), shown on hover next to the
 * permission name on the Permission, Designation and User screens and carried in the IAM workbook. Existing rows are
 * pre-filled from PermissionCode::describe(); the processes that had no description get one.
 */
return new class extends Migration
{
    /** Process descriptions that were blank (module code => process code => text). */
    private const PROCESSES = [
        'ORG' => ['ENTITY' => 'Reference data shared by the organisation screens'],
        'UTL' => [
            'NOTY' => 'In-app and push notifications',
            'CHAT' => 'Chat and history timeline on records',
            'DOCS' => 'Documents attached to records and the document library',
            'TASK' => 'Tasks assigned between users',
            'TCKT' => 'Tickets and the ticket desk',
            'APPR' => 'Approval requests and their rules',
            'TPL' => 'Message templates for customer communication',
            'COMM' => 'Customer communication channels (WhatsApp, calls)',
        ],
        'SYS' => ['DASH' => 'The admin dashboard', 'PERF' => 'The performance report'],
    ];

    public function up(): void
    {
        if (! Schema::hasColumn('xlr8_iam_permissions', 'description')) {
            Schema::table('xlr8_iam_permissions', function (Blueprint $table) {
                $table->string('description', 500)->nullable()->after('process_code');
            });
        }

        foreach (self::PROCESSES as $module => $processes) {
            foreach ($processes as $code => $text) {
                DB::table('xlr8_iam_process')->where('module_code', $module)->where('code', $code)
                    ->where(fn ($q) => $q->whereNull('description')->orWhereIn('description', ['', 'DEC-104']))
                    ->update(['description' => $text]);
            }
        }

        $modules = DB::table('xlr8_iam_module')->pluck('name', 'code');
        $processes = DB::table('xlr8_iam_process')->get(['module_code', 'code', 'name'])
            ->mapWithKeys(fn ($p) => [$p->module_code.'|'.$p->code => $p->name]);

        foreach (DB::table('xlr8_iam_permissions')->whereNull('description')->get(['id', 'name', 'module_code', 'process_code']) as $row) {
            $moduleName = $modules[$row->module_code] ?? $row->module_code;
            $processName = $processes[$row->module_code.'|'.$row->process_code] ?? $moduleName;
            DB::table('xlr8_iam_permissions')->where('id', $row->id)
                ->update(['description' => PermissionCode::describe($row->name, (string) $moduleName, (string) $processName)]);
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('xlr8_iam_permissions', 'description')) {
            Schema::table('xlr8_iam_permissions', function (Blueprint $table) {
                $table->dropColumn('description');
            });
        }
        // The filled process descriptions stay: they were blank before and are harmless.
    }
};
