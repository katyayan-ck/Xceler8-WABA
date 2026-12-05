<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\PermissionRegistrar;

/**
 * DEC-099 (W19f, F1): the four import hub pages (`admin/imports/{admin,sales,service,spares}`) need the new permission
 * `UTL_IMPORT_VIEW` (UTL process `IMPORT`). Granted to superadmin only — grant it to designations from Org → Designation.
 * Idempotent; down() removes the permission, its grants and the process.
 */
return new class extends Migration
{
    private const PERMISSION = 'UTL_IMPORT_VIEW';

    public function up(): void
    {
        if (! Schema::hasTable('xlr8_iam_permissions') || ! Schema::hasTable('xlr8_iam_process')) {
            return;
        }
        $now = now();
        if (! DB::table('xlr8_iam_process')->where('module_code', 'UTL')->where('code', 'IMPORT')->exists()) {
            DB::table('xlr8_iam_process')->insert(['module_code' => 'UTL', 'code' => 'IMPORT', 'name' => 'Imports',
                'description' => 'Import hub pages (DEC-099)', 'is_active' => 1, 'created_at' => $now, 'updated_at' => $now]);
        }
        $id = DB::table('xlr8_iam_permissions')->where('name', self::PERMISSION)->where('guard_name', 'web')->value('id')
            ?? DB::table('xlr8_iam_permissions')->insertGetId(['name' => self::PERMISSION, 'guard_name' => 'web', 'module_code' => 'UTL',
                'process_code' => 'IMPORT', 'created_at' => $now, 'updated_at' => $now]);
        $roleId = DB::table('xlr8_admin_designation')->where('name', 'superadmin')->where('guard_name', 'web')->value('id');
        if ($roleId && ! DB::table('xlr8_iam_role_has_permissions')->where('permission_id', $id)->where('role_id', $roleId)->exists()) {
            DB::table('xlr8_iam_role_has_permissions')->insert(['permission_id' => $id, 'role_id' => $roleId]);
        }
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        if (! Schema::hasTable('xlr8_iam_permissions')) {
            return;
        }
        $id = DB::table('xlr8_iam_permissions')->where('name', self::PERMISSION)->where('guard_name', 'web')->value('id');
        if ($id) {
            DB::table('xlr8_iam_role_has_permissions')->where('permission_id', $id)->delete();
            DB::table('xlr8_iam_model_has_permissions')->where('permission_id', $id)->delete();
            DB::table('xlr8_iam_permissions')->where('id', $id)->delete();
        }
        if (Schema::hasTable('xlr8_iam_process')) {
            DB::table('xlr8_iam_process')->where('module_code', 'UTL')->where('code', 'IMPORT')->delete();
        }
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
};
