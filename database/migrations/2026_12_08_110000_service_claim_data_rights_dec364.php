<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\PermissionRegistrar;

/**
 * DEC-364 (owner 08-12): the Service Claim Data workbook's process (SLS · SCLD) and its rights `sls.scld.im` (import) /
 * `sls.scld.ex` (blank workbook), granted to the superadmin designation like the other Sarathi workbooks (DEC-296).
 * down() removes the grants, the rights and the process.
 */
return new class extends Migration
{
    private const PROCESS = ['SCLD', 'Service Claim Data', 'Sarathi workbook: Claimed Unclaimed, Warranty Claim Detailed, FSC Claim Status, Claim Status, Index claim rules (DEC-364)'];

    private const PERMISSIONS = [
        'sls.scld.im' => 'Import the service Claim Data workbook (Service imports)',
        'sls.scld.ex' => 'Export the blank service Claim Data workbook (Service imports)',
    ];

    public function up(): void
    {
        if (! Schema::hasTable('xlr8_iam_permissions') || ! Schema::hasTable('xlr8_iam_process')) {
            return;
        }
        $now = now();
        [$code, $name, $description] = self::PROCESS;
        if (! DB::table('xlr8_iam_process')->where('code', $code)->exists()) {
            DB::table('xlr8_iam_process')->insert(['module_code' => 'SLS', 'code' => $code, 'name' => $name, 'description' => $description,
                'is_active' => 1, 'created_at' => $now, 'updated_at' => $now]);
        }
        foreach (self::PERMISSIONS as $permission => $text) {
            if (! DB::table('xlr8_iam_permissions')->where('name', $permission)->where('guard_name', 'web')->exists()) {
                DB::table('xlr8_iam_permissions')->insert(['name' => $permission, 'guard_name' => 'web', 'module_code' => 'SLS',
                    'process_code' => $code, 'description' => $text, 'created_at' => $now, 'updated_at' => $now]);
            }
        }
        if (Schema::hasTable('xlr8_iam_role_has_permissions')) {
            $ids = DB::table('xlr8_iam_permissions')->whereIn('name', array_keys(self::PERMISSIONS))->where('guard_name', 'web')->pluck('id');
            foreach (DB::table(config('permission.table_names.roles'))->where('name', 'superadmin')->where('guard_name', 'web')->pluck('id') as $roleId) {
                foreach ($ids as $id) {
                    DB::table('xlr8_iam_role_has_permissions')->insertOrIgnore(['permission_id' => $id, 'role_id' => $roleId]);
                }
            }
        }
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        if (! Schema::hasTable('xlr8_iam_permissions')) {
            return;
        }
        $ids = DB::table('xlr8_iam_permissions')->whereIn('name', array_keys(self::PERMISSIONS))->where('guard_name', 'web')->pluck('id');
        DB::table('xlr8_iam_role_has_permissions')->whereIn('permission_id', $ids)->delete();
        DB::table('xlr8_iam_model_has_permissions')->whereIn('permission_id', $ids)->delete();
        if (Schema::hasTable('xlr8_iam_user_permission_denials') && Schema::hasColumn('xlr8_iam_user_permission_denials', 'permission_id')) {
            DB::table('xlr8_iam_user_permission_denials')->whereIn('permission_id', $ids)->delete();
        }
        DB::table('xlr8_iam_permissions')->whereIn('id', $ids)->delete();
        DB::table('xlr8_iam_process')->where('code', self::PROCESS[0])->delete();
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
};
