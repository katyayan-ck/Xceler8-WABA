<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\PermissionRegistrar;

/**
 * DEC-298 (owner 20-11): Sales → Concern — process OCNC (OEM concerns) with a view and an edit right per page (Pre
 * Sales, Post Sales, ITC), granted to the superadmin designation. The existing CNCN process (internal concerns from
 * CRM feedback, DEC-163) is a different screen and is not touched. down() removes the rights and the process.
 */
return new class extends Migration
{
    private const PROCESS = ['OCNC', 'OEM concerns', 'Sales → Concern: Pre Sales, Post Sales and ITC concern screens (DEC-298)'];

    /** permission => description */
    private const PERMISSIONS = [
        'sls.ocnc.pre_vw' => 'View the Pre Sales concerns (Sales → Concern)',
        'sls.ocnc.pre_ed' => 'Fill the Pre Sales concern form (Sales → Concern)',
        'sls.ocnc.post_vw' => 'View the Post Sales concerns (Sales → Concern)',
        'sls.ocnc.post_ed' => 'Fill the Post Sales concern form (Sales → Concern)',
        'sls.ocnc.itc_vw' => 'View the ITC concerns (Sales → Concern)',
        'sls.ocnc.itc_ed' => 'Fill the ITC concern form (Sales → Concern)',
    ];

    public function up(): void
    {
        if (! Schema::hasTable('xlr8_iam_permissions') || ! Schema::hasTable('xlr8_iam_process')) {
            return;
        }
        $now = now();
        [$code, $name, $description] = self::PROCESS;
        if (! DB::table('xlr8_iam_process')->where('code', $code)->exists()) {
            DB::table('xlr8_iam_process')->insert(['module_code' => 'SLS', 'code' => $code, 'name' => $name,
                'description' => $description, 'is_active' => 1, 'created_at' => $now, 'updated_at' => $now]);
        }
        foreach (self::PERMISSIONS as $permission => $text) {
            if (! DB::table('xlr8_iam_permissions')->where('name', $permission)->where('guard_name', 'web')->exists()) {
                DB::table('xlr8_iam_permissions')->insert(['name' => $permission, 'guard_name' => 'web', 'module_code' => 'SLS',
                    'process_code' => $code, 'description' => $text, 'created_at' => $now, 'updated_at' => $now]);
            }
        }
        if (Schema::hasTable('xlr8_iam_role_has_permissions')) {
            $roleIds = DB::table(config('permission.table_names.roles'))->where('name', 'superadmin')->where('guard_name', 'web')->pluck('id');
            $permissionIds = DB::table('xlr8_iam_permissions')->whereIn('name', array_keys(self::PERMISSIONS))->where('guard_name', 'web')->pluck('id');
            foreach ($roleIds as $roleId) {
                foreach ($permissionIds as $permissionId) {
                    DB::table('xlr8_iam_role_has_permissions')->insertOrIgnore(['permission_id' => $permissionId, 'role_id' => $roleId]);
                }
            }
        }
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        if (! Schema::hasTable('xlr8_iam_permissions') || ! Schema::hasTable('xlr8_iam_process')) {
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
