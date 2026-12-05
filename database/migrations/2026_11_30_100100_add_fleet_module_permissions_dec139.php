<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\PermissionRegistrar;

/**
 * DEC-139 (GPS phase G1): IAM module `FLT` (Fleet), processes `FVEH` (fleet vehicles, devices, odometer) and `ASGN`
 * (user ↔ vehicle ↔ role assignments), and their permissions. Granted to superadmin only; the owner grants them to
 * designations. Idempotent; down() removes the permissions, their grants, the processes and the module.
 */
return new class extends Migration
{
    private const PROCESSES = [
        'FVEH' => ['Fleet Vehicles', 'Fleet vehicles, GPS devices and odometer readings'],
        'ASGN' => ['Fleet Assignments', 'Who drives, monitors or holds each fleet vehicle'],
    ];

    private const PERMISSIONS = [
        'flt.fveh.vw' => ['FVEH', 'See fleet vehicles, their GPS devices and odometer history (Fleet).'],
        'flt.fveh.cr' => ['FVEH', 'Add fleet vehicles (Fleet).'],
        'flt.fveh.ed' => ['FVEH', 'Change fleet vehicles, map / remove GPS devices, record odometer readings (Fleet).'],
        'flt.asgn.vw' => ['ASGN', 'See who is assigned to fleet vehicles (Fleet).'],
        'flt.asgn.mg' => ['ASGN', 'Assign and end test-drive champions, monitors and staff users on fleet vehicles (Fleet).'],
    ];

    public function up(): void
    {
        if (! Schema::hasTable('xlr8_iam_permissions') || ! Schema::hasTable('xlr8_iam_process') || ! Schema::hasTable('xlr8_iam_module')) {
            return;
        }
        $now = now();
        if (! DB::table('xlr8_iam_module')->where('code', 'FLT')->exists()) {
            DB::table('xlr8_iam_module')->insert(['code' => 'FLT', 'name' => 'Fleet', 'description' => 'GPS fleet and test-drive vehicles (DEC-136)',
                'is_active' => 1, 'created_at' => $now, 'updated_at' => $now]);
        }
        foreach (self::PROCESSES as $code => [$name, $description]) {
            if (! DB::table('xlr8_iam_process')->where('module_code', 'FLT')->where('code', $code)->exists()) {
                DB::table('xlr8_iam_process')->insert(['module_code' => 'FLT', 'code' => $code, 'name' => $name, 'description' => $description,
                    'is_active' => 1, 'created_at' => $now, 'updated_at' => $now]);
            }
        }
        $superadmin = DB::table('xlr8_admin_designation')->where('name', 'superadmin')->where('guard_name', 'web')->value('id');
        foreach (self::PERMISSIONS as $name => [$process, $description]) {
            $row = ['name' => $name, 'guard_name' => 'web', 'module_code' => 'FLT', 'process_code' => $process, 'created_at' => $now, 'updated_at' => $now];
            if (Schema::hasColumn('xlr8_iam_permissions', 'description')) {
                $row['description'] = $description;
            }
            $id = DB::table('xlr8_iam_permissions')->where('name', $name)->where('guard_name', 'web')->value('id')
                ?? DB::table('xlr8_iam_permissions')->insertGetId($row);
            if ($superadmin && ! DB::table('xlr8_iam_role_has_permissions')->where('permission_id', $id)->where('role_id', $superadmin)->exists()) {
                DB::table('xlr8_iam_role_has_permissions')->insert(['permission_id' => $id, 'role_id' => $superadmin]);
            }
        }
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        if (! Schema::hasTable('xlr8_iam_permissions')) {
            return;
        }
        foreach (array_keys(self::PERMISSIONS) as $name) {
            $id = DB::table('xlr8_iam_permissions')->where('name', $name)->where('guard_name', 'web')->value('id');
            if ($id) {
                DB::table('xlr8_iam_role_has_permissions')->where('permission_id', $id)->delete();
                DB::table('xlr8_iam_model_has_permissions')->where('permission_id', $id)->delete();
                DB::table('xlr8_iam_permissions')->where('id', $id)->delete();
            }
        }
        if (Schema::hasTable('xlr8_iam_process')) {
            DB::table('xlr8_iam_process')->where('module_code', 'FLT')->delete();
        }
        if (Schema::hasTable('xlr8_iam_module')) {
            DB::table('xlr8_iam_module')->where('code', 'FLT')->delete();
        }
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
};
