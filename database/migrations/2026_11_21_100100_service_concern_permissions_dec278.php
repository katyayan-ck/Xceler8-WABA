<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\PermissionRegistrar;

/**
 * DEC-300 (owner 21-11): the Service module (SRV) with its first process, Service concerns (SCNC): `srv.scnc.vw` (the
 * Service → Concern list and form) and `srv.scnc.ed` (save the form), granted to the superadmin designation. down()
 * removes the rights, the process and the module.
 */
return new class extends Migration
{
    private const MODULE = ['SRV', 'Service', 'Service department screens (DEC-300)'];

    private const PROCESS = ['SCNC', 'Service concerns', 'Service → Concern: the Sarathi concerns list and form (DEC-300)'];

    /** permission => description */
    private const PERMISSIONS = [
        'srv.scnc.vw' => 'View the service concerns (Service → Concern)',
        'srv.scnc.ed' => 'Fill the service concern form (Service → Concern)',
    ];

    public function up(): void
    {
        if (! Schema::hasTable('xlr8_iam_permissions') || ! Schema::hasTable('xlr8_iam_process') || ! Schema::hasTable('xlr8_iam_module')) {
            return;
        }
        $now = now();
        [$module, $moduleName, $moduleText] = self::MODULE;
        if (! DB::table('xlr8_iam_module')->where('code', $module)->exists()) {
            DB::table('xlr8_iam_module')->insert(['code' => $module, 'name' => $moduleName, 'description' => $moduleText,
                'is_active' => 1, 'created_at' => $now, 'updated_at' => $now]);
        }
        [$process, $processName, $processText] = self::PROCESS;
        if (! DB::table('xlr8_iam_process')->where('code', $process)->exists()) {
            DB::table('xlr8_iam_process')->insert(['module_code' => $module, 'code' => $process, 'name' => $processName,
                'description' => $processText, 'is_active' => 1, 'created_at' => $now, 'updated_at' => $now]);
        }
        foreach (self::PERMISSIONS as $permission => $text) {
            if (! DB::table('xlr8_iam_permissions')->where('name', $permission)->where('guard_name', 'web')->exists()) {
                DB::table('xlr8_iam_permissions')->insert(['name' => $permission, 'guard_name' => 'web', 'module_code' => $module,
                    'process_code' => $process, 'description' => $text, 'created_at' => $now, 'updated_at' => $now]);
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
        if (Schema::hasTable('xlr8_iam_module')) {
            DB::table('xlr8_iam_module')->where('code', self::MODULE[0])->delete();
        }
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
};
