<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\PermissionRegistrar;

/**
 * DEC-295 (owner 17-11: "make new permission for all of them and give it to the superadmin for now"): the processes and
 * rights of the service add-on Google sheets on the Sales imports page — `SLS · MXCR` Maxicare (`sls.mxcr.im`),
 * `SLS · SSHD` Service Shield (`sls.sshd.im`), `SLS · SRSA` Service RSA (`sls.srsa.im`; SHLD / RSA are the pricing
 * masters) — granted to the superadmin designation. down() removes the rights with their grants and the processes.
 */
return new class extends Migration
{
    /** process code => [name, description, permission, permission description] */
    private const PROCESSES = [
        'MXCR' => ['Maxicare (service)', 'Maxicare treatments done in the workshop — Google sheet (DEC-295)',
            'sls.mxcr.im', 'Pull the Maxicare Service Google sheet (Sales imports)'],
        'SSHD' => ['Service Shield', 'Shield plans sold by the workshop — Google sheet (DEC-295)',
            'sls.sshd.im', 'Pull the Shield Google sheet (Sales imports)'],
        'SRSA' => ['Service RSA', 'RSA plans sold by the workshop — Google sheet (DEC-295)',
            'sls.srsa.im', 'Pull the RSA Google sheet (Sales imports)'],
    ];

    public function up(): void
    {
        $now = now();
        foreach (self::PROCESSES as $code => [$name, $description, $permission, $permissionDescription]) {
            if (Schema::hasTable('xlr8_iam_process') && ! DB::table('xlr8_iam_process')->where('code', $code)->exists()) {
                DB::table('xlr8_iam_process')->insert(['module_code' => 'SLS', 'code' => $code, 'name' => $name,
                    'description' => $description, 'is_active' => 1, 'created_at' => $now, 'updated_at' => $now]);
            }
            if (Schema::hasTable('xlr8_iam_permissions') && ! DB::table('xlr8_iam_permissions')->where('name', $permission)->where('guard_name', 'web')->exists()) {
                DB::table('xlr8_iam_permissions')->insert(['name' => $permission, 'guard_name' => 'web', 'module_code' => 'SLS',
                    'process_code' => $code, 'description' => $permissionDescription, 'created_at' => $now, 'updated_at' => $now]);
            }
        }

        if (Schema::hasTable('xlr8_iam_permissions') && Schema::hasTable('xlr8_iam_role_has_permissions')) {
            $roleIds = DB::table(config('permission.table_names.roles'))->where('name', 'superadmin')->where('guard_name', 'web')->pluck('id');
            $permissionIds = DB::table('xlr8_iam_permissions')->whereIn('name', array_column(self::PROCESSES, 2))->where('guard_name', 'web')->pluck('id');
            foreach ($roleIds as $roleId) {
                foreach ($permissionIds as $permissionId) {
                    DB::table('xlr8_iam_role_has_permissions')->insertOrIgnore(['permission_id' => $permissionId, 'role_id' => $roleId]);
                }
            }
            app(PermissionRegistrar::class)->forgetCachedPermissions();
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('xlr8_iam_permissions')) {
            $ids = DB::table('xlr8_iam_permissions')->whereIn('name', array_column(self::PROCESSES, 2))->where('guard_name', 'web')->pluck('id');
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
