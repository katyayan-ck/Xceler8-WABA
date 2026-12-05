<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\PermissionRegistrar;

/**
 * DEC-106 (05-10 scan, P1): the Sales Cashier screens (special discount, RTO charges) had no permission check. New SLS
 * process `CASH` and `sls.cash.vw`, granted to every designation that holds `sls.bkng.vw` today so nobody loses the
 * screens they see now (plus superadmin). Idempotent; down() removes the permission, its grants and the process.
 */
return new class extends Migration
{
    private const PERMISSION = 'sls.cash.vw';

    public function up(): void
    {
        if (! Schema::hasTable('xlr8_iam_permissions') || ! Schema::hasTable('xlr8_iam_process')) {
            return;
        }
        $now = now();
        if (! DB::table('xlr8_iam_process')->where('module_code', 'SLS')->where('code', 'CASH')->exists()) {
            DB::table('xlr8_iam_process')->insert(['module_code' => 'SLS', 'code' => 'CASH', 'name' => 'Sales Cashier',
                'description' => 'Cashier screens: special discount, RTO charges', 'is_active' => 1,
                'created_at' => $now, 'updated_at' => $now]);
        }
        $row = ['name' => self::PERMISSION, 'guard_name' => 'web', 'module_code' => 'SLS', 'process_code' => 'CASH',
            'created_at' => $now, 'updated_at' => $now];
        if (Schema::hasColumn('xlr8_iam_permissions', 'description')) {
            $row['description'] = 'Open the Sales Cashier screens (special discount, RTO charges) (Sales).';
        }
        $id = DB::table('xlr8_iam_permissions')->where('name', self::PERMISSION)->where('guard_name', 'web')->value('id')
            ?? DB::table('xlr8_iam_permissions')->insertGetId($row);

        $bookingView = DB::table('xlr8_iam_permissions')->where('name', 'sls.bkng.vw')->where('guard_name', 'web')->value('id');
        $roleIds = $bookingView ? DB::table('xlr8_iam_role_has_permissions')->where('permission_id', $bookingView)->pluck('role_id')->all() : [];
        $superadmin = DB::table('xlr8_admin_designation')->where('name', 'superadmin')->where('guard_name', 'web')->value('id');
        foreach (array_unique(array_filter([...$roleIds, $superadmin])) as $roleId) {
            if (! DB::table('xlr8_iam_role_has_permissions')->where('permission_id', $id)->where('role_id', $roleId)->exists()) {
                DB::table('xlr8_iam_role_has_permissions')->insert(['permission_id' => $id, 'role_id' => $roleId]);
            }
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
            DB::table('xlr8_iam_process')->where('module_code', 'SLS')->where('code', 'CASH')->delete();
        }
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
};
