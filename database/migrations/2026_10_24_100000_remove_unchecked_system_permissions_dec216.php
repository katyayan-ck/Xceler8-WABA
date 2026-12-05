<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\PermissionRegistrar;

/**
 * DEC-216 / finding D-29 (owner 24-10 "remove"): `sys.dash.vw` and `sys.perf.vw` were minted but no screen, route or
 * menu entry checks them (the dashboard is everyone's landing page; the performance report has no screen). Removes the
 * two permissions with their designation / user grants and per-user denials. The SYS process codes `DASH` / `PERF`
 * and their response-code numbers stay (numbers are never reused).
 *
 * down() restores the two permissions as they were: `sys.dash.vw` granted to every designation (as
 * `GrantDashboardPermissionSeeder` did, BUG-160) and `sys.perf.vw` to the superadmin role.
 */
return new class extends Migration
{
    /** @var array<string, array{process: string, description: string}> */
    private const PERMISSIONS = [
        'sys.dash.vw' => ['process' => 'DASH', 'description' => 'Open and view Dashboard screens and records (System).'],
        'sys.perf.vw' => ['process' => 'PERF', 'description' => 'Open and view Performance report screens and records (System).'],
    ];

    public function up(): void
    {
        if (! Schema::hasTable('xlr8_iam_permissions')) {
            return;
        }
        foreach (array_keys(self::PERMISSIONS) as $name) {
            $id = DB::table('xlr8_iam_permissions')->where('name', $name)->where('guard_name', 'web')->value('id');
            if (! $id) {
                continue;
            }
            DB::table('xlr8_iam_role_has_permissions')->where('permission_id', $id)->delete();
            DB::table('xlr8_iam_model_has_permissions')->where('permission_id', $id)->delete();
            if (Schema::hasTable('xlr8_iam_user_permission_denials')) {
                DB::table('xlr8_iam_user_permission_denials')->where('permission_id', $id)->delete();
            }
            DB::table('xlr8_iam_permissions')->where('id', $id)->delete();
        }
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        if (! Schema::hasTable('xlr8_iam_permissions')) {
            return;
        }
        foreach (self::PERMISSIONS as $name => $p) {
            if (! DB::table('xlr8_iam_permissions')->where('name', $name)->where('guard_name', 'web')->exists()) {
                DB::table('xlr8_iam_permissions')->insert(['name' => $name, 'guard_name' => 'web', 'module_code' => 'SYS',
                    'process_code' => $p['process'], 'description' => $p['description'], 'created_at' => now(), 'updated_at' => now()]);
            }
        }
        $dash = DB::table('xlr8_iam_permissions')->where('name', 'sys.dash.vw')->value('id');
        $perf = DB::table('xlr8_iam_permissions')->where('name', 'sys.perf.vw')->value('id');
        $roles = DB::table('xlr8_admin_designation')->where('guard_name', 'web')->pluck('id', 'name');
        foreach ($roles as $roleName => $roleId) {
            DB::table('xlr8_iam_role_has_permissions')->insertOrIgnore(['permission_id' => $dash, 'role_id' => $roleId]);
            if ($roleName === 'superadmin') {
                DB::table('xlr8_iam_role_has_permissions')->insertOrIgnore(['permission_id' => $perf, 'role_id' => $roleId]);
            }
        }
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
};
