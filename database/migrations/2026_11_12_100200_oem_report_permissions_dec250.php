<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\PermissionRegistrar;

/**
 * DEC-265: the processes and rights of the OEM report workbooks on the Sales imports page — `SLS · MIS` (OEM MIS report)
 * and `SLS · DMSR` (OEM dealer reports: retail, billing, stock, claims), each with import (`im`) and blank-export (`ex`).
 * No designation holds them until the owner grants them (config/designation_permissions.php). down() removes them with
 * their grants.
 */
return new class extends Migration
{
    private const PROCESSES = [
        'MIS' => ['OEM MIS report', 'MIS Report workbook: rules, funds, outstanding, live orders (DEC-265)'],
        'DMSR' => ['OEM dealer reports', 'Retail, billing, stock and claims workbook (DEC-265)'],
    ];

    private const PERMISSIONS = [
        'sls.mis.im' => ['MIS', 'Import the OEM MIS Report workbook (Sales imports)'],
        'sls.mis.ex' => ['MIS', 'Export the blank OEM MIS Report workbook (Sales imports)'],
        'sls.dmsr.im' => ['DMSR', 'Import the OEM Retail, Billing, Stock and Claims workbook (Sales imports)'],
        'sls.dmsr.ex' => ['DMSR', 'Export the blank OEM Retail, Billing, Stock and Claims workbook (Sales imports)'],
    ];

    public function up(): void
    {
        $now = now();
        if (Schema::hasTable('xlr8_iam_process')) {
            foreach (self::PROCESSES as $code => [$name, $description]) {
                if (! DB::table('xlr8_iam_process')->where('code', $code)->exists()) {
                    DB::table('xlr8_iam_process')->insert(['module_code' => 'SLS', 'code' => $code, 'name' => $name,
                        'description' => $description, 'is_active' => 1, 'created_at' => $now, 'updated_at' => $now]);
                }
            }
        }
        if (Schema::hasTable('xlr8_iam_permissions')) {
            foreach (self::PERMISSIONS as $name => [$process, $description]) {
                if (! DB::table('xlr8_iam_permissions')->where('name', $name)->where('guard_name', 'web')->exists()) {
                    DB::table('xlr8_iam_permissions')->insert(['name' => $name, 'guard_name' => 'web', 'module_code' => 'SLS',
                        'process_code' => $process, 'description' => $description, 'created_at' => $now, 'updated_at' => $now]);
                }
            }
            app(PermissionRegistrar::class)->forgetCachedPermissions();
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('xlr8_iam_permissions')) {
            $ids = DB::table('xlr8_iam_permissions')->whereIn('name', array_keys(self::PERMISSIONS))->where('guard_name', 'web')->pluck('id');
            DB::table('xlr8_iam_role_has_permissions')->whereIn('permission_id', $ids)->delete();
            DB::table('xlr8_iam_model_has_permissions')->whereIn('permission_id', $ids)->delete();
            DB::table('xlr8_iam_permissions')->whereIn('id', $ids)->delete();
            app(PermissionRegistrar::class)->forgetCachedPermissions();
        }
        if (Schema::hasTable('xlr8_iam_process')) {
            DB::table('xlr8_iam_process')->whereIn('code', array_keys(self::PROCESSES))->delete();
        }
    }
};
