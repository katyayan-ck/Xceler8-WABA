<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\PermissionRegistrar;

/**
 * DEC-106 (owner 05-10): the API documentation (`{APP_URL}/api/v1/documentation` and its spec) is for signed-in admins
 * holding `sys.apid.vw` outside `local` (config/l5-swagger.php). New SYS process `APID`; granted to superadmin only —
 * the owner grants it to the IT / app-team designations. Idempotent; down() removes the permission, grants and process.
 */
return new class extends Migration
{
    private const PERMISSION = 'sys.apid.vw';

    public function up(): void
    {
        if (! Schema::hasTable('xlr8_iam_permissions') || ! Schema::hasTable('xlr8_iam_process')) {
            return;
        }
        $now = now();
        if (! DB::table('xlr8_iam_process')->where('module_code', 'SYS')->where('code', 'APID')->exists()) {
            DB::table('xlr8_iam_process')->insert(['module_code' => 'SYS', 'code' => 'APID', 'name' => 'Api Documentation',
                'description' => 'The API documentation pages (Swagger UI and the OpenAPI spec)', 'is_active' => 1,
                'created_at' => $now, 'updated_at' => $now]);
        }
        $row = ['name' => self::PERMISSION, 'guard_name' => 'web', 'module_code' => 'SYS', 'process_code' => 'APID',
            'created_at' => $now, 'updated_at' => $now];
        if (Schema::hasColumn('xlr8_iam_permissions', 'description')) {
            $row['description'] = 'Open the API documentation (Swagger UI and the OpenAPI spec) (System).';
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
            DB::table('xlr8_iam_process')->where('module_code', 'SYS')->where('code', 'APID')->delete();
        }
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
};
