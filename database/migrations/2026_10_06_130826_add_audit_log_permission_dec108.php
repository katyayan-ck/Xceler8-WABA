<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\PermissionRegistrar;

/**
 * DEC-108 (to-do 1.7 / S14): System → Audit log needs `sys.audt.vw`. New SYS process `AUDT`; granted to superadmin only —
 * the owner grants it to the designations that review changes. Idempotent; down() removes the permission, grants and
 * process.
 */
return new class extends Migration
{
    private const PERMISSION = 'sys.audt.vw';

    public function up(): void
    {
        if (! Schema::hasTable('xlr8_iam_permissions') || ! Schema::hasTable('xlr8_iam_process')) {
            return;
        }
        $now = now();
        if (! DB::table('xlr8_iam_process')->where('module_code', 'SYS')->where('code', 'AUDT')->exists()) {
            DB::table('xlr8_iam_process')->insert(['module_code' => 'SYS', 'code' => 'AUDT', 'name' => 'Audit Log',
                'description' => 'Who changed what: the audit trail of the masters, users and settings', 'is_active' => 1,
                'created_at' => $now, 'updated_at' => $now]);
        }
        $row = ['name' => self::PERMISSION, 'guard_name' => 'web', 'module_code' => 'SYS', 'process_code' => 'AUDT',
            'created_at' => $now, 'updated_at' => $now];
        if (Schema::hasColumn('xlr8_iam_permissions', 'description')) {
            $row['description'] = 'View the audit log — who changed which master, user or setting, old → new (System).';
        }
        $id = DB::table('xlr8_iam_permissions')->where('name', self::PERMISSION)->where('guard_name', 'web')->value('id')
            ?? DB::table('xlr8_iam_permissions')->insertGetId($row);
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
            DB::table('xlr8_iam_process')->where('module_code', 'SYS')->where('code', 'AUDT')->delete();
        }
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
};
